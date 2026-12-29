# PRISM

**Platform for Review, Information Scraping and Monitoring**

PRISM collects articles into an editorial review queue. Admins and Super Admins can choose **Create project** in the Projects directory, define entry fields, select certified sources and assign their team. Each workspace starts paused. The builder copies fields from the chosen template and any selected existing projects into MySQL. Developers can release versioned field templates in `config/project_templates.php` and continue to ship complete project definitions as JSON. Runtime screens and collection read the database. Editors review entries, classify coverage and publish approved records through CSV or a project-scoped API.

## Stack

Laravel 13, Filament 5 with a custom editorial theme, MySQL, and Python collection workers. Redis and Horizon are configured for production queues. Local development uses the database queue by default. Collection supports RSS/Atom plus article pages, embedded feed content, public listing-page discovery and isolated Playwright/Chromium rendering. Sources can declare ordered fallbacks, with method diagnostics stored in MySQL. AI classification and historical archive crawling are not included.

## Local setup

Requires PHP 8.4+, Composer, Node 22.12+ and npm, Python 3.11+, and MySQL. Use the PHP version required by the resolved Composer lockfile (this checkout was installed and tested with PHP 8.4).

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Create an empty `prism` MySQL database, then configure its connection in `.env`.

```sh
php artisan migrate
php artisan prism:sync-projects
python3 -m venv scraper/.venv
scraper/.venv/bin/pip install -r scraper/requirements.txt
scraper/.venv/bin/python -m playwright install chromium
npm ci --ignore-scripts
npm run build
php artisan prism:create-user your-email@example.com --name="Your Name" --admin
php artisan serve --host=127.0.0.1 --port=8017
```

Set `PRISM_PYTHON` in `.env` to the Python executable in the virtual environment, e.g. `scraper/.venv/bin/python` locally or an absolute deployment path. Sign in at `/admin`. The project directory is at `/admin/projects`; open a project to enter its workspace at `/admin/workspaces/{project-slug}`. Each workspace contains its overview, review queue, sources, collection history, exports, API credentials and scope. Use **All projects** or the project selector to switch projects. There is no public registration and no seeded default password. The `prism:create-user` command prompts for a password. Editors can review, export, pause and resume projects; administrators can also issue/revoke API credentials and access Horizon.

## Monitoring projects

`projects/election-issues-2027.json` defines **2027 Election Issues and Media Framing Monitor**, beginning **19 August 2026**, with the five agreed topics and nineteen outlets, including News Agency of Nigeria (NAN). This start date is the configured monitoring scope; it does not certify the historical event associated with it.

The second project, Nigeria Security Incident Monitor, is defined in `projects/security-observatory.json` with scope from 1 February 2026. See the [project register](product/README.md) for both handoffs.

All projects start paused and all sources start disabled. Synchronizing configurations never activates collection. If a source configuration changes, that source is disabled and needs retesting. Project activation is preserved on sync. Collection records carry the project configuration hash.

```sh
php artisan prism:sync-projects
php artisan prism:test-source election-issues-2027 punch
php artisan prism:test-source election-issues-2027 punch --sample
php artisan prism:sample election-issues-2027 punch
```

A probe verifies the configured discovery method. `--sample` additionally checks current article extraction. `prism:sample` imports up to three articles into review without activating scheduled collection. An empty relevant sample is inconclusive and cannot enable a source.

After inspecting the samples, a developer can enable the source:

```sh
php artisan prism:test-source election-issues-2027 punch --enable
```

Open the project from **Projects**, resume collection in its **Overview**, then use **Collect now**, or run:

```sh
php artisan prism:collect election-issues-2027
php artisan queue:work --queue=scraping,default --timeout=660 --tries=2
```

Run Laravel's scheduler every minute and one worker for the scraping and default queues. Use a shared atomic cache (the production database cache works) for the scraper slot. The workspace’s **Schedule & coverage** page controls each project's refresh interval (60 minutes by default), optional collection start, inclusive publication cutoff and hard collection deadline in UTC. The project’s existing monitoring start date remains the earliest eligible publication date.

