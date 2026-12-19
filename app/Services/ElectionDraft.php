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
            'disinformation' => 'disinformation|misinformation|fake news|false(?:ly)? (?:claim(?:s|ed)?|linked)|misleading|misrepresented|disowns claim|debunk(?:s|ed)?',
            'ai' => 'artificial intelligence|AI|deepfakes?|synthetic media',
            'digital-information-manipulation' => 'deepfakes?|doctored (?:video|image|audio)|manipulated (?:video|image|audio)|(?:video|photo|footage).{0,90}(?:misrepresented|falsely linked|out of context)|coordinated inauthentic behaviour|bot networks?',
            'election-violence' => '(?:electoral|election[- ]related|political|post-election|pre-election) violence|election violence|voter intimidation|political thugs|attack(?:s|ed)? on (?:voters|polling|campaign)|violent elections?',
            'campaign-security' => 'campaign security|security (?:at|for|during) (?:the )?(?:rallies|campaigns?|elections?|polls)|election security|peaceful polls|security threats.{0,60}(?:election|polls)|protect(?:ing)? (?:candidates|voters|rallies)',
            'electoral-act-2026' => 'electoral act(?:,? 2026)?',
            'campaign-finance' => 'campaign financ(?:e|es|ing)|campaign (?:spending|funds?|funding|donations?|expenditure)|election expenditure|political donations?',
            'election-technology' => 'BVAS|IReV|e-EC8A|electronic (?:result|transmission|voting)|biometric (?:voter|accreditation)',
            'inec-operational-preparedness' => 'mock (?:poll|exercise|accreditation)|voter registration|polling units?|PVC collection|collection of PVCs|voters?[’\'’]? (?:register|cards?)|election logistics|INEC.{0,70}(?:preparations?|logistics|readiness|register clean-up)',
            'party-primaries' => 'primaries|(?:party|fresh|presidential|governorship|APC|ADC|NDC|PDP) primary|primary (?:election|of the party)|nomination contest',
            'legal-disputes' => '(?:appeal|high|supreme) court|court (?:orders?|dismisses|affirms|sacks|nullifies|ruling|judgment|upholds)|election petition|pre-election (?:matter|suit)|nomination dispute|appeals? judg(?:e)?ment|legal (?:challenge|dispute)',
            'democratic-space' => 'democratic space|ballot access|political participation|inclusive participation|disability inclusion|participation in the electoral process|freedom of assembly|voter suppression|disenfranchis(?:ed|ement)|civic space',
            'religion' => 'religious|interfaith|faith-based|Christian Association of Nigeria|Muslim[- ]Muslim|Christian[- ]Christian|clerics?|church leaders?|Muslim community',
            'politics-money' => 'vote[- ]buying|cash for votes|money politics|political patronage|political inducements?|moneti[sz]ation of politics|financial inducements?',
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
