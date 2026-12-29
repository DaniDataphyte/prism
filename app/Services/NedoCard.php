<?php

namespace App\Services;

use GdImage;
use Illuminate\Validation\ValidationException;

class NedoCard
{
    public function png(array $data, string $photo): string
    {
        if (! function_exists('imagettftext')) {
            throw ValidationException::withMessages(['format' => 'Card rendering requires GD with FreeType.']);
        }
        $card = imagecreatefrompng(resource_path('nedo/card-template.png'));
        $image = imagecreatefromstring($photo);
        $regular = resource_path('fonts/nunito-sans-regular.ttf');
        $bold = resource_path('fonts/nunito-sans-bold.ttf');
        $ink = imagecolorallocate($card, 46, 52, 57);
        $this->fit($card, $data['card_summary'] ?? $data['caption'], $regular, $ink, 35, 155, 1230, 295, 26, 21, isset($data['card_summary']) ? 'card_summary' : 'caption');

        // The prepared image covers the entire landscape placeholder, including its sample labels.
        for ($y = 0; $y < 632; $y++) {
            $dy = max(0, 25 - $y, $y - (631 - 25));
            $inset = (int) floor(25 - sqrt(625 - $dy * $dy));
            imagecopy($card, $image, 81 + $inset, 505 + $y, $inset, $y, 1088 - 2 * $inset, 1);
        }
        $location = trim($data['location'] ?? '');
        $time = trim($data['time_label'] ?? '');
        $white = imagecolorallocate($card, 255, 255, 255);
        $panel = imagecolorallocatealpha($card, 21, 51, 81, 20);
        if ($location !== '') {
            $width = $time !== '' ? 635 : 995;
            $this->panel($card, 122, 992, $width, 108, $panel);
            imagettftext($card, 15, 0, 142, 1020, $white, $bold, 'Location');
            $this->fit($card, $location, $regular, $white, 142, 1028, $width - 40, 64, 20, 14, 'location');
        }
        if ($time !== '') {
            $x = $location !== '' ? 771 : 122;
            $width = 1128 - $x;
            $this->panel($card, $x, 992, $width, 108, $panel);
            imagettftext($card, 15, 0, $x + 20, 1020, $white, $bold, 'Observation time');
            $this->fit($card, $time, $regular, $white, $x + 20, 1028, $width - 40, 64, 20, 14, 'time_label');
        }
        ob_start();
        imagepng($card);

        return ob_get_clean();
    }

    private function panel(GdImage $image, int $x, int $y, int $w, int $h, int $color): void
    {
        // Fill each scanline once so the translucent corners and centre blend uniformly.
        for ($line = 0; $line < $h; $line++) {
            $dy = max(0, 12 - $line, $line - ($h - 13));
            $inset = (int) floor(12 - sqrt(144 - $dy * $dy));
            imageline($image, $x + $inset, $y + $line, $x + $w - 1 - $inset, $y + $line, $color);
        }
    }

    private function fit(GdImage $image, string $value, string $font, int $color, int $x, int $y, int $w, int $h, int $max, int $min, string $field): void
    {
        for ($size = $max; $size >= $min; $size--) {
            $lines = [];
            foreach (preg_split('/\R/u', trim($value)) as $paragraph) {
                $line = '';
                foreach (preg_split('/\s+/u', trim($paragraph)) as $word) {
                    $next = trim($line.' '.$word);
                    $bounds = imagettfbbox($size, 0, $font, $next);
                    if ($w < $bounds[2] - $bounds[0] && $line !== '') {
                        $lines[] = $line;
                        $next = $word;
                        $bounds = imagettfbbox($size, 0, $font, $word);
                    }
                    if ($w < $bounds[2] - $bounds[0]) {
                        continue 3;
                    }
                    $line = $next;
                }
                $lines[] = $line;
            }
            $step = (int) ceil($size * 1.6);
            if (count($lines) * $step > $h) {
                continue;
            }
            foreach ($lines as $i => $line) {
                imagettftext($image, $size, 0, $x, $y + (int) ceil($size * 1.2) + $i * $step, $color, $font, $line);
            }

            return;
        }
        throw ValidationException::withMessages([$field => 'Shorten the text to fit the card template.']);
    }
}
