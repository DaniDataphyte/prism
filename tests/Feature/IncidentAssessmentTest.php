<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Services\IncidentAssessment;
use Tests\TestCase;

class IncidentAssessmentTest extends TestCase
{
    public function test_observer_target_and_witness_are_distinct(): void
    {
        foreach (['Election observers were threatened in Kano' => 'Target', 'Election monitors witnessed an attack on voters in Lagos' => 'Witness'] as $headline => $role) {
            $entry = new Entry(['raw_payload' => ['title' => $headline], 'working_payload' => []]);
            (new IncidentAssessment)->apply($entry);
            $this->assertSame($role, $entry->incident_assessment['observer_role']);
            $this->assertSame('yes', $entry->working_payload['election_related']);
            $this->assertSame('unclear', $entry->working_payload['election_violence']);
        }
    }

    public function test_observer_evidence_supports_role_and_physical_force_independently(): void
    {
        foreach ([
            ['Election observers were threatened but nobody was shot in Kano', 'Target', 'unclear'],
            ['Election observers were threatened but no one was shot in Kano', 'Target', 'unclear'],
            ['Election observers were beaten in Kano', 'Target', 'yes'],
            ['Election monitors saw voters being stabbed in Lagos', 'Witness', 'yes'],
        ] as [$passage, $role, $violence]) {
            $entry = new Entry(['raw_payload' => ['title' => 'Report from the polls', 'body' => $passage], 'working_payload' => []]);
            (new IncidentAssessment)->apply($entry);
            $this->assertSame($role, $entry->incident_assessment['observer_role']);
            $this->assertSame($passage, $entry->incident_assessment['evidence']['election_related']);
            $this->assertSame('yes', $entry->working_payload['election_related']);
            $this->assertSame($violence, $entry->working_payload['election_violence']);
        }
    }

    public function test_suggestions_preserve_edits_dates_and_uncertain_casualties(): void
    {
        $text = 'The attack occurred in Kaduna State on December 15, 2026. At least four residents were killed.';
        $entry = new Entry(['raw_payload' => ['title' => 'Gunmen attack village in Kaduna', 'body' => $text, 'published_at' => '2026-12-18'], 'working_payload' => ['state' => 'Editorial value', 'injuries' => null]]);
        (new IncidentAssessment)->apply($entry);
        $this->assertSame('crime', $entry->working_payload['event_type']);
        $this->assertSame('2026-12-15', $entry->working_payload['date']);
        $this->assertSame('Editorial value', $entry->working_payload['state']);
        $this->assertNull($entry->working_payload['injuries']);
        $this->assertArrayNotHasKey('fatalities', $entry->working_payload);
        $this->assertStringContainsString('At least four', $entry->working_payload['casualty_evidence']);
        $this->assertStringContainsString('December 15', $entry->incident_assessment['evidence']['date']);
    }

    public function test_ranges_are_evidence_only(): void
    {
        $body = 'In Kaduna 10 to 15 people were killed. Between three and five residents were injured.';
        $entry = new Entry(['raw_payload' => ['title' => 'Gunmen attack village in Kaduna', 'body' => $body], 'working_payload' => []]);
        (new IncidentAssessment)->apply($entry);
        $this->assertArrayNotHasKey('fatalities', $entry->working_payload);
        $this->assertArrayNotHasKey('injuries', $entry->working_payload);
        $this->assertStringContainsString('10 to 15', $entry->working_payload['casualty_evidence']);
        $this->assertStringContainsString('three and five', $entry->working_payload['casualty_evidence']);
    }

    public function test_unicode_and_mixed_ranges_keep_both_counts_unknown(): void
    {
        foreach (['10–15', '10—15', 'Eleven to 15'] as $range) {
            $body = "$range people were killed. $range residents were wounded.";
            $entry = new Entry(['raw_payload' => ['title' => 'Gunmen attack village in Kaduna', 'body' => $body], 'working_payload' => []]);
            (new IncidentAssessment)->apply($entry);
            $this->assertArrayNotHasKey('fatalities', $entry->working_payload);
            $this->assertArrayNotHasKey('injuries', $entry->working_payload);
            $this->assertStringContainsString($range, $entry->working_payload['casualty_evidence']);
        }
    }

    public function test_roundup_keeps_the_reporting_period_and_preserves_editorial_values(): void
    {
        $opening = 'The Katsina State Police Command arrested suspects across the state in November 2026.';
        $cases = 'The command recorded 122 major cases during the period.';
        $entry = new Entry(['raw_payload' => ['title' => 'Police report arrests', 'body' => "$opening $cases"],
            'working_payload' => ['ward' => 'Editor correction', 'injuries' => 5],
            'incident_assessment' => ['suggestions' => ['injuries' => 5]]]);
        (new IncidentAssessment)->apply($entry);
        $this->assertSame('Aggregate report', $entry->incident_assessment['scope']);
        $this->assertSame($cases, $entry->incident_assessment['excerpt']);
        $this->assertSame($opening, $entry->working_payload['description']);
        $this->assertSame('Katsina State Police Command', $entry->working_payload['protagonists']);
        $this->assertSame('Editor correction', $entry->working_payload['ward']);
        $this->assertArrayNotHasKey('injuries', $entry->working_payload);
        $this->assertArrayNotHasKey('duration', $entry->working_payload);
    }

    public function test_endorsement_offers_scope_decision_without_inventing_an_incident(): void
    {
        $entry = new Entry(['raw_payload' => ['title' => 'Teachers endorse governor for re-election'], 'working_payload' => []]);
        (new IncidentAssessment)->apply($entry);
        $this->assertSame('Outside scope', $entry->incident_assessment['scope']);
        $this->assertSame([], $entry->working_payload);
    }
}
