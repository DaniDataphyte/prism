<?php

namespace App\Services;

use App\Models\Entry;
use Illuminate\Support\Str;

class IncidentAssessment
{
    private const CATEGORIES = [
        'road accident' => 'road crash|road accident|auto crash|vehicle collision|truck crash|bus crash',
        'fire/explosion' => 'fire breaks out|fire guts|fire razes|inferno|explosion|explodes|caught fire',
        'natural disaster' => 'floods?|flooding|landslide|earthquake',
        'land issue' => 'land dispute|land clash',
        'cattle grazing' => 'herder.farmer clash|grazing dispute',
        'religious issue' => 'sectarian clash|religious clash',
        'political issue' => 'polling unit attack|ballot snatching|electoral clash',
        'oil distribution' => 'pipeline vandalism|oil spill|pipeline rupture',
        'market issue' => 'market dispute|market clash',
        'sorcery' => 'witchcraft accusation|ritual killing',
        'other accident' => 'drowned|drowns|building collapse|grid (?:suffers (?:a |its )?(?:fresh |second )?|generation crashes|collapse)|stampede|electrocuted',
        'crime' => 'abduct(?:s|ed|ion)?|kidnap(?:s|ped|ping)?|robbers?|robbery|bandits?|gunmen|stabb(?:ed|ing)|murder(?:s|ed)?|assault(?:ed)?|shooting|shot dead|arrest(?:s|ed)?|raid(?:s|ed)?|picket(?:s|ed)?|attack(?:s|ed)?|kill(?:s|ed)?',
    ];

    private const STATES = 'Abia|Adamawa|Akwa Ibom|Anambra|Bauchi|Bayelsa|Benue|Borno|Cross River|Delta|Ebonyi|Edo|Ekiti|Enugu|Gombe|Imo|Jigawa|Kaduna|Kano|Katsina|Kebbi|Kogi|Kwara|Lagos|Nasarawa|Niger|Ogun|Ondo|Osun|Oyo|Plateau|Rivers|Sokoto|Taraba|Yobe|Zamfara|FCT';

