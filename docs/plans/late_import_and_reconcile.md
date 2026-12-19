# Plan: Late-Arriving CSVs (Lookback Window) & File-Triggered Background Reconcile (`reconcile.job.php`)

## 1. Problem Statement & Root-Cause Analysis

Currently, if a CSV file for an earlier day (e.g., day `N-3`) arrives after day `N` was already imported — or if a previously imported day was partial/corrupted and later corrected on disk — ZonPHP silently ignores it.

In the existing codebase, **three separate mechanisms** cause this behavior:

1. **Forward-only file discovery (`inc/common.php` -> `getFilesToImport()`)**
   - Starts strictly from midnight of `$lastImportDate` (`SELECT ... FROM <prefix>_dag WHERE Naam = ? ORDER BY Datum_Dag DESC LIMIT 1`) and scans forward day-by-day up to `tomorrow` (capped at 365 days per run).
   - Any file with a date earlier than `$lastImportDate` is never considered.

2. **Row-level `$lastImportDate` cutoff inside every importer's `mapLinesToDBValues()`**
   - `sunny_explorer.php`, `sunny_explorer_multi.php`, `sunny_explorer_multi_cumulated.php`, `sunny_webbox_csv.php`, `sunny_webbox_csv_ta.php`, and `import_json.php` all skip any row with `rowTimestamp <= $lastImportTs`.
   - Even if `getFilesToImport()` returned day `N-3`, every row in day `N-3` would still be dropped because its timestamps are older than day `N`.

3. **Append-only DB writes (`inc/common.php` -> `prepareAndInsertData()`)**
   - Uses `INSERT IGNORE INTO <prefix>_dag ...`, so existing rows for a partially imported or corrected day are never updated, and stale/bad rows from an earlier faulty import are never removed.
   - Emptying the database and re-importing everything is **not viable** for all users:
     - Some installations no longer have all old CSV files (wiping the DB would permanently destroy older years).
     - Re-importing 15+ years (~5,500+ CSVs per plant) in one HTTP request hits PHP's `max_execution_time`.

---

## 2. Design Goals & Principles

- **Zero additional database tables:** Keep ZonPHP's existing schema (`<prefix>_dag` and `<prefix>_maand`) completely untouched.
- **Minimal owner effort:** No cronjob setup required, no login/password management or admin panel to maintain.
- **Owner-only by construction:** Triggered solely by placing a `reconcile.job.php` file on the server (FTP / SFTP / NAS share / Docker volume) — the same filesystem trust boundary used to edit `parameters.php` and upload CSVs. Impossible to initiate from outside over HTTP.
- **Two independent, complementary layers:**
  1. **Automatic Sliding Lookback Window** on normal imports (fast, stateless, solves everyday late-arriving files automatically).
  2. **On-Demand Chunked Background Reconcile (`reconcile.job.php`)** for full-history missing days and partial/corrected CSV repair without PHP timeouts.
- **Zero external file leaks (Apache & Nginx safe):** All reconcile files (`reconcile.job.php`, `reconcile.done.php`, `reconcile.log.php`, `reconcile.state.php`, `reconcile.lock.php`) use `.php` with `<?php http_response_code(403); exit; ?>` on line 1, so direct HTTP access returns `403 Forbidden` out of the box on every web server without needing `.htaccess` or Nginx rules.
- **Strict data preservation:** Reconcile only inspects CSV files physically present on disk. DB days without a CSV on disk are **never touched**, and corrupt/0-byte CSVs **never delete** existing DB rows.

---

## 3. Architecture Overview

```mermaid
flowchart TD
    subgraph L1["Layer 1: Normal Import (Independent, Every Import Run)"]
        N1["Normal forward window: lastImportDate .. tomorrow"]
        N2["Lookback window: (lastImportDate - importLookbackDays) .. (lastImportDate - 1d)"]
        N3["1 indexed SQL query on _maand -> find missing dates in lookback window"]
        N4["Import missing lookback files WITHOUT lastImportDate row cutoff"]
        N1 --> N2 --> N3 --> N4
    end

    subgraph L2["Layer 2: On-Demand Reconcile (Triggered ONLY by reconcile.job.php on disk)"]
        J0["Owner places reconcile.job.php in ZonPHP root"]
        J1["import_data.php checks is_file('reconcile.job.php') (~0.01 ms when absent)"]
        J2["Acquire OS flock() + MySQL GET_LOCK (auto-released on crash) + verify writability"]
        J3["Load config from reconcile.job.php + resume cursor from reconcile.state.php"]
        J4{"missing_days_only?"}
        J5["true: scandir() vs _maand dates -> import only missing files (< 1 s for 15 yrs)"]
        J6["false: parse CSVs in time-bounded chunks vs batched _dag & _maand summaries"]
        J7{"dry_run?"}
        J8["Record diff in reconcile.log.php (no DB writes)"]
        J9["Atomic Day Replace (TX: DELETE day + INSERT _dag + REPLACE _maand)"]
        J10{"More files remaining?"}
        J11["Save cursor to reconcile.state.php (next request continues)"]
        J12["Write summary to reconcile.log.php, rename reconcile.job.php -> reconcile.done.php, clean state"]

        J0 --> J1 --> J2 --> J3 --> J4
        J4 -- true --> J5 --> J7
        J4 -- false --> J6 --> J7
        J7 -- true --> J8 --> J10
        J7 -- false --> J9 --> J10
        J10 -- Yes --> J11
        J10 -- No --> J12
    end
```

