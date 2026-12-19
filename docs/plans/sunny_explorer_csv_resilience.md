# Resilient CSV Parsing Plan for `sunny_explorer_*.php` Importers

## Goal

Make `importer/sunny_explorer.php`, `importer/sunny_explorer_multi.php`, and `importer/sunny_explorer_multi_cumulated.php` resilient when reading Sunny Explorer / SBFspot CSV files by:

1. Parsing file-level directives (`sep=`) and metadata headers (`Version ...|Linebreaks ...|Delimiter ...|Decimalpoint ...|Precision ...`).
2. Removing the hardcoded 8-line skip (`$lineCounter <= 8` / `$lineCounter == 8`) in favor of dynamic header/comment/column-definition detection.
3. Enforcing a clear, deterministic date-format priority with **no ambiguous date-format autodetection**:
   - **Priority 1:** If `importDateFormat` is explicitly specified in `parameters.php`, it always wins.
   - **Priority 2:** Otherwise, parse the date-time format from the CSV's format/unit header row (e.g. `dd.MM.yyyy HH:mm;kWh;kW`).
4. Centralizing the shared CSV parsing logic in `inc/sunny_explorer_parser.php` so all three importers stay consistent and maintainable.

---

## Current Limitations in the Codebase

- **Hardcoded line skip (`$lineCounter == 8` / `> 8`)**: Breaks whenever a file omits `sep=`, omits the blank line, has extra/fewer metadata rows, or includes comment lines.
- **Hardcoded delimiter & decimal point**: `explode(";", $line)` and `str_replace(',', '.', ...)` ignore `sep=` and `Delimiter` / `Decimalpoint` / `Precision` headers, and fail on comma-delimited, dot-decimal, or quoted CSV fields.
- **Fragile file reading in `inc/common.php` (`readImportFile`)**:
  - `fgets($file, 1024)` truncates wide multi-inverter lines.
  - `trim()` strips leading tab delimiters; UTF-8 BOM (`\xEF\xBB\xBF`) is not stripped; CR-only line endings are not normalized; `fopen(...) or die(...)` aborts the entire request instead of skipping gracefully.
- **Date-time parsing issues**:
  - `load_parameters.php` always sets `$plant['importDateFormat'] = "d-m-Y H:i:s"` when omitted, making it impossible to distinguish a user override from the default.
  - `parseImportDateTimeFormat()` hardcodes `;`, only replaces a small fixed set of tokens, and blindly returns garbage if called on a non-format line.
  - When `importLocalDateAsUTC = false`, `$importDateFormat` is ignored and `strtotime(str_replace('/', '-', ...))` is used, which fails or swaps day/month on `MM/dd/yyyy` dates.
  - `DateTime::createFromFormat()` without the `!` prefix fills missing seconds (e.g. `dd.MM.yyyy HH:mm` in 2011–2017 exports) with the current system clock's seconds.
  - `convertToUnixTimestamp()` returns `"0"` on failure, which passes `!== false && !== null` and silently produces `1970-01-01 00:00:00`.
- **Inconsistent validation across the 3 importers**: `sunny_explorer_multi.php` and `sunny_explorer_multi_cumulated.php` lack numeric validation on kWh values, duplicate parsing logic, and fail on empty/corrupt files or trailing delimiters.

---

## Design Decisions & Rationale

### 1. Shared Parser Location (`inc/sunny_explorer_parser.php`)
- Placed in `inc/` rather than `importer/` so `inc/load_parameters.php` does not treat it as a selectable importer.
- Existing helper signatures in `inc/common.php` (`readImportFile`, `parseImportDateTimeFormat`, `hasValidValues`, `hasAllValidValues`, `convertToUnixTimestamp`) remain backwards-compatible so unrelated importers (`sunny_webbox_csv.php`, `sunny_webbox_csv_ta.php`, `import_json.php`) are unaffected.

