# Dashboard Cards & Custom Themes

ZonPHP lets you customize which cards appear on the home dashboard, their display order, the color theme, and the interface language.

---

## 1. Configuring Dashboard Cards (`cards`)

In `parameters.php`, set the `cards` option to a comma-separated list in the exact order you want cards displayed on `index.php`:

```ini
cards = day, month, year, allYears, cumulative, yearPerMonth, farm, images, top, plants
```

### Available Card Names

| Card Name | Type | Description |
| :--- | :--- | :--- |
| `day` | Chart | Today's power curve (kW / W) and cumulative daily yield (kWh), plus optional WeeWX temperature overlay. |
| `month` | Chart | Daily yields for the current month compared against expected daily average and reference line. |
| `year` | Chart | Monthly yields for the current year compared against `expectedYield`. |
| `allYears` | Chart | Total annual yield for every recorded year. |
| `cumulative` | Chart | Year-over-year cumulative yield curves overlaid on the same calendar year. |
| `yearPerMonth` | Chart | Side-by-side comparison of each month across all recorded years. |
| `top` | Chart | Ranking of the highest-yielding days. |
| `farm` | Info | Farm overview (name, website, location, installation start date, total kWp, active importer, and plant summary). |
| `plants` | Info | One card per configured plant displaying its `[PLANT]` `description`. |
| `images` | Media | Displays all image cards configured under `plantImages` (`[image1]`, `[image2]`, ...). |

Card names are case-insensitive. Omit any card you do not want on the home page.

### Responsive Card Sizing

Control how many columns appear on `index.php` and how large the dashboard charts render using three optional settings in `parameters.php`:

```ini
cardMinWidth = 500
cardHeight = 400
cardMaxColumns = 0
```

- `cardMinWidth` (`280`–`1200`, default `500`): Minimum width per card in pixels before the grid wraps to fewer columns. Mobile screens automatically render in a single full-width column.
- `cardHeight` (`240`–`800`, default `400`): Desktop chart card height in pixels.
- `cardMaxColumns` (`0`–`8`, default `0`): Caps the maximum column count on wide monitors (`0` = automatic).

---

## 2. Themes

### Built-in Themes

Set your default theme in `parameters.php` (`userTheme`, lowercase):

- `zonphp` (default)
- `blue`
- `fire`
- `darkgreyfire`
- `julia`

Visitors can also switch themes live from the palette icon in the top navigation bar.

### Creating a Custom Theme

1. Copy an existing `.theme` file inside `ZonPHP/themes/` (for example, `zonphp.theme` -> `mytheme.theme`).
2. Keep the filename **all lowercase** and ending in `.theme`.
3. Edit the `[info]` name and `[colors]` hex values inside your new file:
   - Page & menu colors: `color_background`, `color_background_body`, `color_menubackground`, `color_menufont`, `color_footerbackground`
   - Card header & buttons: `color_windowfont`, `color_windowcolor`, `color_button_background`, `color_button_text`
   - Chart & per-inverter bar gradients: `color_chartbackground`, `color_inverter0_chartbar_min`, `color_inverter0_chartbar_max`, etc.
4. Set `userTheme = mytheme` in `parameters.php` (ZonPHP automatically detects modified theme files and refreshes cached colors).

---

## 3. Languages

ZonPHP ships with four interface languages located in `ZonPHP/inc/language/`:

- `en` — English
- `de` — Deutsch
- `fr` — Français
- `nl` — Nederlands

Set `defaultLanguage` in `parameters.php`. Visitors can switch languages at any time via the flag menu in the top bar.

> [!TIP]
> If you add localized Markdown documentation under `ZonPHP/docs/<lang>/` (for example `ZonPHP/docs/de/reconcile.md`), the Documentation viewer automatically displays the matching language version when selected and falls back to `ZonPHP/docs/` otherwise.