---

## 4. Layer 1: Sliding Lookback Window (Independent Normal Import Fix)

Works completely independently of `reconcile.job.php`, with **no new tables** and ~1–2 ms overhead:

- **New parameter in `parameters.php`:**
  ```ini
  # Number of past days to check automatically for late-arriving missing CSVs (0 = disabled)
  importLookbackDays = 14
  ```
- **How it works on normal import:**
  1. Keep the existing forward scan from `$lastImportDate` to `tomorrow` (still appending new rows for today/new days).
  2. When `importLookbackDays > 0` and `$lastImportDate !== NODATE`:
     - Query existing dates in `<prefix>_maand` for the lookback window using a prepared statement:
       ```sql
       SELECT DISTINCT DATE(Datum_Maand) AS d
       FROM <prefix>_maand
       WHERE Naam = ? AND Datum_Maand >= ? AND Datum_Maand < ?
       ```
     - Check only those `<= 14` past calendar dates on disk (`file_exists()`).
     - Any date that has a CSV on disk and is **absent** in `<prefix>_maand` is imported with `$ignoreLastImportCutoff = true` (so rows older than `$lastImportDate` are **not** dropped!).
  3. **Empty / snow-day CSV avoidance:** If a CSV in the lookback window parses to 0 valid rows (e.g., 0-byte or winter snow day), store its filename+mtime in `$_SESSION['emptyLookbackFiles']` for the current session so it is not re-parsed on every page reload (and naturally ages out after 14 days).

---

## 5. Layer 2: On-Demand Background Reconcile (`reconcile.job.php`)

### 5.1 Job Configuration File (`reconcile.job.php`)
We ship a template **`ZonPHP/reconcile.job.php.example`** (ignored by ZonPHP). To start a reconcile, the owner copies/renames it to **`ZonPHP/reconcile.job.php`** (keeping line 1 so direct web access always returns `403 Forbidden`):

```php
<?php http_response_code(403); exit; ?>
# Optional: restrict date range (YYYY-MM-DD). Omit to scan all available CSV files.
# start_date = 2021-12-26
# end_date = 2026-12-31

# Optional: comma-separated plant names (must match plantNames in parameters.php). Omit for all plants.
# plants = SEEHASE

# true  = only import days completely missing in the database (very fast: < 1 s for 15 years)
# false = full verify: compare every CSV against DB to also detect & fix partial or corrected days
missing_days_only = true

# true  = preview only: write all detected missing/mismatched days to reconcile.log.php without modifying DB
# false = apply fixes to the database
dry_run = false

# Optional: force-reimport every CSV in the date range even if row count & total kWh match DB
# (useful after changing timezone/UTC settings). Ignored when missing_days_only = true.
force_reimport = false

# Optional: max wall-clock seconds per chunk (default: 30; supports up to 300).
# Automatically capped below PHP's effective max_execution_time - 5s when PHP enforces a lower limit.
# State is checkpointed every ~3s, so even a hard timeout recovers automatically on the next run.
max_seconds_per_run = 30

# true  = show a themed auto-refreshing progress card page while running (finishes unattended)
# false = keep rendering normal dashboard with a slim themed progress banner below the top menu
show_progress_page = true
```

### 5.2 How Triggering, Chunking & Progress Display Work (Zero Cronjob, Zero Timeouts)
1. **How a run is triggered:**
   - Every normal page load (`index.php`, `pages/*.php`, and `importer/trigger_import.php`) includes `inc/connect.php` → `inc/import_data.php`.
   - At the end of `inc/import_data.php`, ZonPHP checks `is_file(ROOT_DIR . '/reconcile.job.php')` (~0.01 ms when absent; `inc/reconcile.php` is not even loaded unless the file exists).
   - As soon as the owner drops `reconcile.job.php` into the ZonPHP root, the **next load of `index.php` (or `trigger_import.php` / `autoReload`)** automatically starts it.