### 2. Units: Can Units Differ from `kWh` / `kW`?
- **Standard SMA Sunny Explorer (`Tool SE`) and SBFspot daily 5-minute exports** consistently use `kWh` (total energy counter) and `kW` (instantaneous power).
- **Cases where units can differ in practice:**
  1. **Custom / third-party or SMA Modbus / Spot-Data exporters** generating Sunny Explorer–style CSVs sometimes output `Wh` instead of `kWh` or `W` / `Watt` instead of `kW` (SMA's native register units for `Metering.TotWhOut` and `GridMs.TotW` are `Wh` and `W`).
  2. **Large commercial systems** may export `MWh` / `MW`.
  3. **Monthly summary files** (e.g. `prefix-YYYYMM.csv`, present in `SEEHASE/` as `dd.MM.yyyy;kWh;kWh`) have `kWh` in column 2 instead of `kW`.
- **Plan:** Read column units from the format/unit header row using a tiny lookup table (`Wh` -> `0.001`, `kWh` -> `1.0`, `MWh` -> `1000.0`; `W`/`Watt` -> `1.0`, `kW` -> `1000.0`, `MW` -> `1000000.0`). If units are absent or unrecognized, fall back to the current default (`kWh` -> `* 1.0`, `kW` -> `* 1000.0`). This adds minimal code, preserves 100% backwards compatibility on `kWh;kW` files, and prevents silent 1000x scaling errors if a `W` or `Wh` file is ever imported.

### 3. Date-Time Format Priority & Why Autodetection Is Skipped
- **Priority rule:**
  1. **Explicit `importDateFormat` in `parameters.php` wins:** If the user configured `importDateFormat` under `[PLANT]`, that exact format is used unconditionally. The CSV header date pattern is ignored and no autodetection runs.
  2. **CSV header definition row:** If `importDateFormat` was not explicitly configured, parse the date-time pattern from the CSV's format/unit header row (e.g. `dd.MM.yyyy HH:mm;kWh;kW` -> `d.m.Y H:i`).
  3. **Fallback (no header row & no explicit config):** Log a clear debug warning telling the user that no date format was configured or found in the CSV header (and skip rows safely rather than guessing).
- **Why we skip data-row autodetection:**
  - Guessing a date format by testing candidate patterns against data values is **silently ambiguous** for slash/hyphen dates (e.g. `04/05/2024 12:00` is valid as both `d/m/Y H:i` and `m/d/Y H:i`, silently swapping day and month depending on candidate order).
  - Standard Sunny Explorer and SBFspot CSVs always include the format header row, and non-standard/headerless CSVs can set `importDateFormat` explicitly in `parameters.php` without ambiguity.

### 4. Security Considerations
- **File reading bounds:** Verify `is_file()` and `is_readable()`, enforce a generous max file size limit (10 MB) to prevent memory exhaustion, and fail closed (return `[]` + debug log) instead of calling `die()` with raw paths.
- **Strict untrusted CSV validation:** All parsed outputs entering DB insert arrays are strictly typed/validated: `timestamp` is formatted canonically via `DateTime::format('Y-m-d H:i:s')`, and `watt` / `cummulatedkWh` are validated finite PHP `float`s (`is_numeric()` + `is_finite()`).

---

## Processing Flow

```mermaid
flowchart TD
    A["Read raw CSV file (strip UTF-8 BOM, normalize CRLF/CR/LF)"] --> B["Parse preamble lines"]
    B --> B1["sep=<char> -> delimiter"]
    B --> B2["Version ...|Linebreaks|Delimiter|Decimalpoint|Precision -> metadata"]
    B --> B3["Skip blank lines, # or // comments, and empty-col-0 metadata rows (;SN:..., ;;)"]
    B3 --> C{"Format / unit definition row?"}
    C -- "Matches date tokens &/or units (kWh, kW, Wh, W)" --> D["Read units & converter count; use header date format ONLY if importDateFormat was not explicitly set"]
    C -- "Other non-data header text" --> E["Skip row with debug log"]
    D --> F["Parse data rows with str_getcsv + strict DateTime::createFromFormat('!' . $fmt) + decimal normalization"]
    E --> F
    F --> G["Return normalized rows (timestamp, scaled inverter pairs) to sunny_explorer_*.php"]
```

---

## Detailed Implementation Steps

### 1. Track Explicit `importDateFormat` — `[MODIFY] inc/load_parameters.php`

In `vadidatePlant($name, &$plant)`:
```php
if (!isset($plant['importDateFormat']) || trim((string) $plant['importDateFormat']) === "") {
    // optional: format is parsed from input file, but can be overwritten
    $plant['importDateFormat'] = "d-m-Y H:i:s";
    $plant['importDateFormatExplicit'] = false;
} else {
    $plant['importDateFormat'] = trim((string) $plant['importDateFormat']);
    $plant['importDateFormatExplicit'] = true;
}
```
- Keeps `$plant['importDateFormat']` populated with `"d-m-Y H:i:s"` for backwards compatibility with `import_json.php` and `sunny_webbox_csv*.php`.
- Allows `sunny_explorer_*.php` to know definitively whether the user explicitly specified `importDateFormat`.

### 2. Shared Resilient CSV Parser — `[NEW] inc/sunny_explorer_parser.php`

Implement stateless helper functions (PHP 7.4 – 8.5 compatible):

1. **Resilient File Reading (`readSunnyExplorerLines(string $filename): array`)**
   - Validate readability (`is_readable()`); on failure log via `addDebugInfo()` and return `[]` instead of calling `die()`.
   - Read full file contents without the 1024-byte `fgets` truncation limit.
   - Strip leading UTF-8 BOM (`\xEF\xBB\xBF`) if present.
   - Normalize line endings (`\r\n`, `\r`, `\n`) via `preg_split('/\r\n|\n|\r/', $content)`.
   - Skip empty/whitespace-only lines while preserving leading tabs (needed if `Delimiter tab` is used on metadata rows like `\tSN: ...`).

2. **Header & Metadata Parsing**
   - **`sep=` directive**: Match `/^sep=(.+)$/i` on early non-empty lines; extract delimiter character (supporting `\t` escape as well as single literal chars like `;`, `,`, `\t`, `|`).
   - **Pipe-delimited metadata line**: Match lines containing `|` and known keys (`Version`, `Tool`, `Linebreaks`, `Delimiter`, `Decimalpoint`, `Precision`) case-insensitively:
     - `Delimiter`: `semicolon` -> `;`, `comma` -> `,`, `tab` -> `\t`, `pipe` -> `|`, `space` -> ` `, or single literal char.
     - `Decimalpoint`: `comma` -> `,`, `dot` / `point` / `period` -> `.`, or literal `,` / `.`.
     - `Precision`: non-negative integer (default `3`).
     - `Linebreaks`: recorded for debug logging (`CR/LF`, `LF`, `CR`).
   - **Precedence & Fallback for Delimiter / Decimalpoint**:
     - Delimiter: `sep=` takes priority (log debug warning if `Delimiter` disagrees); else `Delimiter` from metadata; else infer from the format/first data row (`;`, `,`, `\t`), defaulting to `;`.
     - Decimal point: `Decimalpoint` from metadata; else `.` when delimiter is `,`, otherwise default `,`.

3. **Dynamic Header / Comment Skipping & Format/Unit Row Detection**
   - Skip explicit comment lines starting with `#` or `//`.
   - Split columns with `str_getcsv($line, $delimiter, '"', '')` (explicit `$escape = ''` prevents PHP 8.4+ deprecation warnings and handles quoted fields).
   - Trim trailing empty columns produced by trailing delimiters (e.g. `19.07.2014 00:00;15095,915;0,000;`).
   - **Empty first-column rows** (e.g. `;SN: 2100494125;...`, `;Metering.TotWhOut;GridMs.TotW`, `;Counter;Analog`, `;;`): skip as metadata rows regardless of line count.
   - **Format & Unit Definition Row** (e.g. `dd.MM.yyyy HH:mm;kWh;kW` or `dd.MM.yyyy HH:mm:ss;kWh;kW;kWh;kW`):
     - Detected when column 0 matches a date-time format token specification (`yyyy`/`YYYY`/`yy`, `MM`/`M`, `dd`/`DD`/`d`, optional `HH`/`H`/`hh`, `mm`, `ss`) **and/or** columns `1..N` contain known units (`kWh`, `Wh`, `MWh`, `kW`, `W`, `Watt`, `MW`).
     - Convert column 0 to a PHP `DateTime` format via single-pass `strtr()` token replacement:
       `yyyy`->`Y`, `YYYY`->`Y`, `yy`->`y`, `dd`->`d`, `DD`->`d`, `d`->`j`, `MM`->`m`, `M`->`n`, `HH`->`H`, `H`->`G`, `hh`->`h`, `mm`->`i`, `ss`->`s`.
     - Apply this header-derived format **only when `$isExplicitDateFormat === false`**.
     - Extract per-column unit multipliers and `converterCount = intdiv(count($cols) - 1, 2)`.
   - **Other non-date text header rows** (e.g. `Gesamtertrag;Leistung` or `Counter;Analog` without leading `;`): fail strict date parsing and are skipped gracefully with a debug log.

4. **Strict Date-Time Parsing**
   - Parse column 0 strictly with `DateTime::createFromFormat('!' . $activeDateFormat, $rawDate, $tz)` (`!` zeros omitted seconds so `HH:mm` deterministically produces `:00`).
   - Verify `DateTime::getLastErrors()` reports zero errors and zero warnings (compatible with PHP 8.2+ returning `false` on clean parse).
   - Timezone handling:
     - When `importLocalDateAsUTC = true`: parse in `$params['timeZone']`, convert to `UTC`, format as `Y-m-d H:i:s`.
     - When `importLocalDateAsUTC = false`: format directly as `Y-m-d H:i:s` (no locale-ambiguous `strtotime()`, eliminating the `"1970-01-01"` failure bug and `MM/dd/yyyy` mis-parsing).

5. **Resilient Number Normalization (`parseSunnyExplorerNumber`)**
   - Trim whitespace and quotes.
   - Normalize according to `$decimalPoint`:
     - `,`: strip `.` thousands separators if `,` is present, then replace `,` with `.`.
     - `.`: strip `,` thousands separators if `.` is present.
   - Validate with `is_numeric()` and return `?float`.

6. **Structured Parse Output (`parseSunnyExplorerCsv`)**
   - Signature:
     `parseSunnyExplorerCsv(array $lines, string $configuredDateFormat, bool $isExplicitDateFormat, bool $convertToUtc, string $timeZone): array`
   - Returns:
     - `meta`: `delimiter`, `decimalPoint`, `precision`, `dateFormat`, `dateFormatSource` (`explicit` | `header` | `default`), `converterCount`, `units`, `skippedLines`.
     - `rows`: validated data rows (`timestamp`, `unixTimestamp`, `inverters` array of `['kwh' => ?float, 'watt' => ?float]` scaled by unit multipliers).

### 3. Refactor the Three Importers

1. **`[MODIFY] importer/sunny_explorer.php`**
   - Require `ROOT_DIR . '/inc/sunny_explorer_parser.php'`.
   - Read file via `readSunnyExplorerLines($import_filename)`.
   - Pass `$plant['importDateFormat']` and `$plant['importDateFormatExplicit']` into `mapLinesToDBValues(...)` (with default `$isExplicitDateFormat = false` to preserve backwards-compatible signature).
   - Extract inverter `0`, initialize `$minkWhCounter` on the first valid row (even when `watt == 0`), round cumulated kWh using `$precision`, filter `$currentWatt > 0` and `$unixTimestamp > $lastImportTs`.

2. **`[MODIFY] importer/sunny_explorer_multi.php`**
   - Read and parse each CSV **once per file** (instead of re-parsing per plant) when all plants share the same explicit/header format, or pass each plant's own `$plant['importDateFormat']` and `$plant['importDateFormatExplicit']` (fixing the bug where the outer plant's format was reused for inner plants).
   - Extract inverter `$index` with the same strict numeric & timestamp validation as `sunny_explorer.php`.

