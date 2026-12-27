# AI Assistant & Pair Programming Instructions: ZonPHP

This document provides architectural context, coding rules, and development guidelines for the **ZonPHP** solar
monitoring web application.

---

## 1. Project Overview & Architecture

**ZonPHP** is a self-hosted PHP 8 web application for logging, visualizing, and reconciling photovoltaic (solar) yield
data from inverters (Sunny Explorer / SBFspot, Sunny WebBox, SolarLog, Hyperion, etc.).

### Technology Stack

* **Backend**: PHP 8+ with `mysqli` (prepared statements) and MySQL / MariaDB (`<tablePrefix>_dag` and
  `<tablePrefix>_maand` tables).
* **Charts & Frontend**: Chart.js 4.4 (+ crosshair, zoom, date-fns adapter, Hammer.js), Bootstrap 5, jQuery / jQuery
  UI, Bootstrap Datepicker, Moment.js, and Font Awesome 5 loaded via public CDNs.
* **Documentation & Legal Pages**: Zero-dependency, XSS-safe Markdown renderer (`ZonPHP/inc/markdown.php`) powering
  `ZonPHP/docs.php` and `ZonPHP/legal.php`.
* **Optional Integrations**: WeeWX weather station temperature overlay (`ZonPHP/weewx.ini.php`), file-triggered or CLI
  data reconciliation (`ZonPHP/inc/reconcile.php`, `ZonPHP/cli/reconcile.php`), and optional Google Analytics.

### Directory Structure

```text
ZonPHP/
├── AGENTS.md                          # AI context & contributor guidelines (this file)
├── GEMINI.md -> AGENTS.md             # Symlink for Gemini-based tools
├── LICENSE                            # GNU GPL v3.0
├── THIRD_PARTY_LICENSES.md            # Vendored & CDN third-party license notices
├── README.md                          # Project overview and quickstart
├── .github/
│   ├── pull_request_template.md       # PR description template
│   ├── skills/                        # Repository-local AI agent skills (SKILL.md)
│   └── workflows/                     # CI workflows (pr-version-check.yml, merge-label.yml)
├── docs/plans/                        # Design & implementation plans (created before coding)
├── EMU/                               # Legacy external exporter / live importer scripts
└── ZonPHP/                            # Web application root
    ├── index.php                      # Main responsive dashboard
    ├── docs.php                       # In-app Markdown documentation viewer
    ├── legal.php                      # Multi-language Impressum & Privacy Policy viewer
    ├── validate.php                   # Configuration & database validation page
    ├── parameters.php                 # Default INI configuration (with <?php header)
    ├── parameters_dev.php             # Local override (gitignored, loaded automatically if present)
    ├── reconcile.job.php.example      # Example on-demand reconcile job file
    ├── charts/                        # Chart data & Chart.js configuration scripts
    ├── cli/                           # CLI tools (reconcile.php)
    ├── docs/                          # In-app Markdown guides
    ├── images/                        # User card images
    ├── importer/                      # CSV/JSON inverter data importers & HTTP trigger
    ├── inc/                           # Core PHP includes, styles, JS, images, and translations
    │   ├── init.php                   # Session bootstrap, constants, security headers
    │   ├── common.php                 # Shared helpers (h(), getTxt(), DB helpers)
    │   ├── connect.php                # DB connection, caching, GitHub version check
    │   ├── load_parameters.php        # INI parsing and validation
    │   ├── load_language.php          # Language loader (de, en, fr, nl)
    │   ├── load_themes.php            # Theme loader
    │   ├── markdown.php               # XSS-safe Markdown-to-HTML renderer
    │   ├── legal.php                  # Legal template resolution & placeholder substitution
    │   ├── reconcile.php              # Chunked backfill/reconcile engine
    │   ├── version_info.php           # $version and $zonPHPSessionID
    │   ├── header.php / topmenu.php / footer.php
    │   ├── language/                  # Translation dictionaries (de.ini, en.ini, fr.ini, nl.ini)
    │   ├── styles/                    # CSS stylesheets (style.css, docs.css, jqx.zonphp.css, ...)
    │   ├── js/                        # Client-side scripts (menu.js, chart_support.js, index_charts.js)
    │   └── images/                    # UI icons, flags, and theme title-bar backgrounds
    ├── legal/                         # Multi-language Impressum & Privacy Markdown templates
    ├── pages/                         # Detail chart pages (day, month, year, years, months, ranking, ...)
    └── themes/                        # Color theme definitions (*.theme)
```

---

## 2. Development Guidelines & Constraints

### Configuration & Local Overrides

* All core settings live in `ZonPHP/parameters.php` (INI syntax prefixed with `<?php` so web servers never serve raw
  contents).
* When `ZonPHP/parameters_dev.php` exists, ZonPHP loads it automatically instead of `parameters.php`. It is gitignored
  and must never contain committed secrets.
* Any new configuration parameter must be validated with safe defaults in `ZonPHP/inc/load_parameters.php` and
  documented in `ZonPHP/docs/configuration.md`.

### Security & Safe Rendering

* Always escape dynamic HTML output with `h()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`).
* Always use parameterized queries (`mysqli_prepare` + `mysqli_stmt_bind_param`) for SQL queries.
* Any file resolution from user input must use a strict allow-list, reject symlinks (`!is_link()`), enforce a
  `realpath()` directory boundary check with trailing `DIRECTORY_SEPARATOR`, and enforce size limits (see
  `ZonPHP/inc/markdown.php` and `ZonPHP/inc/legal.php`).
* Never hardcode personal data, passwords, or API keys in tracked files or templates.

### Multi-Language Support

* ZonPHP supports four languages: `de`, `en`, `fr`, and `nl` (with `en` as fallback).
* Keep translation keys synchronized across all four files in `ZonPHP/inc/language/{de,en,fr,nl}.ini` and legal
  templates in `ZonPHP/legal/{impressum,privacy}_{de,en,fr,nl}.md`.

### Version Management

* `.github/workflows/pr-version-check.yml` enforces that pull requests targeting `master` increment `$version` in
  `ZonPHP/inc/version_info.php`.
* Note that `$zonPHPSessionID` is derived from `$version` (`SOLAR_<version>`), so bumping `$version` naturally rotates
  the session namespace.

### Git Policy

* Do **not** commit or push changes to git unless explicitly requested. The maintainer reviews and commits manually.

### Create Plan First

* Before implementing any changes, create a plan Markdown file in `docs/plans/` describing what you are going to do, and
  wait for explicit user approval before modifying code.

### Repository Skills (`.github/skills/`)

* Always check `.github/skills/*/SKILL.md` for repository-specific skills and follow their instructions whenever a
  skill's description or trigger matches the user's request.
* Before executing a matching task (for example, creating a PR description with
  `.github/skills/create-pr-description/SKILL.md` or editing Markdown files with
  `.github/skills/markdown-linting/SKILL.md`), read the corresponding `SKILL.md` and strictly adhere to its workflow,
  rules, and output format.
