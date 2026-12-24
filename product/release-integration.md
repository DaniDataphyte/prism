# PRISM release and integration

[Release and Integration chat](codex://threads/01a288ea-e265-75b1-b8f6-55a02cd760d3) coordinates the shared repository at https://github.com/DaniDataphyte/prism.git. Product Direction owns cross-project priorities. Each project chat owns its manifest, editorial rules and pilot.

Keep `main` as the shared baseline. Assign each new monitoring project a dedicated agent and project brief. Project setup and agent handoff do not create a branch or worktree. Create a short-lived branch manually only when a specific feature needs isolation or review. Name it for the feature and merge it into `main` when ready. The integration agent coordinates overlapping edits and verifies changes across projects.

Before promotion, exercise both project definitions, article ingestion and editorial overrides, approval snapshots, CSV and scoped API access. Run the application tests against prism_testing, Python scraper tests, Pint and the frontend build. Check the staged diff for local credentials, collected articles and generated assets. Keep docs/ local. Record the remote commit and distinguish a Git push from a production rollout.

## 18 December 2026 integration handoff

| Owner | Included work and verification |
| --- | --- |
| Release and Integration | One shared scraper slot covers scheduled jobs, manual collection, source tests and samples. The scheduler admits work across projects by turn, with a bounded advantage near a deadline. Editors can set UTC publication windows and collection times independently in **Scope & topics → Edit dates & timing** or **Schedule & coverage**. The default refresh interval is 60 minutes. |
| Release and Integration | Configured archive listing pages are processed in resumable five-link batches. The coverage report shows remaining pages and links, blocked sources, retries and deadline risk. Both existing projects still need verified archive listings for historical coverage. |
| Election monitor | Channels Television uses full-text RSS and The Sun Nigeria uses its politics listing. The project chat verified 13 of 19 outlets in production, with 32 new or updated articles and 16 unchanged in its verification run. Vanguard, Guardian Nigeria, TheCable, The Nation, Nigerian Tribune and SaharaReporters remained blocked. These figures describe that run. |
| Election editorial | Drafts can suggest “None of these issue topics applies”, an exclusive topic choice. Communiqués can contribute evidence suggestions. Review and approval remain editorial actions. The release tests cover missing, conflicting and valid topic choices. |
| Security Observatory | The existing baseline includes aggregate-report assessment, review guidance for unknown incident details and the pending-draft preparation command. Its project chat reported one local pending entry updated while preserving editorial edits. Historical completeness and SaharaReporters access for this project remain unverified. |
| Product coordination | The local database backup stays under ignored docs/database. Local credentials, database contents, one-off scripts and agent instructions are excluded. |

**Rollout status.** The scheduler and coverage changes were verified locally. The production worker previously installed and the election agent’s source repairs are separate from rollout of this release. Deployment requires both forward migrations (000006 and 000007), updated application code and assets, and a worker restart. Preserve the existing project activation and reviewed source settings. Verify both workspaces, the minute scheduler and one real worker turn after rollout.

## 24 December 2026 retrospective reconciliation

Release reviewed the already-pushed baseline `20c386d` with both project owners. Both signed off on the working-tree corrections below.

| Project | Owner finding and verification |
| --- | --- |
| Election Issues | Certifying a current RSS profile could discard ICIR’s historical listing selector. Archive discovery now uses the project’s archive selector and supports existing manifests that specify a shared selector. The election owner verified six links on ICIR’s 19 August listing, five processed and one checkpointed. The project retains article-level reporting, 24 outlets and 14 issue topics. |
| Security Observatory | Casualty ranges could prefill their upper endpoint as an exact toll. Numeric, word/digit and Unicode-dash ranges now retain the quote and leave the exact count blank. The owner verified deaths and injuries, including an exact-count control. New split drafts retain the source report and require separate incident details. The recheck skips reviewed or published records and flags older split drafts for human review. The owner’s development preview found zero pending corrections. |

**Release checks.** The MySQL application suite passed on `prism_testing` (66 tests, 550 assertions), including both definitions, ingestion, editorial overrides, approval snapshots, CSV, API scope, evidence review, source certification and the legacy draft recheck. All 16 Python scraper tests passed. Pint passed after correcting nine files. The Vite build reproduced the tracked assets and warned about local Node 22.11.0. No production deployment or data changes were performed during reconciliation.

**Pending rollout.** Use the PHP 8.4 CLI for the existing forward migration, project sync, cache rebuild and worker restart. Verify both workspaces and the production worker. If ICIR was already certified with the old code, inspect its stored archive configuration and restore the archive selector to `.tdb-category-loop-posts h3.entry-title a[href]` before historical collection. Sync skips an unchanged manifest. Election archive coverage is partial: ICIR has 13 dated listings for 19–31 August; News Central TV and The Whistler have one each for 19 August. Observatory archive completeness from 1 February, SaharaReporters access and destination ingestion remain unverified.

Preview legacy Observatory corrections with `php8.4 artisan prism:prepare-incident-drafts --recheck-casualties --dry-run`. Review the listed entry IDs before running the same command without `--dry-run`. Existing split entries listed by the command require individual editorial review.