3. **`[MODIFY] importer/sunny_explorer_multi_cumulated.php`**
   - Use `readSunnyExplorerLines()` and `parseSunnyExplorerCsv()`.
   - Determine `$converterCounter` dynamically from `$parsed['meta']['converterCount']` (derived from the format/unit row or first valid data row) instead of line 8.
   - Preserve all-inverters-valid semantics per row, initialize `$sumMinkWhCounter` on the first valid row, sum `kwh` and `watt` across all converters, and filter `$sumCurrentWatt > 0` and `$unixTimestamp > $lastImportTs`.

4. **`[OPTIONAL] inc/common.php`**
   - Add an optional `$delimiter = ';'` parameter to `parseImportDateTimeFormat(string $line, string $default, string $delimiter = ';')` and upgrade its token replacement to `strtr()` while preserving full backwards compatibility for `sunny_webbox_csv*.php`.

---

## Verification Plan

Run automated CLI checks using MAMP PHP (`/Applications/MAMP/bin/php/php8.3.30/bin/php` and `php8.4.17/bin/php`) without modifying the database:

1. **Real-world regression test against `SEEHASE/*.csv`:**
   - Test all 11 header variants in `SEEHASE/` (2011 `Tool SE` `dd.MM.yyyy HH:mm`, 2017–2025 `SBFspot` `dd.MM.yyyy HH:mm:ss` with `CR/LF` and `LF`, missing serial rows `;;` in `seehase-20200122.csv`, 0-byte `seehase-20201017.csv`).
   - Verify parsed `timestamp`, `watt`, and `cummulatedkWh` match current `sunny_explorer.php` output on standard files.