2. **Time budget (`max_seconds_per_run`) & automatic timeout recovery:**
   - Default `max_seconds_per_run = 30` (owner can configure up to `300`, e.g., for NAS/Docker setups where 300 files take ~90 s).
   - On chunk start, ZonPHP attempts `@set_time_limit($maxSeconds + 15)` (ignored harmlessly if restricted by host) and computes the soft stop budget as `min($maxSeconds, $effectivePhpLimit - 5)` when PHP enforces a finite `max_execution_time`.
   - **Continuous checkpointing (every ~3 s or 10 files, and after every DB repair):** `reconcile.state.php` is updated atomically (`write .tmp` + `rename()`) throughout the chunk — **not** just at the end.
   - **What happens if `max_seconds_per_run = 300` still hits a hard timeout (e.g., PHP fatal at 60 s or web-server kill):**
     1. Every already-completed day was committed in its own DB transaction and checkpointed in `reconcile.state.php` at most ~3 seconds earlier.
     2. Any in-flight day transaction is **automatically rolled back** by MySQL when PHP dies.
     3. Both OS `flock()` and MySQL `GET_LOCK()` are **automatically released** the instant the process terminates (zero deadlock).
     4. A `register_shutdown_function()` performs a best-effort final checkpoint if PHP exits via timeout.
     5. The very next trigger immediately acquires the lock and **resumes automatically** from the last checkpoint — repeating at most 1–3 seconds of read work, with guaranteed forward progress and zero data corruption.
   - `ignore_user_abort(true)` is enabled during a chunk so if a browser or reverse proxy times out the HTTP connection at 60 s, the PHP worker keeps running cleanly in the background while updating `reconcile.state.php`.
3. **Themed Progress UI (`inc/progress_view.php` + `inc/styles/progress.css`) — Reconcile & Large Initial Imports:**
   - **Self-contained, themed & localized:** Uses ZonPHP's logo (`inc/images/logo_reverse.svg`), active theme colors (`$colors`), local CSS (`inc/styles/progress.css` — no external CDN, works offline on NAS), and localized strings (`en`, `de`, `fr`, `nl`).
   - **Full-page centered progress card (`show_progress_page = true` or large initial import):**
     - **Header:** ZonPHP logo, farm name, clear mode title (`Reconcile in progress` / `Initial import in progress`), and live status badge (`Running` / `Dry Run`).
     - **Animated progress bar:** Smooth themed progress bar with subtle CSS pulse/stripes and exact percentage (e.g., `25.3%`, `role="progressbar"`).
     - **Stat tiles (clean responsive grid):**
       - **Files:** `1,420 / 5,618`
       - **Plant & Current Date:** `SEEHASE` · `2015-03-14`
       - **Throughput & ETA:** `~18.5 files/s` · `~3m 45s remaining` (computed from elapsed time & processed count)
       - **Counts:** Reconcile shows `Missing: 2 · Mismatched: 1 · Repaired: 3`; initial import shows `Imported: 320 · Remaining: 5,298`.
     - **Auto-refresh & auto-redirect on completion:** `<meta http-equiv="refresh" content="2">` plus a manual `"Refresh now"` link automatically drives remaining chunks to 100%. Once the final chunk finishes, it shows a brief `100% Complete` summary card and automatically redirects to `index.php` after 3 seconds (`<meta http-equiv="refresh" content="3;url=...">` + `"Go to Dashboard"` button), invalidating cached session date bounds (`lastupdate`, `STARTDATE`, `date_minimum`) so charts immediately reflect all newly imported/repaired days. Any other open tab refreshing after completion simply loads `index.php` directly.
     - **Live progress for concurrent visitors:** If another request arrives while a chunk is already running (lock held), it does **not** block or fail — it immediately renders the card using the latest ~3 s checkpoint from `reconcile.state.php` / `import.state.php`.
   - **Slim top progress banner (`show_progress_page = false`):**
     - Renders normal dashboard charts with a sleek, compact themed progress strip right below the navbar showing an inline progress bar, percentage, processed/total count, and ETA (chunks advance quietly via `autoReload` / page loads, or after `fastcgi_finish_request()` on PHP-FPM).
   - **Privacy & XSS safety:** Only sanitized counts, percentages, ETA, current date, and plant name are displayed (strict `(int)`/`(float)` casts + `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`, zero `innerHTML`). Detailed per-file diffs remain strictly inside 403-protected `reconcile.log.php`.
   - **Large normal imports (e.g., empty DB with 100+ files queued):**
     - Reuses the **exact same** chunking + `import.state.php` (403-guarded) + themed auto-refreshing progress card whenever a normal import detects a large backlog (`>= 100` files to import, removing the old hardcoded 365-day cliff!).
     - Instead of hanging on a blank white screen for 90+ seconds (or timing out on a 15-year initial load), ZonPHP imports in safe time-bounded chunks, displays live progress + ETA, and auto-refreshes until all historical files are imported.
   - **Optional CLI accelerator (`cli/reconcile.php`):** Owners with SSH/Docker/NAS terminal access can run `php ZonPHP/cli/reconcile.php` to execute the exact same `reconcile.job.php` continuously to completion in one go (`max_execution_time = 0`, ignoring `max_seconds_per_run`).