When Observatory AI is active, the scheduler queues one unique assessment batch on the default queue every five minutes. The shared worker takes scraping jobs first. Each assessment batch handles up to two pending reports, with at least five minutes between batch starts. A busy scraper can delay assessments.

Each minute the scheduler records due source work and admits one job when the worker is free. When a source job finishes, the worker admits the next waiting job immediately. The minute scheduler also recovers an idle slot. If an interactive scrape holds the slot, the queued job waits for a later scheduler check. Projects that have waited longest go first. Projects in the final hour before their deadline receive a bounded two-minute priority advantage. Manual collection uses the same admission policy. Interactive probes and samples also acquire the shared scraper slot and can be retried when it is free.

Scheduled collection uses Lagos publication days for every project. Live refreshes check today's date at the configured interval. After midnight the scheduler opens the new date and schedules a closing feed check for outlets refreshed yesterday. The project publication window still applies within each day. Historical work begins at the first eligible date and records a source outcome for every outlet before advancing. The worker alternates live and historical work when both are waiting. Historical batches keep their checkpoints and hand off immediately; project fairness, publisher pacing and the single scraper slot still apply.

For historical coverage, list verified dated archive URLs under each source’s `archive_urls` (a path containing `/YYYY/MM/DD/`). For other URL formats or shared weekly/monthly indexes, use an explicit `archive_days` entry, for example `"2026-08-19": {"pages": ["https://publisher.example/archive/august"], "exhaustive": false}`. Multiple dates can reference one listing; discovered links are cached and each article is checked against the target day. Only mark a listing set exhaustive after verifying that it covers the whole day, including pagination. A successful non-exhaustive traversal stays partial. Missing archives, disabled sources and failed fetches remain visible as gaps. Failed batches retain their checkpoint for a delayed retry or a manual **Retry day**. Open **Schedule & coverage** and select a date to inspect outlet outcomes, listing evidence and counts. Historical rows created before daily targeting do not establish full-day coverage.

Duplicate active source runs are skipped. A pause cancels pending runs when they execute and stops importing after an in-flight fetch completes; it does not instantly terminate the Python process.

## Review and publication

- The original extraction is preserved separately from the working editorial entry.
- Save changes creates a pending draft. Approval validates the required fields in the project definition.
- Approval copies the reviewed content into a publication snapshot. Published CSV and API views read this snapshot. Editors and authorised editorial tokens can also request working entries.
- Source updates preserve editorial corrections, retain the preceding extraction in history and return the entry to review.
- Editing or rejecting a revision leaves its previously approved version live. **Withdraw live version** explicitly removes it from exports/API.
- Optimistic locking rejects stale updates from another session. Review decisions are recorded in an audit history.
- URL-based deduplication removes tracking parameters during collection. Syndicated stories across different URLs/outlets are not automatically merged.

## API

Administrators can issue expiring project tokens under **API access**, or use the CLI:

```sh
php artisan prism:api-token election-issues-2027 development --days=90
php artisan prism:api-token election-issues-2027 development --revoke=1
```

Tokens are displayed once and stored as hashes. Use a bearer header:

```http
GET /api/v1/projects/election-issues-2027/entries?per_page=50
Authorization: Bearer YOUR_TOKEN
Accept: application/json
```

Responses include paginated approved entries as `{id, approved_at, data}`. Page sizes are limited to 100. CSV is available at `/api/v1/projects/election-issues-2027/entries.csv` with the same token, or through **Exports** in the authenticated project workspace. Tokens only grant access to their configured project. Internal review notes and audit snapshots are excluded. CSV cells are protected against spreadsheet formula execution.

## Verification

Use a dedicated empty `prism_testing` MySQL database. Tests use transactions and roll them back; they do not rebuild or reset your application database.

```sh
DB_DATABASE=prism_testing php artisan migrate --env=testing
php artisan test
scraper/.venv/bin/python -m unittest discover -s scraper/tests -v
vendor/bin/pint --test
npm run build
```

See the [release and integration workflow](product/release-integration.md) for branch ownership and verification.

## Project-specific schemas and source review

Use the JSON files in `projects/` as examples of project definitions. Use `./scripts/deploy-projects.sh` in the deployment hook after pulling a release. This workspace has not been deployed to production.
