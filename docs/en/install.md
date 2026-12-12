# Install and upgrade

This guide is for site administrators. Version **2.2.1** was tested on Moodle 5.2.6 with PHP 8.3 and PostgreSQL 16.

<a class="install-link" href="/moodle-report_workshopreviews/downloads/report_workshopreviews-2.2.1.zip" download>Download ZIP · 2.2.1</a>

## Prerequisites

- Check that you run Moodle 5.2 with Workshop available. The report works with built-in Workshop strategies. Accumulative grading with justifications is optional.
- Back up your database, files and code. Rehearse the change on a staging site.
- Use this page’s ZIP. It contains a single installable `workshopreviews/` directory.

## Install from Moodle

1. Go to **Site administration → Plugins → Install plugins**.
2. Upload `report_workshopreviews-2.2.1.zip` and check that Moodle identifies `report_workshopreviews`.
3. Review the validation results and finish the database upgrade. Keep Moodle cron running so the moderation synchronisation task can run.

## Install on the server

Extract the ZIP so the manifest is at `public/report/workshopreviews/version.php`. Run these commands from the Moodle root as the web service user. Choose just one installation method.

```sh
php admin/cli/upgrade.php --non-interactive
php admin/cli/purge_caches.php
```

## Check the result

In a test Workshop with completed reviews, open **More → Class peer reviews** as a teacher. Check the review list and simulator. Use a test student to check that only personal feedback is available.

## Upgrade safely

Check the installed version on the plugins overview. Keep the directory name when replacing files and allow Moodle to apply upgrades. Version 2 added author responses. Version 2.1 added moderation history and a scheduled task. Version 2.2 introduced the simulator without a new table. To roll back a database migration, restore matching code and database backups together.

[Check permissions and data](./access.md) · [Quick start](./index.md)
