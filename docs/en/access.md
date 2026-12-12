# Permissions, groups and data

The report uses Workshop capabilities in the activity context. Verify each role with a test account.

## Grant access

| Task | Capabilities under `mod/workshop` |
| --- | --- |
| Open the class report | `view`, `viewallsubmissions`, `viewallassessments` |
| Identify participants | `viewauthornames` and `viewreviewernames` as applicable |
| Allocate and remind | `allocate` and access to both sets of names |
| Moderate and simulate | `overridegrades` plus access to the report |
| Open personal feedback | `submit` or `peerassess` |

In separate groups mode, also check `moodle/site:accessallgroups`. A group selection includes reviews where both author and reviewer belong to that group. Moderation requires access to the author and all reviewers. The reviewer mean is hidden when information is incomplete or reviewer names are protected.

## Data and backups

The report stores replies, ratings and revised versions in `report_workshopreviews_reply`. History, reasons for interventions and moderated values are stored in `report_workshopreviews_mod`. The simulator stores no scenarios.

Workshop’s own backup does not transfer the history and replies in these additional tables. Keep a full database backup before migrating. An override without its matching history is treated as manual.

## Cron and removal

With cron active, the scheduled task checks moderation in open activities every 15 minutes. Check the last run under **Scheduled tasks**. Before uninstalling, restore the original reviews if you want to remove the effect of corrections. Check gradebook locks and overrides separately.