4. **Completion & Auto-Disarm:**
   - When all files are processed, ZonPHP writes a clear summary to `reconcile.log.php` (first line `<?php http_response_code(403); exit; ?>` followed by plain-text log lines), deletes `reconcile.state.php`, and **renames `reconcile.job.php` → `reconcile.done.php`** (preserving the original job config while guaranteeing it never re-triggers automatically and stays 403-protected).

### 5.3 How Full Verify Works Without Metadata Tables (`missing_days_only = false`)
Instead of maintaining a persistent hash table in the DB, each chunk compares CSVs directly against the existing `_dag` and `_maand` tables:

1. **Scan files:** `scanPlantImportFiles()` lists all valid daily CSVs in `[start_date, end_date]` sorted chronologically.
2. **Batched DB summary lookup (fast!):**
   - Load `_maand` totals for the plant in 1 query:
     ```sql
     SELECT DATE(Datum_Maand) AS day_date, Geg_Maand
     FROM <prefix>_maand
     WHERE Naam = ? AND Datum_Maand >= ? AND Datum_Maand <= ?
     ```
   - For the chunk's date span (e.g., 1 month or the next 100 CSVs), load `_dag` aggregates in 1 query:
     - When `importLocalDateAsUTC = false`:
       ```sql
       SELECT DATE(Datum_Dag) AS day_date, COUNT(*) AS row_cnt, MAX(kWh_Dag) AS max_kwh
       FROM <prefix>_dag
       WHERE Naam = ? AND Datum_Dag >= ? AND Datum_Dag < ?
       GROUP BY DATE(Datum_Dag)
       ```
     - When `importLocalDateAsUTC = true`: fetch `(Datum_Dag, kWh_Dag)` for the chunk's UTC range (covering `[chunkStartLocal - 1d, chunkEndLocal + 1d]`) and bucket by local calendar date in PHP using `$params['timeZone']`. This handles DST transitions accurately without relying on MySQL server timezone tables!
3. **Compare & selectively repair:**
   - Parse each CSV using the importer adapter (`$lastImportDate = null`).
   - **Data-preservation guard:** If the CSV has 0 valid rows (0-byte, corrupt, snow day), log `SKIP (empty/invalid)` and **never delete** existing DB rows.
   - Compare `(csvRowCount, csvFinalKwh)` against DB `(dagRowCount, dagMaxKwh, maandKwh)`:
     - **Match** (`dagRowCount === csvRowCount`, `abs(dagMaxKwh - csvFinalKwh) <= 0.005`, `abs(maandKwh - csvFinalKwh) <= 0.005`, and `!force_reimport`) → **no DB write!**
     - **Missing or Mismatch** → if `dry_run = true`, log the diff; if `dry_run = false`, call `replaceDayData()` to atomically replace that single day in `_dag` and `_maand`.

---

## 6. Key Technical Details & Edge Cases

### 6.1 Atomic Day Replacement (`replaceDayData()`)
- Uses **prepared statements** (`mysqli_prepare` + `mysqli_stmt_bind_param`) inside a **transaction** (`mysqli_begin_transaction` / `commit` / `rollback`):
  1. Compute exact DB timestamp bounds `[dayStart, dayEnd)` for the file's local calendar date (converting `YYYY-MM-DD 00:00:00` .. `(YYYY-MM-DD + 1 day) 00:00:00` from `$params['timeZone']` to `UTC` when `importLocalDateAsUTC = true`).
  2. `DELETE FROM <prefix>_dag WHERE Naam = ? AND Datum_Dag >= ? AND Datum_Dag < ?`
  3. Batch `INSERT INTO <prefix>_dag (IndexDag, Datum_Dag, Geg_Dag, kWh_Dag, Naam) VALUES ...` (chunked, e.g., 200 rows/statement).
  4. `DELETE FROM <prefix>_maand WHERE Naam = ? AND Datum_Maand = ?`
  5. `INSERT INTO <prefix>_maand (IndexMaand, Datum_Maand, Geg_Maand, Naam) VALUES (?, ?, ?, ?)` using the final `cummulatedkWh` and canonical `YYYY-MM-DD`.
  6. `COMMIT` (or `ROLLBACK` on error — never leaves a half-deleted day).

