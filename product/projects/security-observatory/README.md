# Security Observatory monitoring project

**Stage:** development pilot. Monitor reported incidents across all categories currently covered by the Nigerian Security Observatory. Articles published from 1 February 2026 are eligible across 19 configured sources. The date sets an inclusive publication cutoff. Historical archive discovery requires a separate backfill.

The unit of collection is a source article. The unit the Observatory needs is an incident. One article may describe several events, and several outlets may report the same event. Give each candidate incident a stable identifier and retain its supporting articles. Keep the article publication date separate from the incident date. An editor should resolve duplicates, conflicting accounts and uncertain locations before release.

## Incident categories and election-related incidents

Scope includes all existing incident categories. A read-only check of the local Observatory incident projection found 24 distinct event_type strings, including combinations. The substantive labels present were cattle grazing, land issue, crime, other accident, political issue, religious issue, road accident, fire/explosion, market issue, natural disaster, sorcery and oil distribution. The dataset also contains uncategorized and apparent source-name contamination (Vanguard and Other newspaper 3). Preserve original values for traceability and flag questionable labels for review. The underlying field accepts free text, so this inventory can change.

Group election-related incidents across categories. Review fields:

| Field | Editorial rule |
| --- | --- |
| Election-related | Yes, no or unclear. Mark yes when the reporting connects the incident to an election activity, participant in an electoral role, or electoral process. Timing, party affiliation or a political category alone is insufficient. |
| Election violence | Within election-related incidents, mark yes for reported use of physical force, no for a documented nonviolent incident, or unclear when evidence is insufficient. Record threats and intimidation explicitly in the description. |
| Evidence for the link | Retain a short passage and the source URL supporting the classification. Flag unclear cases for review. |

For example, an attack on election officials transporting ballots can appear under both crime and election-related violence. Theft of electoral materials without reported use of force can appear in the broader election group; leave violence unclear if the account does not establish how the theft occurred. Routine election reporting belongs outside this incident dataset.

These fields are available in PRISM. Displaying and filtering them in the Observatory will require explicit import mappings and destination support.

## What to collect

| From the report | What the editor verifies |
| --- | --- |
| Outlet, canonical article URL, headline, byline, publication date and evidence excerpt | Attribution and which incident the excerpt supports |
| Reported event date, duration, place, state and LGA; ward when explicitly identified | Date precision, administrative match and whether multiple events need splitting |
| Incident description, reported actions and attributed actors | Category, subcategory, actor roles and whether the source presents an allegation or a verified finding |
| Reported fatalities and injuries, including qualifiers such as “at least” | Unknown versus confirmed zero, estimates, and conflicting or revised counts |

The Observatory owns administrative identifiers, geocoding, spatial processing and its own editorial status. Its infrastructure and boundary collections are reference layers. The [field inventory](fields.md) covers their schemas as well as the incident form.

## CSV integration findings

The incident CSV importer checks four nonempty values: **Title, Start date, State and LGA**. It skips incomplete rows. Use the following recognised headers for an incident exchange:

```csv
Identifier,Title,Start date,State,LGA,Ward,Place,Description,Duration,Causes of violence,Protagonists,Relations,Number of deaths,Latitude,Longitude
```

The control-panel form additionally requires an incident category, description, administrative selection, place name, fatalities and a source record ID. The importer can generate a UUID, use the title as the description and assign “uncategorized”. Supply a stable identifier and consistent dataset name: the importer checks both for existing records. Let PRISM hold incomplete candidates for review.

**Current import behaviour matters for publication.** The importer sets records to reviewed and approved, labels their source “Imported CSV”, retains the raw row and does not map the article URL into the dedicated source URL field. It sets injuries to zero, converts missing or nonnumeric fatalities to zero, and leaves the second actor and subcategory empty. A row saying “at least five” would lose its meaning. Before transferring records, agree how to preserve unknown counts, evidence links, multiple reports and actual review status. The current PRISM export and the Observatory importer require an explicit field mapping.

For infrastructure CSVs, the importer requires title, state, latitude and longitude across all four collections. Their control-panel forms require title and both coordinates. Their additional fields are listed in the inventory.

## Pilot refinement

Agree the reporting period, geographic sampling and initial outlets across the existing categories. Include a confirmed election-related incident and an ambiguous political incident in the pilot. Then compare a small set of reports against the form, including one undated event, one disputed casualty count and two accounts of the same event. Use the results to refine the existing schema and collection rules.

Evidence reviewed in the Observatory checkout: resources/blueprints/collections/ and app/Services/Observatory/ObservatoryCsvImportService.php (field mapping, row validation and record construction).


## Consuming the development pilot

Use a project bearer token with GET /api/v1/projects/security-observatory/entries for paginated approved snapshots, or entries.csv under the same prefix for CSV. In JSON, incident fields are in data inside each result. Use the envelope id as the PRISM record identifier and approved_at as the publication timestamp. Follow next_page_url. The JSON endpoint accepts election_related=yes and election_violence=yes filters. Omit scope=all for a publication consumer.

The exported date is the incident date. published_at inside the payload is the source article date. Keep unknown counts null or blank and retain casualty_evidence. Record supporting URLs on the primary entry when multiple reports cover one event. Use “Add incident from this report” to open a separate pending record when one article describes distinct events.

For a future receiver, upsert by project slug and PRISM id, refresh changed snapshots and reconcile withdrawn IDs against complete approved snapshots. For CSV preview, the existing importer recognises date, place, protagonists, relations and id among the PRISM headers. Use a consistent dataset filename for repeated imports. Preserve the election flags, supporting evidence, source URL and casualty uncertainty explicitly in the receiver before enabling automatic ingestion.

## SaharaReporters server verification

On 18 December 2026, both addresses returned by DNS for `saharareporters.com` accepted TCP connections from the development machine. One connection reset about 23 seconds into the TLS handshake. The other timed out after 25 seconds. Both failures occurred before an HTTP request could reach the news listing. The underlying cause is unresolved. SaharaReporters was disabled in development at this checkpoint. Server testing is pending.

After deploying and syncing the project manifest, run the following from the PRISM checkout in the collection worker’s network environment, with normal TLS certificate verification enabled.

```sh
php artisan prism:test-source security-observatory saharareporters --sample
```

This checks discovery and extraction and records source diagnostics without importing articles. A passing sample requires at least one relevant dated article and zero extraction errors. If it passes, run `php artisan prism:sample security-observatory saharareporters` to import up to three articles for editorial review. Inspect the original URL, headline, publication date and extracted text. Once satisfied, run `php artisan prism:test-source security-observatory saharareporters --enable` to retest and enable the source on that server.

If TLS succeeds but extraction fails, use the server diagnostics to investigate the listing or article parser. If TLS also fails on the server, evaluate a licensed feed or API that carries SaharaReporters. Provider availability and terms still need verification. Require the original publisher URL, publication date and enough text to verify the reported incident. Preserve SaharaReporters as the outlet and record the provider separately. Treat headline-only results as discovery leads pending evidence.

Verify archive access back to **1 February 2026** separately, whether using direct collection or a provider. A successful current sample establishes current collection only.

## Project ownership

Continue project-specific work in [PRISM — Nigeria Security Incident Monitor](codex://threads/01a284af-9ca6-72c0-8108-aff65398e998). At build handoff, scheduled collection was paused and two Punch samples awaited review. An isolated approved fixture passed the API and destination CSV preview. Production ingestion is pending. Route changes affecting multiple PRISM projects through Product Direction and Coordination.

The [release acceptance tracker](release-acceptance.md) lists owners, dependencies and outstanding verification for incident assessment, backfill and data access.
