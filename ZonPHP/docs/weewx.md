# WeeWX Temperature Integration (`weewx.ini.php`)

If you run a personal weather station with [WeeWX](https://weewx.com/) writing to a MySQL/MariaDB database, ZonPHP can display outdoor temperature directly inside the **Day** chart alongside your solar power curve.

---

## 1. Enabling WeeWX

Edit `ZonPHP/weewx.ini.php` and uncomment the `[weewx]` section (remove the `/*` comment marker above `[weewx]`):

```php
<?php
[weewx]
enabled = true

host = localhost
username = weewx_readonly
password = "your_password"
database = weewx

tableName = archive
tempColumn = outTemp
timestampColumn = dateTime
tempInFahrenheit = true
```

---

## 2. Configuration Options

| Parameter | Default | Description |
| :--- | :--- | :--- |
| `enabled` | `false` | Set `true` to enable reading outdoor temperature from the WeeWX database. |
| `host` | *(required)* | MySQL/MariaDB host serving the WeeWX database. |
| `username` | *(required)* | Database user (only `SELECT` permission on the archive table is needed). |
| `password` | *(required)* | Database password (wrap in double quotes if it contains special characters). |
| `database` | *(required)* | WeeWX database name (commonly `weewx`). |
| `tableName` | `archive` | WeeWX archive table name. |
| `tempColumn` | `outTemp` | Column containing outdoor temperature values. |
| `timestampColumn` | `dateTime` | Column containing Unix epoch timestamps. |
| `tempInFahrenheit` | `true` | Set `true` if WeeWX stores temperatures in Fahrenheit (`US` unit system, WeeWX default) so ZonPHP converts to °C; set `false` if your WeeWX database already stores Celsius (`METRIC` / `METRICWX`). |

---

## 3. Verifying the Connection

1. Open `?` -> **Validate parameters** (`validate.php`) and check for any WeeWX warnings or errors.
2. If the WeeWX database is unreachable or `tableName` is missing, ZonPHP automatically disables WeeWX for the current session and continues rendering solar charts normally.
3. Open the **Day** chart: its title switches to **Solar & Temperature** and a secondary temperature axis (`°C`) appears.