### 6.2 Strict Filename & Date Matching (`scanPlantImportFiles()`)
- Resolves the plant directory with `realpath()` and enforces `$realFile` stays strictly inside `$realPlantDir . DIRECTORY_SEPARATOR` (rejects symlinks/traversal).
- Verifies exact prefix, exact extension, and strict `DateTime::createFromFormat('!' . $datePattern, $datePart)` with round-trip check `$dt->format($datePattern) === $datePart`.
- Automatically ignores monthly summary files (e.g., `seehase-201904.csv`) and unrelated files.

### 6.3 Importer Scope & `sunny_explorer_multi`
- **Supported (all 6 modern importers):**
  - `sunny_explorer`, `sunny_explorer_multi`, `sunny_explorer_multi_cumulated`, `sunny_webbox_csv`, `sunny_webbox_csv_ta`, `import_json`.
- **`sunny_explorer_multi`:** Parses each multi-inverter CSV once and checks/repairs every configured plant column (`$index = 0..N-1`) individually against that plant's `_dag` and `_maand` rows.
- **Unsupported legacy importers** (`solarlog`, `hyperion`, `suo`, `sunnybeam_bt`): Detected cleanly; `reconcile.job.php` logs an explanatory message to `reconcile.log.php` and renames itself to `reconcile.done.php` without modifying the DB.

### 6.4 Fail-Closed Permission, Concurrency & Deadlock Prevention
- **Read-only filesystem trap:** Before processing a chunk, verify PHP can write `reconcile.lock.php` / `reconcile.state.php` / `reconcile.log.php` and rename `reconcile.job.php` (`is_writable(ROOT_DIR)` and `is_writable($jobFile)`). If not writable, **fail closed** (abort immediately and log a clear permission message via `addDebugInfo()` / `error_log()`) so ZonPHP never enters an infinite loop re-running an un-renamable `reconcile.job.php`.
- **Deadlock-free locking (crash / `SIGKILL` safe):**
  - Never use a naive "lockfile exists = locked" check (which deadlocks permanently if PHP is killed).
  - Instead, combine **two auto-releasing locks**:
    1. **OS kernel file lock:** `flock($lockFp, LOCK_EX | LOCK_NB)` on `reconcile.lock.php`. The lock lives on the **open file descriptor in the OS kernel**, not on file existence. If the PHP process is killed (`SIGKILL`, OOM, PHP fatal timeout, web server crash), the OS immediately closes its file descriptors and releases the lock automatically.
    2. **MySQL session advisory lock:** `SELECT GET_LOCK('zonphp_reconcile_<db>_<prefix>', 0)`. Bound to the MySQL client connection (also handles NFS/SMB where `flock()` can be unreliable). The moment a killed PHP process's DB socket closes, MySQL automatically releases the lock.
  - **Transaction & resume safety on crash:** Each day replacement runs inside a MySQL transaction (`BEGIN`..`COMMIT`). If killed mid-file, MySQL automatically rolls back the partial day, and `reconcile.state.php` is only updated (via atomic temp-write + `rename()`) **after** commit — so the next trigger cleanly resumes at the interrupted day with zero corruption and zero deadlock.
- **Inter-chunk cooldown:** Enforce a short cooldown between chunks (e.g., `5 s`, checked via `reconcile.state.php` timestamp) so concurrent visitors or rapid page refreshes cannot stack chunks or saturate CPU/disk.
- **Job file change detection:** Store a SHA-256 fingerprint of `reconcile.job.php` inside `reconcile.state.php`. If the owner edits `reconcile.job.php` mid-run (e.g., switches `dry_run = true` → `false`), reset the cursor cleanly and start fresh.

---

## 7. Security Considerations

- **Owner-only authorization without passwords or web attack surface:**
  - There is **no** HTTP endpoint to create, upload, modify, or trigger a reconcile job, and no URL query parameter (`?reconcile=...`).
  - Only someone with direct filesystem write access to the server (FTP/SFTP/NAS/SSH) can place `reconcile.job.php`.
  - Auto-renaming `reconcile.job.php` → `reconcile.done.php` ensures an external visitor can never re-run a completed job.
- **Protecting all reconcile files from direct HTTP access (Apache, Nginx, IIS, NAS):**
  - Every file uses `.php` with `<?php http_response_code(403); exit; ?>` on line 1:
    - `reconcile.job.php` (owner input; line 1 stripped before INI parsing)
    - `reconcile.done.php` (renamed from `reconcile.job.php` upon completion)
    - `reconcile.log.php` (human-readable plain-text log lines appended below line 1)
    - `reconcile.state.php` / `import.state.php` (internal resume cursor JSON on line 2)
    - `reconcile.lock.php` (persistent empty lock target for `flock()`)
  - Requesting any of them from a browser returns `403 Forbidden` with an empty body on **every** PHP-enabled web server — no `.htaccess` or Nginx configuration required.
  - **No sensitive data in `reconcile.log.php`:** Log only relative filenames (e.g., `seehase-20230929.csv`), plant name, date, and generic counts/statuses — never log absolute server paths (`ROOT_DIR`), DB credentials, or raw SQL errors.
