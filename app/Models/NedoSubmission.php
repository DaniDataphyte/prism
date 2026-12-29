<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NedoSubmission extends Model
{
    public const PROJECT = 'nedo-election-updates';

    public const CATEGORIES = ['pre' => 'Pre-election', 'during' => 'Election process', 'post' => 'Post-election', 'incident' => 'Incidents'];

    protected $guarded = ['id'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'submitted_at' => 'datetime'];
    }

    public static function displayValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }
        if (is_array($value)) {
            return collect($value)->map(fn ($item) => self::displayValue($item))->filter(fn ($item) => $item !== '')->implode(', ');
        }

        return trim((string) $value);
    }

    public function answeredQuestions(): array
    {
        $questions = data_get($this->payload, 'questionnaire.questions') ?? [];
        $items = [];

        foreach ($this->payload['answers'] ?? [] as $key => $answer) {
            $question = $questions[$key] ?? [];
            $answer = is_array($answer) ? $answer : ['value' => $answer];
            $items[$key] = [
                'title' => $question['title'] ?? $question['wording'] ?? 'Question',
                'wording' => $question['wording'] ?? $question['title'] ?? 'Question',
                'response' => self::displayValue(filled($answer['labels'] ?? null) ? $answer['labels'] : ($answer['value'] ?? null)),
                'description' => self::displayValue($answer['description'] ?? null),
                'attachments' => self::mediaLinks($answer['evidence'] ?? []),
            ];
        }

        return array_filter($items, fn ($item) => $item['response'] !== '' || $item['description'] !== '' || $item['attachments'] !== []);
    }

    public function questionnaireLocationKey(): string
    {
        $location = $this->payload['location'] ?? [];
        $level = $this->category === 'pre' ? 'registration_area' : 'polling_unit';
        if (! filled($this->placeName($level))) {
            return 'submission-'.$this->id;
        }

        if ($this->category === 'pre') {
            unset($location['polling_unit']);
        }

        return hash('sha256', serialize([
            $this->category, $location, $this->payload['questionnaire'] ?? [],
        ]));
    }

    public function placeName(string $key): ?string
    {
        $place = data_get($this->payload, 'location.'.$key);

        return is_array($place) ? ($place['name'] ?? null) : $place;
    }

    public static function mediaLinks(mixed $evidence): array
    {
        return collect(is_array($evidence) ? $evidence : [$evidence])->map(fn ($item) => is_array($item) ? ($item['url'] ?? null) : $item)
            ->filter(fn ($url) => is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https')
            ->unique()->values()->all();
    }
}