2. **Synthetic edge-case suite across all three importers:**
   - Explicit `importDateFormat` override winning over a conflicting CSV header format row.
   - Header format row used when `importDateFormat` is omitted (`importDateFormatExplicit = false`).
   - `sep=,` + `Delimiter comma|Decimalpoint dot|Precision 3` + quoted fields.
   - `sep=\t` (tab-delimited) with leading-tab metadata rows.
   - Missing `sep=` (delimiter from `Version ...|Delimiter ...` header).
   - Missing blank line, extra/fewer metadata rows, `#` comments, German unprefixed text header rows (`Gesamtertrag;Leistung`).
   - Unit scaling (`kWh`/`kW` vs `Wh`/`W` vs missing units).
   - UTF-8 BOM, `CR/LF`, `LF`, and `CR`-only line endings.
   - Both `importLocalDateAsUTC = false` and `true` (including `dd.MM.yyyy HH:mm` producing deterministic `:00` seconds).
   - Multi-inverter CSVs (2 and 3 inverters) with trailing delimiters and malformed/empty rows.
   - `php -l` syntax checks on all modified/created files.
3. **Security Verification:**
   - Verify non-existent/unreadable paths and oversized files fail safely with `[]` (no `die()`, no raw errors exposed).
   - Verify malformed/injected strings in CSV date or numeric cells (e.g. SQL/HTML payloads) are strictly rejected by `DateTime::createFromFormat` and `is_numeric`/`is_finite` validation.