- **Strict input validation & SQL/Filesystem safety:**
  - Validate every `reconcile.job.php` field against strict allow-lists (`start_date`/`end_date` as valid `Y-m-d`, `plants` in `PLANT_NAMES`, booleans strictly boolean, `max_seconds_per_run` clamped to `5..300` in web SAPI and soft-capped to effective `max_execution_time - 5s`; max job file size `64 KB`; reject symlinks).
  - Escape all values rendered in the minimal progress page / info banner using `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` and strict `(int)` casts (zero `innerHTML`, zero raw filenames/server paths/SQL errors exposed).
  - Use `mysqli_prepare` + `mysqli_stmt_bind_param` for all new/modified DB queries — zero SQL string concatenation.
  - Validate CSV paths with `realpath()` + trailing `DIRECTORY_SEPARATOR` boundary check and `10 MB` max file size.
  - Zero `exec()` / `shell_exec()` / `proc_open()` calls anywhere.
  - Any optional status output rendered in `validate.php` (only when `debugEnabled = true`) must escape all values with `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.
- **Deferred security notes (`TODO(security)`):**
  - `TODO(security)`: Web-based interactive authentication (OAuth/MFA/login UI) is intentionally omitted in favor of filesystem-based owner authorization (`reconcile.job.php`) to eliminate credential-storage and web-auth attack surface on public self-hosted installations.
  - `TODO(security)`: Database mTLS and least-privilege DB user credentials are managed by the host owner in `parameters.php`; documentation should recommend a non-`root` DB user scoped to the ZonPHP database.

---

## 8. Phased Implementation Plan

### Phase 1: Lookback Window & Importer Decoupling (Immediate Fix for Late CSVs)
- **`[MODIFY] inc/load_parameters.php` & `parameters.php`:** Add `importLookbackDays` (default `14`, integer `>= 0`).
- **`[MODIFY] inc/common.php`:**
  - Add `scanPlantImportFiles()` (strict prefix/extension/date validation + `realpath()` boundary check).
  - Add `replaceDayData()` (prepared statements, transaction, UTC-aware local-day deletion + batch insert into `_dag` + update `_maand`).
  - Add `getMissingLookbackFiles()` using 1 prepared query on `<prefix>_maand` for the last `importLookbackDays` days.
- **`[NEW] inc/importer_registry.php`:** Thin adapter wrapping the 6 modern importers (`sunny_explorer`, `sunny_explorer_multi`, `sunny_explorer_multi_cumulated`, `sunny_webbox_csv`, `sunny_webbox_csv_ta`, `import_json`) to parse a single CSV with optional `$lastImportDate = null` (no row cutoff).
- **`[MODIFY] importer/sunny_explorer*.php`, `sunny_webbox_csv*.php`, `import_json.php`:** Support `$lastImportDate = null` for backfill/reconcile files and invoke `getMissingLookbackFiles()` during normal import.

### Phase 2: File-Triggered Chunked Reconcile Engine (`reconcile.job.php`)
- **`[NEW] inc/reconcile.php`:** Implement the stateless-DB, file-driven `ReconcileRunner`:
  - Safe `reconcile.job.php` parser (strips `<?php ... ?>` guard line) & strict allow-list validator.
  - Writability pre-check (fail-closed) + OS `flock()` on `reconcile.lock.php` + MySQL `GET_LOCK` + cooldown.
  - Resumable state persistence in `reconcile.state.php` (`<?php http_response_code(403); exit; ?>` + JSON).
  - Fast `missing_days_only = true` path (`scandir()` vs `_maand`).
  - Deep `missing_days_only = false` path (batched `_dag` & `_maand` summaries vs parsed CSV, `dry_run`, `force_reimport`, data-preservation guard).
  - Clean completion: final summary in `reconcile.log.php` (403 PHP-guarded), rename `reconcile.job.php` → `reconcile.done.php`, delete `reconcile.state.php`.
- **`[NEW] inc/progress_view.php` & `inc/styles/progress.css`:** Shared themed progress card page (logo, animated progress bar, stat tiles, throughput/ETA, auto-refresh) and slim top progress banner for both reconcile and large initial imports.
- **`[MODIFY] inc/language/{en,de,fr,nl}.ini`:** Add localized labels for progress titles, counters, ETA, and status badges.
- **`[MODIFY] inc/topmenu.php`:** Render the slim top progress banner when a background reconcile is active with `show_progress_page = false`.
- **`[MODIFY] inc/import_data.php`:**
  - Check `is_file(ROOT_DIR . '/reconcile.job.php')` and run 1 chunk (or render the live progress view from `reconcile.state.php` when another worker holds the lock).
  - Reuse the same time-bounded chunking + `import.state.php` + themed progress card when normal import detects a large backlog (`>= 100` files, e.g., empty DB initial import).
- **`[NEW] reconcile.job.php.example`:** Documented template file (including the `<?php http_response_code(403); exit; ?>` guard line).

### Phase 3: Optional CLI Wrapper (`cli/reconcile.php`)
- **`[NEW] cli/reconcile.php`:**
  - Strictly enforces `PHP_SAPI === 'cli'` (returns `403 Forbidden` via web).
  - Runs the same `ReconcileRunner` continuously until completion (`max_execution_time = 0`), reading `reconcile.job.php` or optional CLI flags (`--start-date`, `--end-date`, `--missing-only`, `--dry-run`, `--apply`).

### Phase 4: In-App Markdown Documentation Viewer, `"?"` Menu & `README.md` Update
- **`[NEW] ZonPHP/docs/reconcile.md` (inside `ZonPHP/` so it deploys with the web app):**
  - User-facing Markdown guide covering:
    - Automatic late-arriving CSV recovery (`importLookbackDays` in `parameters.php`).
    - Large initial import progress behavior (empty DB / 100+ files).
    - Full `reconcile.job.php` reference (all options, `reconcile.job.php.example` setup, browser/CLI trigger, reading `reconcile.log.php`, auto-rename to `reconcile.done.php`, data-preservation guarantees, common recipes, and permission/security notes).
  - Designed for future growth: any additional `.md` files placed in `ZonPHP/docs/` (and optional localized overrides under `ZonPHP/docs/<lang>/`) are automatically discovered and selectable.
- **`[NEW] ZonPHP/inc/markdown.php`:**
  - Lightweight, zero-dependency, offline-safe server-side Markdown-to-HTML renderer supporting headings, paragraphs, fenced & inline code, bold/italic, ordered/unordered lists, blockquotes/callouts, tables, horizontal rules, and links.
  - **XSS-safe by design:** Escapes all raw input with `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` prior to inline formatting (no raw HTML passthrough), quotes all HTML attributes, strictly allow-lists link schemes (`https://`, `http://`, relative `#anchor`, and `?doc=<slug>` — blocking `javascript:`/`data:`), and adds `rel="noopener noreferrer"` on external links.
