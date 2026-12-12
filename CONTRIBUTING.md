# Development guide

This repository is the Moodle plugin directory. Use a disposable Moodle 5.2 installation with a separate PHPUnit database and data directory. Place the checkout in `public/report/workshopreviews`. Install the standard Workshop module. Run these commands from the Moodle root.

```sh
php admin/cli/upgrade.php --non-interactive
php public/admin/tool/phpunit/cli/init.php
vendor/bin/phpunit --test-suffix _test.php public/report/workshopreviews/tests
```

Never use a course database for PHPUnit. Do not commit credentials, settings, student submissions or identifiable course exports.

## Code map

- `index.php`, `feedback.php`, `progress.php` and `lib.php` are Moodle entry points. Keep access and group checks in the domain services too.
- `classes/reviews.php`, `roster.php`, `analysis.php` and `exports.php` build and format the authorised data set. `dashboard.php` prepares presentation data.
- `classes/planner.php`, `management.php` and `feedback.php` implement allocation, reminders and the post-release response.
- `classes/moderation.php`, `moderation_grade.php`, `moderation_panel.php`, the observer and the task handle moderation and synchronisation.
- `classes/best_comparison.php` calls the installed evaluation method. `simulator.php` computes scenarios in memory. Keep `simulator_panel.php` read-only and test predictions against Moodle recalculations.
- `templates/` owns markup. JavaScript progressively enhances the server-rendered flows.
- `db/` holds schema and upgrades. Review privacy implications in `classes/privacy/` and add a migration with any schema change.
- Update both `lang/en` and `lang/pt`. Add regression tests for behaviour changes, including permissions and failure cases.

## Documentation and packaging

From this repository root, use Node.js 24 and npm. The site has its own lockfile and no runtime dependency is added to Moodle.

```sh
npm ci --prefix docs
npm --prefix docs run dev
npm --prefix docs test
npm --prefix docs run build
npm --prefix docs run preview
```

Keep matching paths in `docs/` and `docs/en/` so that language switching preserves the article. Guide examples must use fictitious data. Record the same exercise in both Moodle interface languages. Keep the Portuguese recording in `docs/public/` and the English recording in `docs/public/en/`. Each has its own `demo.mp4`, `poster.jpg`, `en.vtt` and `pt-PT.vtt`.

In `docs/.vitepress/theme/film.json`, both recordings share chapter titles and transcripts. Use `duration` and `t` for the Portuguese recording and `durationEn` and `tEn` for the English recording, in seconds. Check both caption tracks against the corresponding recording after every edit.

Run `sh scripts/package.sh /path/to/output` to package **the committed HEAD** as a Moodle ZIP. It contains a single `workshopreviews/` root and excludes repository and site tooling through `.gitattributes`. Run the site build after committing plugin changes so the download matches the version. Keep `version.php`, the READMEs, citation and site metadata in sync. GitHub Actions validates both locales, packages the plugin and publishes the site on a push to `main`.

Read [NOTICE.md](NOTICE.md) before contributing. Preserve upstream notices and the licensing scope of each file.
