<?php

namespace App\Services;

use App\Models\NedoSubmission;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class NedoCardPhotos
{
    public static function id(string $key, string $url): string
    {
        return hash('sha256', $key.'|'.$url);
    }

    public function choices(iterable $records, ?array $selected): array
    {
        $photos = [];
        foreach ($records as $row) {
            $details = $row->payload['incidence_details'] ?? [];
            $answers = $row->kind === 'incident' ? [null => ['attachments' => NedoSubmission::mediaLinks($details['media_files'] ?? []), 'title' => $details['type_label'] ?? 'Incident']] : $row->answeredQuestions();
            foreach ($answers as $index => $answer) {
                $key = NedoEvidence::key($row, $row->kind === 'incident' ? null : $index);
                if ($selected !== null && ! in_array($key, $selected, true)) {
                    continue;
                }
                $time = $row->kind === 'incident' ? ($details['time'] ?? '') : '';
                if (data_get($row->payload, 'questionnaire.questions.'.$index.'.type') === 'time') {
                    $time = $answer['response'];
                }
                $unit = $row->category === 'pre' ? null : $row->placeName('polling_unit');
                $location = implode(' · ', array_filter([$unit, $row->placeName('registration_area'), $row->placeName('lga'), $row->placeName('state')]));
                foreach ($answer['attachments'] as $i => $url) {
                    if (! preg_match('/\.(jpe?g|png|webp|gif|avif)$/i', parse_url($url, PHP_URL_PATH))) {
                        continue;
                    }
                    $photos[self::id($key, $url)] = ['url' => $url, 'key' => $key, 'label' => $answer['title'].' · image '.($i + 1).' · #'.$row->remote_id,
                        'location' => $location, 'time_label' => (string) $time];
                }
            }
        }

        return $photos;
    }

    public function fetch(string $url): string
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! in_array($host, config('nedo_import.media_hosts'), true)) {
            throw ValidationException::withMessages(['photo_id' => 'This attachment host is not configured for NEDO card images.']);
        }
        try {
            $response = Http::withoutRedirecting()->timeout(15)->withOptions(['progress' => static function ($total, $received) {
                if (max($total, $received) > 16 * 1024 * 1024) {
                    throw new \RuntimeException('Image exceeds size limit.');
                }
            }])->get($url);
            $bytes = $response->body();
            $size = @getimagesizefromstring($bytes);
            if (! $response->successful() || strlen($bytes) > 16 * 1024 * 1024 || ! $size || $size[0] * $size[1] > 24000000 || ! ($source = @imagecreatefromstring($bytes))) {
                throw new \RuntimeException('Invalid photo.');
            }
            $width = 1088;
            $height = 632;
            $scale = max($width / imagesx($source), $height / imagesy($source));
            $cropWidth = max(1, (int) round($width / $scale));
            $cropHeight = max(1, (int) round($height / $scale));
            $crop = imagecreatetruecolor($width, $height);
            imagecopyresampled($crop, $source, 0, 0, intdiv(imagesx($source) - $cropWidth, 2), intdiv(imagesy($source) - $cropHeight, 2), $width, $height, $cropWidth, $cropHeight);
            ob_start();
            imagejpeg($crop, null, 93);

            return ob_get_clean();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['photo_id' => 'The selected image could not be loaded. Choose an available image up to 16 MB and 24 megapixels.']);
        }
    }
}
