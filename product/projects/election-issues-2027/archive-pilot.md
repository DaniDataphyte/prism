# Election archive pilot starting 19 August 2026

## How to read the results

A dated listing qualifies for this pilot when the production collector can read the publisher’s robots policy, open the listing and extract dated articles. The worker visits at most five article links per batch. A later batch receives the remaining links before moving to the next configured listing. Project keywords identify candidates for editorial review. A publisher’s date in a page title, a successful current feed or a keyword hit alone does not establish historical coverage.

The outlet statuses below describe the December 2026 pilot. Use the workspace coverage report for current results.

## Outlet register

| Outlet | Historical coverage or gap |
| --- | --- |
| The Punch | Current feed enabled. No dated archive verified in this pilot. |
| Vanguard | Production could not verify robots access. Archive disabled. |
| Channels Television | The local 19 August listing contains relevant Osun and 2027 election headlines. The production archive request returned HTTP 403. Full-text RSS serves the current feed. |
| Premium Times | The local dated-route probe left the configured host allowlist. No dated listing verified. |
| Daily Trust | Current feed enabled. No dated archive verified. |
| The Guardian Nigeria | Production listing timed out and RSS returned HTTP 403 in source testing. No dated coverage verified. |
| THISDAY | The candidate 19 August listing displayed December headlines. Excluded pending a date-specific listing and selector. |
| TheCable | Website challenge and HTTP 403 on RSS during production testing. Archive disabled. |
| The Nation | Website challenge and HTTP 403 on RSS during production testing. Archive disabled. |
| Arise News | Current feed enabled. No dated archive verified from production. |
| News Agency of Nigeria | The candidate 19 August path returned the current homepage. |
| Nigerian Tribune | RSS excerpts available, but linked article pages returned HTTP 403 in production testing. |
| BusinessDay Nigeria | Current collection enabled. No dated archive verified. |
| News Central TV | The 19 August first page passed in production. Two batches examined ten links and returned two dated articles on Adeleke in Osun, including the attack on his convoy. Eight links skipped, zero errors. Further pages and dates unverified. |
| SaharaReporters | RSS excerpts available, but linked article pages returned HTTP 403 in production testing. |
| The Sun Nigeria | Current politics listing enabled. No dated archive verified. |
| The Whistler | The 19 August first page passed in production. Two batches examined ten links and returned three candidates, including a report on the Abia North electoral contest. The biotechnology and robbery headlines need relevance review. Seven links skipped, zero errors. Further pages and dates unverified. |
| TVC News | The candidate 19 August path displayed current headlines. |
| Daily Independent (Nigeria) | Current collection enabled. No dated archive verified. |
| Daily Post Nigeria | The local 19 August listing exposed dated article links and pagination. The production listing request returned HTTP 403. Current full-text feed remains separate. |
| ICIR | Tested the publisher’s daily archive from the project start. See batch results below. |
| FactCheckHub | The candidate 19 August listing mixed an August headline with December articles in the same listing component. Excluded pending reliable date isolation. |
| DUBAWA | The candidate 19 August path returned the current homepage. |
| Peoples Gazette | Local discovery hit a DNS failure. Historical access from production is unverified. |

## ICIR batch results

The production runner traversed the first daily listing for each date from 19 through 31 August 2026. It selected headlines in the dated results component. Across 18 batches it examined 63 links, returned 17 keyword candidates and skipped 46, with zero extraction errors. Each day with six links required a second batch that resumed with the sixth link.

The 19 August candidate concerned student loans. Editors should check its electoral relevance. Clearer matches include coverage of the APC presidential campaign council and payments to victims of electoral violence on 25 August, the call for justice for those victims on 29 August, and alleged threats against voters in Borno on 31 August. Sports and general-government articles also matched keywords. Keep these results in editorial review.

The configured scope is the first results page on each listed day. Additional pagination, missing publisher records and the period from September onwards remain unverified. These production probes used the application’s shared scraper lock and carried the returned cursor into the next batch. They did not create editorial entries or mark an outlet’s stored archive status as traversed.