    public function apply(Entry $entry): void
    {
        if (isset($entry->incident_assessment['split_from'])) {
            return;
        }
        $raw = $entry->raw_payload;
        $headline = trim($raw['title'] ?? '');
        $text = trim(($raw['body'] ?? '') ?: ($raw['summary'] ?? ''));
        $sentences = preg_split('/(?<=[.!?])\s+|\R+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lead = array_values(array_filter(array_slice($sentences, 0, 8), fn ($s) => ! preg_match('/^By\s/i', $s)));
        if ($this->applyRoundup($entry, $lead)) {
            return;
        }
        $quotes = [];
        $draft = [];
        $set = function ($field, $value, $quote) use (&$draft, &$quotes) {
            $draft[$field] = $value;
            $quotes[$field] = $quote;
        };
        $categories = [];
        foreach (self::CATEGORIES as $category => $pattern) {
            foreach (array_merge([$headline], array_slice($lead, 0, 2)) as $line) {
                if (preg_match('/\b(?:'.$pattern.')\b/iu', $line)) {
                    $categories[$category] = $line;
                    break;
                }
            }
        }
        $observerRole = null;
        $observerEvidence = null;
        $observer = '(?:election|electoral|poll) (?:observers?|monitors?)';
        $verb = '(?:attacks?|attacked|assaults?|assaulted|threatens?|threatened|intimidates?|intimidated|abducts?|abducted|kidnaps?|kidnapped|shoots?|shot|stabbed|beaten|killed)';
        foreach (array_merge([$headline], array_slice($lead, 0, 2)) as $line) {
            if (preg_match('/\b'.$observer.'\s+(?:witness(?:ed)?|saw|observed)\s+(?:an? |the )?(?:attack|assault|threat|shooting|intimidation|ballot snatching|(?:voters?|officials?) (?:being |getting )?(?:shot|stabbed|beaten|assaulted|killed))\b/i', $line)) {
                $observerRole = 'Witness';
            } elseif (preg_match('/\b(?:'.$verb.'\s+(?:an? |the )?'.$observer.'|(?:attacks?|threats?) (?:on|against|to) '.$observer.'|'.$observer.'\s+(?:(?:was|were|are) )?(?:attacked|assaulted|threatened|intimidated|abducted|kidnapped|shot|stabbed|beaten|killed))\b/i', $line)) {
                $observerRole = 'Target';
            } else {
                continue;
            }
            $observerEvidence = $line;
            $categories['political issue'] ??= $line;
            break;
        }
        $outside = match (true) {
            (bool) preg_match('/\b(?:endorse[sd]?|endorsement|presidential primaries|election timetable|re-election (?:bid|campaign)|vote target|election support accounts|governorship candidate|voters?. register)\b/i', $headline) && ! $categories => 'Routine electoral coverage',
            (bool) preg_match('/\b(?:risk of|risks of|high risk. of|avoid(?:ing)?|prevent(?:ing)?|guide to end)\b/i', $headline) && ! $categories => 'Prevention or risk commentary',
            (bool) preg_match('/\b(?:Kyiv|Djibouti|Ukraine|Gambia|Argentina|Syria|Costa Rica)\b/i', $headline) && ! preg_match('/\bNigeria/i', $headline) => 'Report concerns events outside Nigeria',
            (bool) preg_match('/\b(?:scores brace|premier league|champions league)\b/i', $headline) => 'Sport coverage',
            (bool) preg_match('/\b(?:commissions?|commissioning|investment|investors|gas supply|gas delivery|first gas|import bill)\b/i', $headline) && ! $categories => 'Business or infrastructure announcement',
            default => null,
        };
        $scope = $outside ? 'Outside scope' : ($categories ? 'Possible incident' : 'Scope unclear');
        if (! $outside && $categories) {
            $category = array_key_first($categories);
            $quote = $categories[$category];
            $set('event_type', $category, $quote);
            $others = array_slice(array_keys($categories), 1);
            if ($others) {
                $set('additional_categories', $others, implode("\n", array_unique(array_slice($categories, 1))));
            }
            $description = $quote;
            foreach ($lead as $line) {
                if (preg_match('/\b(?:'.self::CATEGORIES[$category].')\b/iu', $line)) {
                    $description = $line;
                    break;
                }
            }
            $set('description', Str::limit($description, 3000), $description);
            $set('classification_evidence', $quote, $quote);
            foreach (array_unique([$description, $headline]) as $line) {
                if (! isset($draft['state']) && preg_match('/\b(?:in\s+('.self::STATES.')\b(?!\s+Republic)|('.self::STATES.')\s+State\b)/i', $line, $m)) {
                    $set('state', Str::title($m[1] ?: $m[2]), $line);
                }
                foreach (['lga' => 'LGA|Local Government Area', 'ward' => 'Ward', 'place' => 'community|village|town'] as $field => $label) {
                    if (! isset($draft[$field]) && preg_match('/\b([A-Z][a-zA-Z-]+(?: [A-Z][a-zA-Z-]+){0,2}) (?:'.$label.')\b/', $line, $m)) {
                        $set($field, $m[1], $line);
                    }
                }
                if (! isset($draft['place']) && preg_match('/\b(?:in|at) ([A-Z][A-Za-z-]*(?: [A-Z][A-Za-z-]*){0,3}(?: Forest| Roundabout| Market| Road| Bridge))\b/', $line, $m)) {
                    $set('place', $m[1], $line);
                }
                if (! isset($draft['protagonists']) && preg_match('/^(?:the )?(police|troops|gunmen|bandits|robbers|armed men|soldiers)\b/i', $line, $m)) {
                    $set('protagonists', $m[1], $line);
                }
                if (preg_match('/\b(?:ballot boxes?|polling (?:unit|station)|election officials?|voters at the polls)\b/i', $line)) {
                    $set('election_related', 'yes', $line);
                    if ($this->reportsPhysicalForce($line)) {
                        $set('election_violence', 'yes', $line);
                    }
                }
            }
            $months = 'January|February|March|April|May|June|July|August|September|October|November|December';
            $dates = [];
            foreach ($lead as $line) {
                if (! preg_match('/\b(?:incident|operation|attack|crash|raid|abduction|fire|took place|occurred|happened|killed|kidnapped)\b/i', $line)
                    || preg_match('/\b(?:announced|told|statement|briefing|reported on)\b/i', $line)) {
                    continue;
                }
                if (preg_match('/\bon (\d{1,2} (?:'.$months.') \d{4}|(?:'.$months.') \d{1,2}, \d{4})\b/i', $line, $m)) {
                    $format = ctype_digit($m[1][0]) ? '!j F Y' : '!F j, Y';
                    $dt = date_create_immutable_from_format($format, $m[1]);
                    if ($dt && ! date_get_last_errors()) {
                        $dates[$dt->format('Y-m-d')] = $line;
                    }
                }
            }
            if (count($dates) === 1) {
                $set('date', array_key_first($dates), reset($dates));
            }
            if ($observerEvidence !== null) {
                $set('election_related', 'yes', $observerEvidence);
                if ($this->reportsPhysicalForce($observerEvidence)) {
                    $set('election_violence', 'yes', $observerEvidence);
                }
            }
            foreach (['election_related', 'election_violence'] as $key) {
                $draft[$key] ??= 'unclear';
            }
            // Extract exact counts only from unqualified casualty statements.
            foreach (['fatalities' => 'killed|dead', 'injuries' => 'injured|wounded'] as $field => $terms) {
                $counts = [];
                $evidence = [];
                $qualified = false;
                foreach (array_unique([$headline, ...$lead]) as $line) {
                    if (! preg_match('/\b(?:'.$terms.')\b/i', $line)) {
                        continue;
                    }
                    $evidence[] = $line;
                    $qualified = $qualified || preg_match('/\b(?:at least|over|more than|about|feared|reportedly|estimated|unconfirmed|up to|nearly|suspected)\b/i', $line);
                    if (preg_match('/\b(\d+|one|two|three|four|five|six|seven|eight|nine|ten)\s+(?:(?:people|persons|residents|passengers|officers)\s+)?(?:(?:were|was|confirmed)\s+)?(?:'.$terms.')\b/i', $line, $m, PREG_OFFSET_CAPTURE)) {
                        [$count, $offset] = $m[1];
                        $prefix = substr($line, 0, $offset);
                        $qualified = $qualified || preg_match('/(?:\bbetween\s+[\w-]+\s+and|\b[\w-]+\s+(?:to|through|or)|[\d\p{L}]\s*[-–—])\s*$/iu', rtrim($prefix));
                        $counts[] = is_numeric($count) ? (int) $count : array_search(strtolower($count), explode(' ', 'zero one two three four five six seven eight nine ten'), true);
                    }
                }
                if ($evidence) {
                    $all = trim(($draft['casualty_evidence'] ?? '')."\n".implode("\n", $evidence));
                    $set('casualty_evidence', $all, $all);
                    if (! $qualified && count(array_unique($counts)) === 1) {
                        $set($field, $counts[0], implode("\n", $evidence));
                    }
                }
            }
        }
        $entry->working_payload = ($entry->working_payload ?? []) + $draft;
        $entry->incident_assessment = ['observer_role' => $observerRole, 'scope' => $scope, 'reason' => $outside, 'excerpt' => $headline, 'evidence' => $quotes, 'suggestions' => $draft];
    }

    private function reportsPhysicalForce(string $passage): bool
    {
        // Qualify each mention separately so a threat or denial does not establish force.
        $clauses = preg_split('/[;.!?]|\bbut\b/i', $passage);
        foreach ($clauses as $clause) {
            if (preg_match('/\b(?:no|nobody|none|not|never|without|denied|would|could|might|fear(?:ed)?|threat(?:ened|s)?|if)\b/i', $clause)) {
                continue;
            }
            if (preg_match('/\b(?:shot|stabbed|beaten|assaulted|killed|shooting)\b/i', $clause)) {
                return true;
            }
        }

        return false;
    }

    private function applyRoundup(Entry $entry, array $lead): bool
    {
        $opening = $lead[0] ?? '';
        // Require roundup wording in the lead to avoid mistaking background statistics for the main story.
        if (! preg_match('/\b(?:across the state|statewide|separate operations|various (?:criminal )?offen[cs]es|multiple operations)\b/i', $opening)) {
            return false;
        }
        $caseSummary = null;
        foreach ($lead as $sentence) {
            if (preg_match('/\b(?:recorded|handled|investigated|reported)\s+([0-9][0-9,]*)\s+(?:major |criminal |separate )?(?:cases|incidents)\b/i', $sentence, $m)
                && (int) str_replace(',', '', $m[1]) > 1) {
                $caseSummary = $sentence;
                break;
            }
        }
        if (! $caseSummary) {
            return false;
        }

        $draft = ['description' => $opening, 'classification_evidence' => $caseSummary];
        $evidence = ['description' => $opening, 'classification_evidence' => $caseSummary];
        if (preg_match('/\b('.self::STATES.') State Police Command\b/i', $opening, $m)) {
            $draft['state'] = $m[1];
            $draft['protagonists'] = $m[0];
            $evidence['state'] = $evidence['protagonists'] = $opening;
        }
        $working = $entry->working_payload ?? [];
        if (! $entry->reviewed_by) {
            foreach ($entry->incident_assessment['suggestions'] ?? [] as $key => $previous) {
                if (($working[$key] ?? null) === $previous) {
                    unset($working[$key]);
                }
            }
        }
        $entry->working_payload = $working + $draft;
        $entry->incident_assessment = [
            'scope' => 'Aggregate report',
            'reason' => 'Multiple cases are reported together. Use a separate incident draft when the article identifies a specific event',
            'excerpt' => $caseSummary,
            'suggestions' => $draft,
            'evidence' => $evidence,
        ];

        return true;
    }
}
