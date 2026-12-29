<?php

namespace App\Services;

use App\Models\NedoSubmission;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class NedoEvidence
{
    public static function key(NedoSubmission $row, int|string|null $index = null): string
    {
        return $row->id.':'.($index === null ? 'incident' : hash('sha256', (string) $index));
    }

    public function resolve(Project $project, ?int $cycle, array $keys): array
    {
        if (! $keys) {
            return [];
        }
        validator(['evidence' => $keys], ['evidence' => 'array|max:100', 'evidence.*' => ['required', 'string', 'distinct', 'regex:/^\d+:(incident|[a-f0-9]{64})$/D']])->validate();
        $ids = array_map(fn ($key) => (int) explode(':', $key)[0], $keys);
        $rows = NedoSubmission::where('project_id', $project->id)->where('cycle_id', $cycle)->whereKey($ids)->get();
        $wanted = array_flip($keys);
        $facts = [];
        foreach ($rows as $row) {
            $unit = $row->category === 'pre' ? null : $row->placeName('polling_unit');
            $ward = $row->placeName('registration_area');
            $location = implode(', ', array_filter([$unit ? 'polling unit '.$unit : null, $ward ? $ward.' ward' : null, $row->placeName('lga'), $row->placeName('state')]));
            $base = ['location' => $location, 'phase' => $row->category];
            if ($row->kind === 'incident') {
                $key = self::key($row);
                if (isset($wanted[$key])) {
                    $details = $row->payload['incidence_details'] ?? [];
                    $facts[$key] = $base + ['title' => $details['type_label'] ?? 'Incident', 'wording' => 'Reported incident', 'response' => $details['description'] ?? '', 'time' => $details['time'] ?? ''];
                }

                continue;
            }
            foreach ($row->answeredQuestions() as $index => $answer) {
                $key = self::key($row, $index);
                if (isset($wanted[$key])) {
                    $facts[$key] = $base + array_intersect_key($answer, array_flip(['title', 'wording', 'response', 'description']));
                }
            }
        }
        if (count($facts) !== count($keys)) {
            throw ValidationException::withMessages(['selected' => 'Select answers or incidents from the current reporting cycle.']);
        }

        return array_replace(array_fill_keys($keys, []), $facts);
    }

    public static function used(array $keys): array
    {
        return DB::table('nedo_published_evidence')->whereIn('evidence_key', $keys)->pluck('post_id', 'evidence_key')->all();
    }

    public static function ensureAvailable(array $keys): void
    {
        if (self::used($keys)) {
            throw ValidationException::withMessages(['selected' => 'A selected response has already been published. Remove it and review the remaining evidence.']);
        }
    }

    public function compose(array $facts): array
    {
        $paragraphs = [];
        $groups = collect($facts)->groupBy(fn ($fact) => serialize([$fact['phase'], $fact['wording'], $fact['title']]));
        foreach ($groups as $group) {
            $first = $group->first();
            $locations = $group->pluck('location')->filter()->unique();
            $sentences = [];
            if ($locations->count() > 1) {
                $sentences[] = $first['title'].' was reported across '.$locations->count().' locations.';
            }
            foreach ($group->groupBy('location') as $location => $reports) {
                $where = $location ? ' in '.$location : '';
                $responses = $reports->map(function ($report) {
                    $response = filled($report['response']) ? $report['response'] : ($report['description'] ?? '');
                    if (blank($response)) {
                        $response = 'No written response';
                    }

                    return filled($report['time'] ?? null) ? $response.' (reported time '.$report['time'].')' : $response;
                })->uniqueStrict()->values();
                if ($first['phase'] === 'incident') {
                    foreach ($responses as $response) {
                        $sentences[] = 'Reported '.$first['title'].$where.': '.rtrim($response, '.').'.';
                    }

                    continue;
                }
                if ($responses->count() > 1) {
                    $sentences[] = 'Reports'.$where.' gave different responses to “'.$first['wording'].'”: '.$responses->implode(' / ').'.';

                    continue;
                }
                $answer = $responses->first();
                $attribution = $reports->count() === 1 ? 'An observer' : 'Observers';
                $clause = $this->statement($first['wording'], $answer);
                if ($clause !== null) {
                    $sentences[] = $attribution.$where.' reported that '.$clause.'.';

                } else {
                    $sentences[] = 'Asked “'.$first['wording'].'”, '.strtolower($attribution).$where.' answered “'.$answer.'”.';
                }
            }
            $paragraphs[] = implode(' ', $sentences);
        }
        $headline = match ($groups->count()) {
            0 => '', 1 => $groups->first()->first()['title'], default => 'Election observers report on '.$groups->count().' topics',
        };

        $summary = [];
        if (count($facts) > 1) {
            foreach ($groups->take(3) as $group) {
                $first = $group->first();
                $locations = $group->pluck('location')->filter()->unique();
                $topic = $first['title'];
                $details = $group->map(function ($fact) {
                    $value = $fact['phase'] === 'incident' ? ($fact['time'] ?? '') : $fact['response'];

                    return implode(' — ', array_filter([$fact['location'], $value], fn ($part) => filled($part)));
                })->filter()->unique()->values();
                if ($groups->count() === 1 && $details->count() <= 3 && $details->isNotEmpty() && mb_strlen($details->implode(' / ')) < 320) {
                    $summary[] = $topic.': '.$details->implode(' / ').'.';
                } else {
                    $places = $locations->count();
                    $summary[] = $topic.' appeared in '.$group->count().' '.Str::plural('report', $group->count())
                        .($places ? ' from '.$places.' '.Str::plural('location', $places) : '').'.';
                }
            }
            if ($groups->count() > 3) {
                $summary[] = 'Observers also reported on '.($groups->count() - 3).' additional '.Str::plural('topic', $groups->count() - 3).'.';
            }
        }

        return ['headline' => Str::limit($headline, 180, ''), 'caption' => implode("\n\n", $paragraphs), 'card_summary' => implode(' ', $summary)];
    }

    private function statement(string $wording, string $answer): ?string
    {
        $templates = config('nedo_editorial');
        if (isset($templates['time'][$wording]) && preg_match('/^\d{1,2}:\d{2}(:\d{2})?(\s?[ap]m)?$/i', $answer)) {
            return sprintf($templates['time'][$wording], $answer);
        }
        if (isset($templates['number'][$wording]) && is_numeric($answer)) {
            return sprintf($templates['number'][$wording], $answer);
        }
        $descriptions = [
            'How would you describe the voting process?' => 'the voting process was described as “%s”',
            'What is the security situation at the RAC?' => 'the security situation at the RAC was described as “%s”',
            'After checking the voter registry posted at the PU, how would you describe the voter turnout?' => 'voter turnout was described as “%s”',
        ];
        if (isset($descriptions[$wording])) {
            return sprintf($descriptions[$wording], $answer);
        }
        $binary = strtolower(trim($answer));
        if (isset($templates['binary'][$wording]) && in_array($binary, ['yes', 'no'], true)) {
            return sprintf($templates['binary'][$wording], $binary === 'yes' ? '' : ' not');
        }

        return null;
    }
}
