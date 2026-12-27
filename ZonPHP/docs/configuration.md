# Configuration Reference (`parameters.php`)

All core settings for ZonPHP live in `parameters.php` inside the `ZonPHP` directory. The file uses standard INI syntax with a `<?php` header on line 1 so web servers never expose its contents as plain text.

> [!TIP]
> If a file named `parameters_dev.php` exists next to `parameters.php`, ZonPHP automatically loads `parameters_dev.php` instead. This is handy for local testing without editing your production config.

---

## 1. General Settings

| Parameter | Default | Description |
| :--- | :--- | :--- |
| `name` | `ZonPHP Solar` | Farm / installation title shown in the top navigation bar and browser tab. |
| `plantNames` | `Plant1` | Comma-separated list of plant/inverter names (e.g., `SOLAR1` or `EAST, WEST`). Each name must have a matching `[NAME]` section below. Avoid spaces or special characters. |
| `defaultLanguage` | `en` | Default UI language: `en`, `de`, `fr`, or `nl`. Visitors can also switch language via the flag menu. |
| `timeZone` | `UTC` | PHP timezone ID (e.g., `Europe/Berlin`, `Europe/Amsterdam`, `UTC`). See [PHP Supported Timezones](https://www.php.net/manual/en/timezones.php). |
| `userTheme` | `zonphp` | Default theme matching a lowercase `.theme` file in `themes/` (`zonphp`, `blue`, `fire`, `darkgreyfire`, `julia`). |
| `website` | *(empty)* | Optional website URL shown on the Farm information card (display only). |
| `location` | *(empty)* | Optional location label shown on the Farm information card. |
| `importer` | `none` | Active data importer (filename in `importer/` without `.php`, case-sensitive). See [Importers & CSV Formats](importers.md). |
| `importLocalDateAsUTC` | `false` | Set `true` if your CSV files contain **local timestamps** and you want ZonPHP to convert them to **UTC** when storing in the database. |
| `importLookbackDays` | `14` | Number of past days checked automatically during normal import for late-arriving missing CSVs (`0` disables lookback). See [Late-Arriving CSVs & Reconcile Guide](reconcile.md). |
| `autoReload` | `300` | Browser auto-reload interval in seconds (`0` disables auto-reload). |
| `checkVersion` | `true` | Checks GitHub once per 24 h for a newer ZonPHP release. Set `false` if your web host blocks outbound `file_get_contents()`. |
| `googleTrackingId` | *(empty)* | Optional Google Analytics tracking ID; leave empty to disable. |
| `showDebugMenu` | `always` | Visibility of the `?` menu in the top bar: `always`, `onError`, or `never`. |
| `debugEnabled` | `false` | Enables detailed debug output, parameter inspection (with passwords masked), and DB checks on `validate.php`. |
| `plantImages` | *(empty)* | Comma-separated list of image section IDs (e.g., `image1, image2`) to display as cards when `images` is included in `cards`. |
| `overwrite_HTML_PATH` | *(auto)* | Optional override if ZonPHP cannot auto-detect your URL path (must include leading and trailing slashes, e.g., `"/zonphp/"`). |
| `cards` | *(all)* | Comma-separated ordered list of cards shown on `index.php`. See [Dashboard Cards & Custom Themes](themes-and-cards.md). |
| `cardMinWidth` | `500` | Minimum width (in px, range `280`–`1200`) of each dashboard card on `index.php` before wrapping to fewer columns. Larger values make charts wider and switch from e.g. 3 to 2 columns earlier. |
| `cardHeight` | `400` | Height (in px, range `240`–`800`) of dashboard chart cards on desktop screens (automatically capped at `320px` on small mobile viewports). |
| `cardMaxColumns` | `0` | Optional maximum number of dashboard columns on wide screens (`0` = automatic based on `cardMinWidth`, range `0`–`8`). |

---

## 2. Database Section (`[database]`)

```ini
[database]
host = localhost
username = zonphp_user
password = "your_password"
database = solar
tablePrefix = tgeg
UTC_is_used = false
```

| Parameter | Default | Description |
| :--- | :--- | :--- |
| `host` | *(required)* | MySQL / MariaDB host (e.g., `localhost` or `127.0.0.1`). |
| `username` | *(required)* | Database user. Use a dedicated user with permissions limited to the ZonPHP database rather than `root`. |
| `password` | *(required)* | Database password. Wrap in double quotes (`"..."`) if it contains special characters. |
| `database` | *(required)* | Database name. Tables (`<tablePrefix>_dag` and `<tablePrefix>_maand`) are created automatically on first start. |
| `tablePrefix` | `tgeg` | Prefix for ZonPHP tables. Change this only if you run multiple ZonPHP instances in one database. |
| `UTC_is_used` | `false` | Tells charts whether timestamps stored in the database are already in **UTC** (`true`) or in **local time** (`false`). |

### Understanding `importLocalDateAsUTC` vs. `UTC_is_used`

These two settings work together and should stay consistent with how your database was populated:

| Scenario | `importLocalDateAsUTC` | `UTC_is_used` |
| :--- | :--- | :--- |
| **Recommended for new installations:** CSVs have local time, DB stores UTC cleanly across DST changes | `true` | `true` |
| **Classic / legacy setup:** CSVs have local time, DB stores local time as-is | `false` | `false` |
| **Logger already writes UTC timestamps** in CSVs | `false` | `true` |

> [!WARNING]
> Do not flip `UTC_is_used` on an existing database without re-importing your data, or historical Day charts will appear shifted by 1–2 hours.

---

## 3. Plant Sections (`[<PLANT_NAME>]`)

Create one section for every name listed in `plantNames`:

```ini
[SOLAR1]
capacity = 5040
expectedYield = 180, 245, 460, 640, 645, 645, 675, 635, 510, 375, 215, 185
importPrefix = solar1
# importDateFormat = "d/m/Y H:i"
description = "Panels: 5040 Wp<br>Inverter: SMA SB 5000TL-20"
```

| Parameter | Default | Description |
| :--- | :--- | :--- |
| `capacity` | `1` | Peak power of this plant in **Wp** (Watt-peak). Used for specific yield (`kWh/kWp`) calculations across charts. |
| `expectedYield` | `170,200,...,170` | Exactly **12** integer values in **kWh** (January through December). You can estimate yours with [EU PVGIS](https://re.jrc.ec.europa.eu/pvg_tools/en/). |
| `importPrefix` | *(empty)* | Filename prefix for this plant's CSV files **without** the trailing `-` separator (e.g., `solar1` for `solar1-20250421.csv`). |
| `importDateFormat` | *(auto from CSV)* | Optional PHP `DateTime` format override (e.g., `"d.m.Y H:i:s"` or `"d/m/Y H:i"`). When set, it always overrides the date format header inside Sunny Explorer / SBFspot CSVs. |
| `description` | *(empty)* | Free-text description shown on the Plant card (supports `<br>` for line breaks). |

---

## 4. Image Cards (`[<imageID>]`)

For every entry listed in `plantImages`, add a matching section:

```ini
[image1]
title = Inverter
description = "Inverter + Powermeter"
uri = image1.jpg
link =
newtab = false
scale = ratio
```

- `uri`: Either a filename inside `ZonPHP/images/` (e.g., `image1.jpg`) or a full `https://...` image URL.
- `link`: Optional URL opened when clicking the image (if empty, clicking opens a full-size modal preview).
- `newtab`: Set `true` to open `link` in a new browser tab.
- `scale`: Optional image scaling mode (default `ratio` if omitted):
  - `ratio` (or `true`): Scales the image up or down to fit the card while preserving its aspect ratio.
  - `full` (or `cover`): Fills the entire card area while preserving aspect ratio (crops overflow).
  - `stretch`: Stretches the image to fill the exact card width and height.
  - `none` (or `false`): Keeps the image's original size without upscaling (still constrained to fit inside the card).

---

## 5. Legal Pages (`[legal]`)

ZonPHP includes multi-language **Impressum / Legal Notice** and **Privacy Policy / Datenschutz** pages (`legal.php?type=impressum` and `legal.php?type=privacy`) linked from the footer on every page.

```ini
[legal]
showImpressum = true
showPrivacy = true
name = ""
street = ""
city = ""
country = ""
email = ""
phone = ""
```

- `showImpressum` / `showPrivacy`: Set to `false` to hide the footer link and disable the page.
- `name`, `street`, `city`, `country`, `email`, `phone`: Optional operator/contact fields substituted into the templates. Empty fields and empty sections are cleanly omitted.
- **Upgrade-safe overrides:** Default templates live in `ZonPHP/legal/` (`impressum_<lang>.md`, `privacy_<lang>.md` for `de`, `en`, `fr`, `nl`). To customize without losing changes on upgrade, create `ZonPHP/legal/impressum_<lang>.custom.md` (or `impressum.custom.md`) and `ZonPHP/legal/privacy_<lang>.custom.md` (or `privacy.custom.md`).

---

## 6. Related Documentation

- [Importers & CSV Formats](importers.md)
- [Late-Arriving CSVs & Reconcile Guide](reconcile.md)
- [Dashboard Cards & Custom Themes](themes-and-cards.md)
- [WeeWX Temperature Integration](weewx.md)
- [Validation & Troubleshooting](troubleshooting.md)
