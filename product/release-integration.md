# PRISM release and integration

[Release and Integration chat](codex://threads/01a288ea-e265-75b1-b8f6-55a02cd760d3) coordinates the shared repository at https://github.com/DaniDataphyte/prism.git. Product Direction owns cross-project priorities. Each project chat owns its manifest, editorial rules and pilot.

Use main as the integrated baseline. Start each new change from current origin/main in its own checkout and branch, such as codex/election-<change>, codex/security-<change> or codex/platform-<change>. Hand off the branch, commit, intended behaviour, tests and any database or API changes. Open a draft PR into main. For overlapping changes, assemble them on codex/integration-<release>, resolve shared-file conflicts there and submit the combined PR.

Before promotion, exercise both project definitions, article ingestion and editorial overrides, approval snapshots, CSV and scoped API access. Run the application tests against prism_testing, Python scraper tests, Pint and the frontend build. Check the staged diff for local credentials, collected articles and generated assets. Keep docs/ local. Record the remote commit and distinguish a Git push from a production rollout.
