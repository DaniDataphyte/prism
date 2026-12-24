# Shared platform features

| Capability | Current decision | Status |
| --- | --- | --- |
| Project setup | Admins create workspaces from templates or define fields in the project wizard. Developers can also ship project manifests. Both paths store the definition in MySQL. | Available in development |
| Source collection | Projects configure source-specific collection methods. Editors can submit URL corrections for developer testing. | Available in development |
| Editorial review | Preserve the captured article, editable working version and approved publication separately. | Available in development |
| Data access | Offer approved snapshots and editorial exports. Working entries require editorial API access. Expose review and publication status separately. | Available in development |
| Scheduling and archive coverage | Projects set publication windows, refresh intervals and deadlines. One shared scraper slot and resumable archive batches limit server load. See the December integration handoff for verification and rollout status. | Verified locally |
| Suggested editorial fields | The election pilot raised whether the scraper could suggest classifications. The election pilot suggests topics and source-supported editorial fields. Editors review and approve the working draft. | Implemented |

For a proposed change, record the originating project, the user problem, the projects affected, the decision and how to verify the result. Mark implementation and production rollout separately.

### Source library and account roles

The platform Source library lists one type and multiple tags per outlet. Editors and admins submit outlets and create classification terms. The Admin configures a collector profile, runs a real sample, inspects its title, date, URL and body, then certifies that version. Existing project bindings retain their collection settings during migration. Choose certified sources from a project's Sources page. Project keywords and date limits still apply.

For specialised Python extraction, deploy an immutable versioned module in `scraper/sources/` exposing `build_collector(base, config)`. Enter its basename as the profile's `script` (for example `guardian_ng_v1`). Deploy revisions under a new name so the old certified version remains available during testing. The worker verifies the selected file's digest. Profiles also support RSS, embedded feed content, website listings, browser rendering, selectors and fallbacks without a custom module.

Existing platform administrators retain Super Admin access. Under Users & roles, a Super Admin issues Admin, Editor and Supervisor accounts and assigns projects. Admins can certify shared collectors and invite editors into their own assigned projects. Supervisors can monitor assigned projects, write project reports, report source issues and export approved snapshots.


### Reports covering the same incident or issue

In Create project, choose one publication per article, incident or issue. Select the fields to compare across reports and whether to track evidence origins. The local Security Observatory uses incident-level publication and compares fatalities and injuries.

In Review entry, use **Report evidence** to confirm what an outlet reported, identify its evidence origin if known, and link the report to a primary record. A report covering several incidents can be split into incident drafts and linked separately. Editors can revise or remove a link. A separately published incident must first be withdrawn before becoming supporting evidence.

On approval, PRISM compares the recorded claims. For a grouped incident or issue, the editor selects a supported value or leaves a disputed field blank and records the explanation. Individual articles retain their own editorial values. Publishing captures the evidence at approval time. Later evidence edits require another approval to update the public record.

The entries API includes an evidence object with the primary record ID, report count, distinct outlet count, source reports, claims and field decisions. Projects tracking origins count distinct named origins, excluding unknown ones. Editorial exports reflect working records. Approved CSV includes the counts and JSON columns for source reports and field decisions.
