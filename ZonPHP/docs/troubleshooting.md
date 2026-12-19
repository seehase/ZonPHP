# Validation & Troubleshooting

When something looks wrong after installation, upgrades, or configuration changes, ZonPHP includes built-in diagnostics under the **`?`** menu in the top navigation bar.

---

## 1. Built-In Diagnostics (`validate.php`)

1. Open **`?` -> Validate parameters** (`validate.php`) to inspect:
   - Calculated `HTML_PATH`, `ROOT_DIR`, and `DOCUMENT_ROOT`
   - Configuration `ERRORS`, `WARNINGS`, and `INFO` messages
2. Temporarily set `debugEnabled = true` in `parameters.php` to unlock extra collapsible diagnostic panels on `validate.php`:
   - **Debug messages:** Import logs, CSV parser details, lookback hits, and config reload events
   - **Show parameters:** Effective loaded configuration (database and WeeWX passwords are masked)
   - **Show DBcheck:** First/last rows per inverter, table row counts, index checks, and unused legacy tables
   - **Show phpInfo():** Active PHP version and loaded extensions
3. Use **`?` -> Clear session** (`inc/destroy.php`) if cached session values (`STARTDATE`, theme, language, or parameters) seem stale.

> [!TIP]
> Remember to set `debugEnabled = false` again on public installations once troubleshooting is finished.

---

## 2. Common Issues & Fixes

### Missing days or late-arriving CSVs not imported
- For recent delays (up to 14 days by default), verify `importLookbackDays` in `parameters.php` is greater than `0`.
- For older missing days or partially imported/corrected historical CSVs, run an on-demand reconcile with `reconcile.job.php` — see [Late-Arriving CSVs & Reconcile Guide](reconcile.md).

### Charts show wrong times (shifted by 1 or 2 hours)
- Check the pairing of `importLocalDateAsUTC`, `UTC_is_used`, and `timeZone` in `parameters.php` (see [Configuration Reference](configuration.md#understanding-importlocaldateasutc-vs-utc_is_used)).
- If you changed UTC settings, re-import the affected date range using `reconcile.job.php` with `missing_days_only = false` and `force_reimport = true`.

### Broken links, missing CSS, or wrong base URL on shared hosting
- On hosts where `DOCUMENT_ROOT` and `ROOT_DIR` use different symlinked mount paths (common on Strato and some shared hosts), set `overwrite_HTML_PATH` explicitly in `parameters.php`:
  ```ini
  overwrite_HTML_PATH = "/zonphp/"
  ```
  Always include both leading and trailing slashes (or `"/"` if installed in the web root).

### Slow page load or warning during GitHub version check
- Some shared web hosts disable outbound HTTP calls via `file_get_contents()`. Set `checkVersion = false` in `parameters.php`.

### `reconcile.job.php` does not start or stays in folder
- Check that PHP has **write permission** on the `ZonPHP` directory and on `reconcile.job.php` (PHP must be able to create `reconcile.state.php` / `reconcile.log.php` and rename `reconcile.job.php` to `reconcile.done.php`).
- If permissions are read-only, reconcile aborts safely (fail-closed) to avoid an infinite loop; check your PHP error log for details.
- Verify your configured `importer` is one of the 6 supported modern importers listed in [Importers & CSV Formats](importers.md).

### Database connection errors after setup
- Confirm `host`, `username`, `password`, and `database` in `[database]` of `parameters.php`.
- Wrap `password` in double quotes (`"..."`) if it contains characters like `#`, `;`, `!`, `$`, or spaces.
- Verify the database user has `CREATE`, `SELECT`, `INSERT`, `UPDATE`, `DELETE`, and `INDEX` privileges on the ZonPHP database.
