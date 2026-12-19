# Importers & CSV Formats

ZonPHP imports solar yield data from daily files placed in each plant's folder under the `ZonPHP` root directory (for example, `ZonPHP/SOLAR1/`).

Select your importer in `parameters.php`:

```ini
importer = sunny_explorer
```

---

## 1. Supported Importers

### Modern Importers (Full Lookback & Reconcile Support)

All six modern importers support automatic late-file lookback (`importLookbackDays`), chunked large initial imports with live progress, and on-demand `reconcile.job.php`:

| Importer | Folder / File Pattern | Typical Source | Notes |
| :--- | :--- | :--- | :--- |
| `sunny_explorer` | `<PLANT>/<importPrefix>-YYYYMMDD.csv` | SMA Sunny Explorer, SBFspot | One CSV folder per plant (inverter column 0). |
| `sunny_explorer_multi` | `<PLANT>/<importPrefix>-YYYYMMDD.csv` | SMA Sunny Explorer / SBFspot (multi-inverter CSV) | One folder holds CSVs with columns for all plants listed in `plantNames` (in order). |
| `sunny_explorer_multi_cumulated` | `<PLANT>/<importPrefix>-YYYYMMDD.csv` | SMA Sunny Explorer / SBFspot (multi-inverter summed) | Sums all inverter columns from the CSV into one combined plant. |
| `sunny_webbox_csv` | `<PLANT>/YYYY-MM-DD.csv` | SMA Sunny WebBox CSV | Semicolon-delimited daily CSVs. |
| `sunny_webbox_csv_ta` | `<PLANT>/YYYY-MM-DD.csv` | SMA Sunny WebBox (legacy pre-2013-12-09 layout change) | Automatically switches column indices before `2013-12-09`. |
| `import_json` | `<PLANT>/<importPrefix>YYMMDD.js` | SolarLog / JS daily exports | Daily `.js` files with `d.m.y H:i:s` rows. |

### Legacy Importers

The following older importers are still included for backwards compatibility (`solarlog`, `hyperion`, `suo`, `sunnybeam_bt`), but do **not** use the modern daily-file pipeline or `reconcile.job.php`.

---

## 2. Resilient Sunny Explorer / SBFspot CSV Parsing

The three `sunny_explorer*` importers use a shared, resilient CSV parser (`inc/sunny_explorer_parser.php`) that handles historical Sunny Explorer and modern SBFspot exports automatically:

- **Dynamic header detection:** No fixed line-count skips — handles missing `sep=`, missing blank lines, extra/fewer metadata rows, UTF-8 BOM, `#` comments, and `CRLF` / `LF` / `CR` line endings.
- **Delimiter & decimal detection:** Reads `sep=<char>` and `Version ...|Delimiter ...|Decimalpoint ...|Precision ...` metadata headers (supports `;`, `,`, tab, and quoted fields).
- **Automatic unit scaling:** Reads column units from the format/unit header row (`Wh`, `kWh`, `MWh` and `W`, `Watt`, `kW`, `MW`) and scales values accurately.
- **Monthly files ignored safely:** Monthly summary files (e.g., `solar1-202402.csv`) in the same folder are automatically skipped and never misread as daily files.

### Date-Format Priority (No Ambiguous Guessing)

1. **Explicit `importDateFormat` in `parameters.php` wins:** If you set `importDateFormat` under `[PLANT]`, that exact PHP `DateTime` format is always used.
2. **CSV header format row:** Otherwise, ZonPHP parses the format row inside the CSV (e.g., `dd.MM.yyyy HH:mm;kWh;kW` -> `d.m.Y H:i` or `dd.MM.yyyy HH:mm:ss;kWh;kW` -> `d.m.Y H:i:s`).

> [!NOTE]
> If your logger produces headerless CSVs or a non-standard date format, set `importDateFormat` explicitly in your plant section in `parameters.php`.

---

## 3. How Imports Are Triggered

- **Automatic on page load:** Opening `index.php` or any chart page automatically imports new data (throttled to once every 5 seconds per browser session).
- **Automated HTTP trigger (`importer/trigger_import.php`):** If your logger uploads CSVs via FTP/SFTP (e.g., from a Raspberry Pi running SBFspot), you can call `https://your-site/importer/trigger_import.php` right after upload to ingest new files without opening a browser.
- **Late-arriving or corrected historical files:** See [Late-Arriving CSVs & Reconcile Guide](reconcile.md).
