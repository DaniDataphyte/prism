#!/usr/bin/env bash
set -euo pipefail
# Run after the application release has been pulled and dependencies installed.
# Existing records and editorial work are preserved. No database reset is performed.
cd "$(dirname "$0")/.."
php artisan migrate --force
php artisan prism:sync-projects
php artisan optimize
php artisan queue:restart
