# NEDO Election Updates

[Dedicated NEDO project agent](codex://threads/01a2b8f1-286f-7041-8468-f090feb108e8) owns the editorial workflow and partner integration.

## Scope

Editors use immutable observer submissions to prepare separate social posts during a selected NEDO reporting cycle. One post can use several submissions. A general media article falls outside this project. PRISM retains private source links for editorial review. The public API serves only approved social copy and approved cards.

## Source and project settings

The workspace slug is `nedo-election-updates`. The [project manifest](../../../projects/nedo-election-updates.json) provisions it with `php artisan prism:sync-projects` after forward migrations. The observer inbox uses the NEDO Partner API directly. Configure `NEDO_API_URL` and `NEDO_TOKEN` on the server. Open **Observer inbox → Import settings**, choose a reporting cycle, optionally select a linked election for context, and choose the import interval. Enable scheduling when the project is ready. Workspace access uses PRISM project assignments.

The verified staging list endpoints are `elections`, `cycles`, `updates`, and `incidents` under `/api/v1/partner`. Both submission endpoints accept `election_cycle_id`, `page` and `per_page`. Updates belong to a cycle and may have no individual election ID. The selected cycle determines collection scope, including when several elections share it. A new scope changes the inbox view and leaves earlier source evidence attached to its posts.

## Import and editorial review

Use **Import now** or `php artisan prism:import-nedo` for a manual import. The existing Laravel scheduler runs due imports when scheduling is enabled. Each pass scans paginated results. A local project, record kind and remote ID identify a submission. Repeat imports preserve the original capture. The inbox shows the last successful import, counts for the latest attempt and any import error. A later attempt can pick up after a partial failure by rescanning.

Updates retain the phase, questionnaire, responses, evidence and submission timestamp. Incidents retain the reported event time, description, category and available attachment references. Private evidence is accessed through the workspace. Media links open the publisher-supplied HTTPS URL and access remains subject to the upstream host. An anonymous HEAD request for one staging incident attachment returned HTTP 200 and image/jpeg. Other attachment availability is determined when the editor opens it. Contributor identity is excluded from stored payloads. Editors can filter updates by phase, search incidents separately and expand any submission to read its evidence. Select individual answers inside **Read submission**, or select an incident. The composer drafts from those selections and groups responses to the same question by location. Pre-election answers use the ward. For other phases the polling unit is shown when supplied. Editors can compare a proposed update after manually editing their copy. Choose **Save draft and preview** to review the selected evidence and public copy.

Publication reserves the selected responses and incidents in the same transaction as the post. Each used item links to its publication in the inbox. Older posts retain their original submission references. Historical selections cannot be inferred at question level.

## Project AI settings

Super admins open **Monitoring projects → Platform AI settings** to choose the shared provider and model, enter credentials, and test the connection with a synthetic request before saving. OpenAI, DeepSeek, Google Gemini, Anthropic Claude and custom OpenAI-compatible endpoints are supported. Saved credentials are encrypted. Existing OpenAI environment settings are used until the first dashboard selection. Project administrators supply editorial instructions and approved examples in **Project AI settings**. **Write with AI** sends the selected textual evidence and the current headline and caption to the provider with that project’s guidance. Attachment files and source payloads are excluded. The result updates the editable composer, with **Undo rewrite** available. Publication still requires explicit approval.

## Verification and handoff

Local verification used staging cycle 15, **2026 Federal General Election**, with no individual contest pinned. At verification there were 11 pre-election updates, 12 election-process updates, 3 post-election updates and 28 incidents. The second import added zero records. The development configuration leaves scheduled imports off.

Regression coverage includes pagination, intersecting remote IDs across updates and incidents, cycle isolation, repeat imports, rollback-safe retries, questionnaire display, private media references and multi-submission draft creation. Buffer account access, organisation/channel configuration and an explicitly approved test destination are needed for a live delivery check. Local PRISM and NEDO staging are the verified environments for ingestion.

## Publication and Buffer

Compose opens the selected submissions alongside the editable post. Editors can save text only or render a 1300 × 1300 PNG using the supplied 19.png background and 18.png layout reference. In the inbox, open an evidence photo and choose **Add image to post**. Review the location and observation time populated from that evidence, enter alt text, then choose **Save draft and preview**. The saved card and social caption open in the inbox. Choose **Save as draft** to keep a private draft, or, with publish permission, select the intended Buffer channels and choose **Approve and publish**. Both decisions clear the composer and preserve the inbox filters and page. Updates and incidents each show up to 30 entries per page. When the selected answer has no observation time, the editor may leave it blank or enter a verified time. Configure trusted attachment domains with NEDO_MEDIA_HOSTS. PHP GD with FreeType is required to render cards. For one evidence item, the final caption appears on the card and accompanies the image on social media. With multiple items, the composer generates an editable card summary and a separate supporting caption. The preview, public image and Buffer upload use the same saved PNG. Publishing requires the project publish permission and freezes that version. Evidence and attachment references require project review access. Supervisors can monitor editorial posts and distribution.

The public JSON endpoints are `GET /api/v1/nedo/posts` and `GET /api/v1/nedo/posts/{id}`. The list accepts `page`, `per_page` (1–100) and `category` (pre, during, post, incident). Approved cards are served by `GET /api/v1/nedo/posts/{id}/card.png`. API-only publication works without Buffer.

Set `BUFFER_API_KEY`, `BUFFER_ORGANIZATION_ID` and a comma-separated `BUFFER_CHANNEL_IDS` allowlist on the server. The editor selects permitted connected channels during approval. Use only the designated test channel for the first live verification. The Laravel scheduler runs `nedo:deliver` each minute. The worker uploads PNG bytes with alt text and requests immediate automatic distribution through Buffer. Network-specific post requirements and errors are returned by Buffer. Buffer-accepted posts are polled for delivery status. If a send result is uncertain, verify the channel directly before using Retry channel. Each channel has its own delivery record.

The development workspace contains observer submissions only. Automated tests use synthetic content and mocked Buffer responses. An actual Buffer account delivery is pending. [Buffer API](https://developers.buffer.com/) · [Media uploads](https://developers.buffer.com/guides/hosting-media.md)

The **Buffer deliveries** workspace page shows one delivery per post and channel. Publishers can retry failed deliveries, cancel queued deliveries, or request cancellation for a pending Buffer post. PRISM checks the current Buffer post before remote cancellation and records cancellation only after confirmation. An unconfirmed send requires checking the channel before retrying.