- **`[NEW] ZonPHP/docs.php` & `ZonPHP/inc/styles/docs.css`:**
  - Themed documentation viewer matching ZonPHP's navbar/theme colors, with a sidebar/selector listing all `.md` docs in `ZonPHP/docs/` (display title parsed from the first `# Heading`, falling back to filename).
  - Strict `?doc=<slug>` validation against the allow-list of discovered `.md` files + `realpath()` boundary check inside `ZonPHP/docs/` + max file size limit (1 MB) + no symlinks.
- **`[MODIFY] ZonPHP/inc/topmenu.php` & `ZonPHP/inc/language/{en,de,fr,nl}.ini`:**
  - Add a **"Documentation"** entry in the `"?"` dropdown menu linking to `docs.php` (with localized labels in `en`, `de`, `fr`, `nl`).
- **`[MODIFY] README.md`, `ZonPHP/parameters.php` & `ZonPHP/reconcile.job.php.example`:**
  - Update [README.md](file:///Applications/MAMP/htdocs/ZonPHP/README.md) with an overview of `importLookbackDays`, chunked initial imports, `reconcile.job.php`, and the in-app Documentation viewer (`?` menu -> `docs.php`), linking to `ZonPHP/docs/reconcile.md`.
  - Add clear inline comments in `ZonPHP/parameters.php` and `ZonPHP/reconcile.job.php.example`.

---

## 9. Verification Plan

### 9.1 Functional & Performance Tests (MAMP PHP 8.3 / 8.4 + Localhost MySQL)
1. **Late-arriving CSV test (Layer 1 — Lookback Window):**
   - Import day `N` (e.g., `2026-03-21`), place `seehase-20260318.csv` (`N-3`) into `SEEHASE/`, trigger normal import → verify `2026-03-18` is imported into both `_dag` and `_maand` without dropping rows `<= lastImportDate`.
2. **Fast missing-days reconcile (`missing_days_only = true`):**
   - Against a test DB missing `2023-09-29, 2024-10-06, 2025-04-21, 2025-07-23, 2026-03-18`, drop `reconcile.job.php` with `missing_days_only = true` & `dry_run = true` → verify all 5 are logged in `reconcile.log.php` in `< 1 s` with DB unchanged and `reconcile.job.php` renamed to `reconcile.done.php`.
   - Re-run with `dry_run = false` → verify all 5 are imported accurately into `_dag` and `_maand`.
3. **Full verify & partial/corrected CSV repair (`missing_days_only = false`):**
   - Delete afternoon rows of a historical day in `_dag` and alter its `_maand` value → drop `reconcile.job.php` with `missing_days_only = false`, `max_seconds_per_run = 2` → verify multi-chunk resume across consecutive calls via `reconcile.state.php`, accurate mismatch detection, and atomic day restoration.
4. **Data preservation tests:**
   - Remove 2011–2015 CSVs from a test folder while keeping 2011–2015 in DB → run full verify → confirm 2011–2015 DB rows are 100% untouched.
   - Place a 0-byte / corrupt CSV for an existing DB day → confirm existing DB rows are NOT deleted and `reconcile.log.php` records `SKIP (empty/invalid)`.
5. **UTC & DST boundary test:**
   - Run `replaceDayData()` with `importLocalDateAsUTC = true` on `Europe/Berlin` DST transition days → verify only the target local day's UTC span is replaced and adjacent days remain untouched.
6. **Multi-inverter & monthly-file test:**
   - Confirm `seehase-YYYYMM.csv` files are never matched as daily files.
   - Confirm `sunny_explorer_multi` reconciles all plants from the shared folder.
7. **Large initial import progress test (empty DB, 100+ files):**
   - Point a test DB (empty) at a plant folder with 200+ CSVs and a small chunk budget → verify the minimal auto-refreshing progress screen displays live progress (`processed / total`, `%`), completes across multiple chunks without hitting the old 365-day cap, removes `import.state.php`, and redirects to normal `index.php`.
8. **In-app Markdown doc viewer test (`docs.php` & `?` menu):**
   - Verify `"?"` menu includes the localized Documentation link pointing to `docs.php`.
   - Verify `ZonPHP/docs/reconcile.md` (and a second test `.md` file) appear automatically in the doc selector and render headings, code blocks, tables, lists, and links cleanly.
9. **Benchmark on full `SEEHASE/` dataset (~5,618 files):**
   - Measure wall-clock time for `missing_days_only = true` and `missing_days_only = false` (chunked and CLI).

### 9.2 Security & Crash-Recovery Verification Plan
1. **No external trigger surface:**
   - Confirm no HTTP parameter or endpoint can create or trigger `reconcile.job.php`, and that once `reconcile.job.php` completes and is renamed to `reconcile.done.php`, subsequent HTTP requests do not re-trigger reconciliation.
2. **Direct HTTP access protection (tested on `127.0.0.1` only):**
   - Confirm `GET /reconcile.job.php`, `GET /reconcile.done.php`, `GET /reconcile.log.php`, `GET /reconcile.state.php`, `GET /import.state.php`, `GET /reconcile.lock.php`, and `GET /cli/reconcile.php` all return `403 Forbidden` with an empty body.
   - Confirm `reconcile.log.php` contains no absolute server paths, DB credentials, or raw SQL errors.
3. **Fail-closed permission, concurrency & hard-timeout recovery tests:**
   - Make `reconcile.job.php` non-writable/non-renamable → verify reconcile aborts cleanly without looping.
   - Trigger two simultaneous requests while a chunk is active → verify the second request immediately displays live progress from `reconcile.state.php` without blocking or duplicating work.
   - Simulate `max_seconds_per_run = 300` hitting a hard timeout / `SIGKILL` mid-run → verify continuous ~3 s checkpointing persisted prior progress, the interrupted day transaction rolled back cleanly, both `flock()` and `GET_LOCK()` auto-released (no deadlock), and the next request automatically resumes from the checkpoint with guaranteed forward progress.
4. **Input, SQL, XSS & path hardening tests:**
   - Test malformed `reconcile.job.php` values (invalid dates, unknown plant names, SQL metacharacters, `max_seconds_per_run = 99999`, oversized >64 KB file, symlink) → verify strict rejection / clamping and zero SQL injection.
   - Test `docs.php?doc=../../parameters` and symlink traversal → verify strict allow-list + `realpath()` rejection.
   - Test Markdown XSS payloads (`<script>alert(1)</script>`, `[x](javascript:alert(1))`, `<img onerror=...>`) inside `inc/markdown.php` → verify all raw HTML is escaped and `javascript:`/`data:` links are blocked.
   - Verify all new DB queries use prepared statements (`mysqli_prepare` + `mysqli_stmt_bind_param`) and `php -l` passes on all PHP files.
