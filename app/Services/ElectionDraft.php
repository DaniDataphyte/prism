<?php

namespace App\Services;

use Illuminate\Support\Str;

class ElectionDraft
{
    public const NO_TOPIC = 'none-applicable';

    public function suggestions(array $raw): array
    {
        $title = $raw['title'] ?? '';
        $body = trim($raw['body'] ?? '');
        $byline = null;
        if (preg_match('/^By[ \t]+([^\r\n]{2,80})\R+/iu', $body, $match)) {
            $byline = trim($match[1]);
            $body = trim(substr($body, strlen($match[0])));
        }
        $sentences = preg_split('/\R+|(?<=[.!?])\s+(?=[“"\p{Lu}])/u', $body, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $text = $title."\n".$body;
        $topics = [
            'violence-security' => 'electoral violence|election violence|campaign security|voter intimidation|political thugs',
            'technology-preparedness' => 'BVAS|IReV|mock (?:poll|exercise|accreditation)|voter registration|polling units?|electronic transmission',
            'electoral-act-finance' => 'electoral act|campaign financ(?:e|ing)|campaign spending|election expenditure',
            'disinformation-ai' => 'disinformation|misinformation|deepfakes?|artificial intelligence|fake news',
            'primaries-democratic-space' => 'primaries|party primary|primary election|pre-election matters?|nomination dispute|democratic space|ballot access',
        ];
        $draft = ['topics' => []];
        foreach ($topics as $key => $pattern) {
            if (preg_match('/\b(?:'.$pattern.')\b/iu', $text)) {
                $draft['topics'][] = $key;
            }
        }
        if ($draft['topics'] === []) {
            $draft['topics'] = [self::NO_TOPIC];
        }
        $draft['author'] = $byline;
        $draft['summary'] = isset($sentences[0]) ? Str::limit($sentences[0], 800) : ($raw['summary'] ?? null);
        $draft['framing'] = $title;
        $draft['article_type'] = 'news';
        foreach (['opinion', 'editorial', 'interview', 'fact-check', 'analysis'] as $type) {
            if (str_contains(strtolower($raw['source_url'] ?? ''), '/'.$type.'/')
                || preg_match('/^'.$type.'\s*[:|–-]/i', $title)) {
                $draft['article_type'] = $type;
                break;
            }
        }
        $places = 'Abia|Adamawa|Akwa Ibom|Anambra|Bauchi|Bayelsa|Benue|Borno|Cross River|Delta|Ebonyi|Edo|Ekiti|Enugu|Gombe|Imo|Jigawa|Kaduna|Kano|Katsina|Kebbi|Kogi|Kwara|Lagos|Nasarawa|Niger State|Ogun|Ondo|Osun|Oyo|Plateau|Rivers|Sokoto|Taraba|Yobe|Zamfara|Abuja|FCT|Ikorodu';
        preg_match_all('/\b(?:'.$places.')\b/u', $text, $locations);
        $draft['location'] = implode(', ', array_unique($locations[0]));
        foreach ([
            'actors' => '/\b(?:court|commission|party|candidate|minister|governor|president|senator|foundation|INEC|APC|PDP)\b/i',
            'evidence' => '/\b(?:judgment|ruling|summons|report|survey|communiqu[ée]s?|statement|documents?|data|figures|study|records?)\b/iu',
            'voices' => '/\b(?:said|told|argued|held that|according to|explained|urged|stated)\b/i',
        ] as $field => $pattern) {
            $lines = array_slice(array_values(preg_grep($pattern, $sentences)), 0, 2);
            $draft[$field] = Str::limit(implode("\n\n", $lines), 1500);
        }
        $draft['response_included'] = preg_match('/\b(?:in (?:his|her|its|their) response|in (?:his|her) preliminary objection|responding to the allegation)\b/i', $body) ? 'yes' : 'uncertain';

        return array_filter($draft, fn ($value) => filled($value));
    }
}
