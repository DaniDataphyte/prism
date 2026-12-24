@php
    $interpretations = [
        'disinformation' => 'Use when the story examines a false or misleading election claim, including a fact-check or a correction. Attribute any allegation of deception and record what evidence the outlet offers about the claim and the speaker’s intent.',
        'ai' => 'Use when the story discusses artificial intelligence in the election, including AI-generated campaign content, synthetic voices or tools for detecting deepfakes. Apply this label to an edited clip only if the reporting links it to AI.',
        'digital-information-manipulation' => 'Use when the story describes how digital material was altered, taken out of context or amplified to mislead. An old rally video recirculated as footage of a new event qualifies even if the footage itself is genuine.',
        'election-violence' => 'Use for reporting on threats, intimidation, attacks or patterns of violence linked to an election. Record whether the outlet describes an incident, an allegation or an assessment of future risk.',
        'campaign-security' => 'Use when the story examines how candidates, campaigners, voters or events are protected. Examples include security arrangements for rallies, police deployment and responses to threats.',
        'electoral-act-2026' => 'Use when the article examines how a provision of the 2026 Electoral Act is interpreted, followed, enforced or challenged. Check which Act the article refers to and identify the provision when the outlet gives it.',
        'campaign-finance' => 'Use for reporting on how campaigns raise, spend or account for money. Donations, spending limits, fundraising and disclosure of campaign expenses belong here.',
        'election-technology' => 'Use when the story examines a system used to conduct or verify the election, such as BVAS accreditation, electronic transmission of results or publication of results on IReV.',
        'inec-operational-preparedness' => 'Use when the story assesses INEC’s readiness to deliver the election. This includes voter registration, permanent voter card collection, staffing, transport, polling-unit arrangements and mock accreditation exercises.',
        'party-primaries' => 'Use when the story covers how a party chooses its candidate. Examples include delegate voting, nomination contests, disputed primary results and orders to hold a fresh primary.',
        'legal-disputes' => 'Use for an election-related legal challenge, petition, judgment or appeal. Identify what is contested, who brought the case and whether the article reports a filing or a decision.',
        'democratic-space' => 'Use when the story examines who can participate in politics and what enables or restricts participation. Accessible voter information, disability inclusion, ballot access, freedom of assembly and voter suppression all qualify.',
        'religion' => 'Use when faith, religious identity, leaders or institutions shape electoral mobilisation, messaging or voter choice. Look for a reported electoral role, such as a faith organisation endorsing a candidate.',
        'politics-money' => 'Use when money or material benefits are offered or alleged to influence votes, endorsements or political loyalty. Vote buying, financial inducements and patronage belong here. Attribute allegations to their source.',
    ];
@endphp
<style>
    .election-guide { max-width: 64rem; line-height: 1.6; }
    .election-guide p { max-width: 76ch; }
    .election-guide h3 { font-size: 1.2rem; line-height: 1.35; font-weight: 700; margin-bottom: .8rem; }
    .election-guide section { margin-top: 2rem; }
    .election-guide dt, .election-guide strong { font-weight: 650; }
    .election-guide .timing { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,14rem),1fr)); gap: 1rem; background: color-mix(in srgb,currentColor 4%,transparent); border-radius: .6rem; padding: 1rem; margin: 1rem 0 .5rem; }
    .election-guide .timing dt { font-size: .85rem; }
    .election-guide ol { list-style: decimal; padding-inline-start: 1.5rem; max-width: 76ch; }
    .election-guide li { margin-block: .5rem; padding-inline-start: .25rem; }
    .election-guide li::marker { font-weight: 700; }
    .election-guide .example { border-inline-start: .2rem solid #5291ae; padding-inline-start: 1rem; margin-top: 1rem; }
    .election-guide .topics > div { border-top: 1px solid color-mix(in srgb,currentColor 18%,transparent); display: grid; grid-template-columns: minmax(10rem,1fr) minmax(0,3fr); gap: 1.5rem; padding-block: .95rem; }
    .election-guide .topics dd { max-width: 71ch; }
    @media (max-width: 700px) {
        .election-guide .topics > div { grid-template-columns: 1fr; gap: .25rem; }
    }
</style>
<div class="election-guide">
    <p>{{ $project->description }}</p>
    <dl class="timing">
        <div><dt>Article publication dates</dt><dd>{{ $project->starts_on->copy()->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') }} through {{ $project->coverage_ends_at?->copy()->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') ?? 'ongoing' }}</dd></div>
        <div><dt>Collection frequency</dt><dd>Every {{ $project->refresh_minutes }} minutes<br>Starting {{ $project->collection_starts_at?->copy()->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') ?? 'when active' }}</dd></div>
        <div><dt>Collection deadline</dt><dd>{{ $project->collection_deadline?->copy()->timezone(config('prism.display_timezone'))->format('j M Y, H:i T') ?? 'Open-ended' }}</dd></div>
    </dl>
    <p class="text-sm">Current feeds support ongoing discovery. Historical archive coverage has yet to be established.</p>

    <section>
        <h3>How to code an article</h3>
        <ol>
            <li><strong>Check relevance.</strong> Read the headline and captured text. Identify the story’s connection to the Nigerian election.</li>
            <li><strong>Review the suggested topics.</strong> PRISM matches phrases in the headline and article. Add or remove topics so that each selection has a supporting passage.</li>
            <li><strong>Check an empty match.</strong> If no phrase matches, PRISM selects “None of these issue topics applies”. Keep that choice on its own only if none of the definitions below fits.</li>
            <li><strong>Record the framing.</strong> Describe the outlet’s main angle, the voices it includes, the evidence it cites and whether the subject responds.</li>
        </ol>
        <div class="example">
            <strong>When topics overlap</strong>
            <p>A court ordering a fresh primary supports both <em>Party Primaries</em> and <em>Legal Disputes</em>. A campaign donation supports <em>Campaign finance</em>. Add <em>Politics money</em> if the article also examines whether the donor offered money in exchange for political support.</p>
        </div>
    </section>

    <section>
        <h3>Issue topics and how to apply them</h3>
        <dl class="topics">
            @foreach ($project->topics as $key => $topic)
                <div><dt>{{ $topic }}</dt><dd>{{ $interpretations[$key] ?? '' }}</dd></div>
            @endforeach
        </dl>
    </section>
</div>
