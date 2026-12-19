# Late-Arriving CSVs & Reconcile Guide

ZonPHP imports daily solar CSV files incrementally. When a logger goes offline and delivers an older day's CSV late — or when an earlier day was only partially imported and later corrected — ZonPHP provides **two complementary mechanisms** to keep your database complete without requiring any extra database tables or cronjobs.

---

## 1. Automatic Lookback Window (`importLookbackDays`)

During every normal import, ZonPHP automatically checks the last `N` calendar days prior to the newest imported day for missing dates in the database.

Configure this in `parameters.php`:

```ini
# Number of past days to check automatically for late-arriving missing CSVs (0 = disabled)
importLookbackDays = 14
```

- **Default:** `14` days.
- **How it works:** Runs one fast indexed lookup on `<prefix>_maand` and imports any missing CSV files found within that window (without dropping timestamps older than `lastImportDate`).
- **Overhead:** ~1–2 ms per import.

---

## 2. Large Initial Imports (Empty Database)

When importing a large backlog (100+ pending CSV files, such as setting up ZonPHP on an empty database with 15 years of files):

- ZonPHP automatically processes files in **time-bounded chunks** (safely below PHP's `max_execution_time`).
- A **themed progress page** shows live progress (`processed / total`, percentage, current plant/date, speed, and ETA) and refreshes automatically until 100% of files are imported.
- Once complete, it automatically redirects back to `index.php`.

---

## 3. On-Demand Reconcile (`reconcile.job.php`)

To recover **older missing days** (beyond `importLookbackDays`) or **verify and repair partially imported / corrected historical CSVs**, use a file-triggered reconcile job.

> [!IMPORTANT]
> Reconcile is **owner-only** by design: it can only be started by placing `reconcile.job.php` in your ZonPHP directory via FTP, SFTP, NAS share, or SSH. External website visitors cannot trigger or modify a reconcile job.

### Quick Start

1. Copy `reconcile.job.php.example` to `reconcile.job.php` inside your `ZonPHP` directory.
2. Edit the options in `reconcile.job.php` — **keep line 1 intact** (`<?php http_response_code(403); exit; ?>`) so direct HTTP access always returns `403 Forbidden`.
3. Open your ZonPHP `index.php` (or `importer/trigger_import.php`) in a browser.
4. Watch the live progress page until completion — it automatically redirects back to `index.php` when finished.
5. Check `reconcile.log.php` on the server for the full summary. Once completed, `reconcile.job.php` is automatically renamed to `reconcile.done.php` so it will not run again.

### Configuration Options (`reconcile.job.php`)

| Option | Default | Description |
| :--- | :--- | :--- |
| `start_date` | *(all)* | Optional lower date bound (`YYYY-MM-DD`). Omit to start from the oldest CSV on disk. |
| `end_date` | *(all)* | Optional upper date bound (`YYYY-MM-DD`). Omit to scan up to the newest CSV on disk. |
| `plants` | *(all)* | Optional comma-separated plant names (must match `plantNames` in `parameters.php`). |
| `missing_days_only` | `true` | `true`: only import days completely missing in DB (very fast, `< 1 s` for 15 years). `false`: full verify — parses CSVs and compares row count & daily kWh against DB to detect and repair partial or corrected days. |
| `dry_run` | `false` | `true`: preview only — logs all missing/mismatched days to `reconcile.log.php` without modifying the DB. |
| `force_reimport` | `false` | `true`: force-replace every day in the date range even if counts & kWh already match (useful after changing timezone/UTC settings). Ignored when `missing_days_only = true`. |
| `max_seconds_per_run` | `20` | Max seconds per web chunk (`5..300`). Automatically leaves a 10 s safety margin below PHP's `max_execution_time` (commonly 30 s on Apache/FastCGI/shared hosting) so the web server never aborts with HTTP 500. |
| `show_progress_page` | `true` | `true`: show the themed auto-refreshing progress card. `false`: keep showing normal dashboard charts with a slim progress banner below the top menu. |

### Common Recipes

#### Find & import missing days across all years (Fast, < 1 s)

```php
<?php http_response_code(403); exit; ?>
missing_days_only = true
dry_run = false
```

#### Preview all missing or partial/corrected days since 2022 (No DB changes)

```php
<?php http_response_code(403); exit; ?>
start_date = 2022-01-01
missing_days_only = false
dry_run = true
max_seconds_per_run = 30
```

#### Full verify & repair with longer chunks on a NAS

```php
<?php http_response_code(403); exit; ?>
missing_days_only = false
dry_run = false
max_seconds_per_run = 120
show_progress_page = true
```

---

## 4. Optional CLI Execution (NAS / Docker / SSH)

If you have shell access and want to run a full 15-year reconcile in one continuous pass without waiting for browser refreshes:

```bash
# Run an existing reconcile.job.php to completion
php ZonPHP/cli/reconcile.php

# Or run directly with CLI flags (defaults to --missing-only --dry-run)
php ZonPHP/cli/reconcile.php --missing-only --dry-run
php ZonPHP/cli/reconcile.php --missing-only --apply
php ZonPHP/cli/reconcile.php --full-verify --start-date=2023-01-01 --apply
```

> [!NOTE]
> `cli/reconcile.php` strictly enforces `PHP_SAPI === 'cli'` and returns `403 Forbidden` if requested through a web server.

---

## 5. Data Preservation, Crash Recovery & Security

- **Existing DB years without CSVs are never deleted:** Reconcile only inspects CSV files that physically exist on disk. If you deleted old CSV files from 2011–2015, those database years remain completely untouched.
- **Corrupt or empty CSVs never erase DB data:** If a CSV has 0 valid rows, reconcile logs a skip notice and preserves existing database rows for that day.
- **Automatic timeout & crash recovery:** Progress is checkpointed atomically to `reconcile.state.php` every ~3 seconds, each day is replaced inside a MySQL transaction, and locking uses OS kernel `flock()` plus MySQL `GET_LOCK()` (both release automatically if PHP is killed or times out — no deadlock).
- **Direct HTTP protection:** All reconcile files (`reconcile.job.php`, `reconcile.done.php`, `reconcile.log.php`, `reconcile.state.php`, `reconcile.lock.php`, `import.state.php`) start with `<?php http_response_code(403); exit; ?>`, returning `403 Forbidden` on Apache, Nginx, Synology, MAMP, and Docker.
- **Write permissions:** PHP must have write permission in the `ZonPHP` folder to create `reconcile.log.php` / `reconcile.state.php` and rename `reconcile.job.php` to `reconcile.done.php`. If the folder is read-only, reconcile fails safely and logs a message to the PHP error log instead of looping.
- **Supported importers:** `sunny_explorer`, `sunny_explorer_multi`, `sunny_explorer_multi_cumulated`, `sunny_webbox_csv`, `sunny_webbox_csv_ta`, and `import_json`.
