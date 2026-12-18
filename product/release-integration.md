# PRISM release and integration

[Release and Integration chat](codex://threads/01a288ea-e265-75b1-b8f6-55a02cd760d3) coordinates the shared repository at https://github.com/DaniDataphyte/prism.git. Product Direction owns cross-project priorities. Each project chat owns its manifest, editorial rules and pilot.

Keep `main` as the shared baseline. Assign each new monitoring project a dedicated agent and project brief. Project setup and agent handoff do not create a branch or worktree. Create a short-lived branch manually only when a specific feature needs isolation or review. Name it for the feature and merge it into `main` when ready. The integration agent coordinates overlapping edits and verifies changes across projects.

Before promotion, exercise both project definitions, article ingestion and editorial overrides, approval snapshots, CSV and scoped API access. Run the application tests against prism_testing, Python scraper tests, Pint and the frontend build. Check the staged diff for local credentials, collected articles and generated assets. Keep docs/ local. Record the remote commit and distinguish a Git push from a production rollout.
