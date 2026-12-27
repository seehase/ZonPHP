# Plan: Multi-Language Legal Pages, License Compliance & Legacy Asset Cleanup

## 1. Goals

1. **Multi-Language Legal Pages (Impressum & Privacy / Datenschutz):** Add upgrade-safe, XSS-safe, multi-language
   (`de`, `en`, `fr`, `nl`) Impressum and Privacy Policy pages adapted accurately to ZonPHP's actual cookies, session
   handling, and CDN usage, with optional operator/contact substitution in `ZonPHP/parameters.php`.
2. **License & Third-Party Compliance Audit:** Verify GPL-3.0 compatibility across all vendored and CDN-loaded assets,
   document attributions in `THIRD_PARTY_LICENSES.md`, update `README.md`, and remove unused legacy image assets.

---

## 2. Audit Findings

### 2.1 Privacy & Storage Audit (ZonPHP Runtime Behavior)

* **No accounts or Web Storage:** ZonPHP has no user accounts, no login, no personal data forms, no `localStorage`, no
  `sessionStorage`, and no custom cookies.
* **Single strictly necessary PHP session cookie:** `SOLAR_<version>` (`$zonPHPSessionID` in
  `ZonPHP/inc/version_info.php`, configured in `ZonPHP/inc/init.php` with `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS,
  and session lifetime `0`). Stores only language, theme, active plant/date, and cached metadata.
* **Server logs:** Standard web server access/error logs handled by the operator's host.
* **External CDNs loaded by the visitor's browser:** `ajax.googleapis.com` (jQuery, jQuery UI), `cdn.jsdelivr.net`
  (Bootstrap CSS, Chart.js & plugins, Hammer.js), and `cdnjs.cloudflare.com` (Bootstrap JS, Bootstrap Datepicker, Font
  Awesome, Moment.js).
* **Optional operator-configured services:** Google Analytics (`googleTrackingId`, disabled by default) and external
  card images (`plantImages`). `checkVersion` runs server-side only and sends no visitor data.

### 2.2 License & Third-Party Asset Audit

* **Current license:** Root `LICENSE` is **GNU General Public License v3.0 (GPL-3.0)** — keep GPL-3.0 (ZonPHP builds
  on prior work by Slaper & Rally plus community contributors, and all v4 runtime dependencies are GPL-3.0 compatible).
* **Missing attribution:** `ZonPHP/inc/images/{de,en,fr,nl}.svg` originate from `lipis/flag-icons` (MIT) and require a
  preserved copyright/license notice in `THIRD_PARTY_LICENSES.md`.
* **Unused legacy assets (15 files, verified 0 references across all themes, PHP, CSS, JS, docs, and `EMU/`):**
  * `ZonPHP/inc/images/`: `bg_black_horizontal.png`, `bg_blackhover.png`, `bg_blackhover_horizontal.png`,
    `bg_blackpressed.png`, `bg_blackpressed_horizontal.png`, `bg_blueenergy.png`, `bg_darkbluehover.png`,
    `bg_darkbluepressed.png`, `bg_darkfire.png`, `blank.gif`, `calendar.gif`, `edit.png`, `logo.png`, `themes.svg`
  * `ZonPHP/images/`: `image2.jpg`
* **Active theme strips retained (5 files):** `bg_black.png`, `bg_darkblue.png`, `bg_default.png`, `bg_fire.png`,
  `bg_julia.png`.

---

## 3. Implementation Design

### 3.1 UI Choice: Dedicated Themed Page (`ZonPHP/legal.php`)

* Use a dedicated page (`ZonPHP/legal.php?type=impressum` / `?type=privacy`) mirroring `ZonPHP/docs.php` rather than a
  modal popup:
  * Provides direct, bookmarkable URLs (best practice for § 5 DDG / GDPR) that work without JavaScript.
  * Disables `<meta http-equiv="refresh">` (`autoReload`) while reading.
  * Avoids CSS collision with the existing global `.modal` image lightbox in `ZonPHP/inc/styles/style.css`.
* Place Impressum & Privacy links in `ZonPHP/inc/footer.php` inside `.zp-footer-legal` (outside `.smallFooter`, which is
  hidden on narrow screens) so links remain visible on every page and viewport size.
* Add `'type'` to `$preservedParams` in `ZonPHP/inc/topmenu.php` so switching language on `legal.php` reloads the same
  legal document in the newly chosen language.

### 3.2 Templates, Overrides & Safe Substitution

* Create `ZonPHP/legal/` with `index.php` guard and 8 personal-data-free Markdown templates:
  * `impressum_{de,en,fr,nl}.md`
  * `privacy_{de,en,fr,nl}.md`
* Add `ZonPHP/inc/legal.php` resolving templates in upgrade-safe order:
  1. `ZonPHP/legal/<type>_<lang>.custom.md`
  2. `ZonPHP/legal/<type>.custom.md`
  3. `ZonPHP/legal/<type>_<lang>.md`
  4. `ZonPHP/legal/<type>_en.md` (fallback)
* Ignore `/ZonPHP/legal/*.custom.md` in `.gitignore`.
* Substitute optional `[legal]` config fields (`name`, `street`, `city`, `country`, `email`, `phone`) and active
  `{{session_cookie_name}}`, localizing contact labels per language and cleanly omitting empty fields/sections.
* Extend `ZonPHP/inc/markdown.php` to support strictly validated `mailto:` links and standard two-space hard line
  breaks.

### 3.3 Configuration & Translations

* Add `[legal]` section (`showImpressum`, `showPrivacy`, `name`, `street`, `city`, `country`, `email`, `phone`) to
  `ZonPHP/parameters.php`, `ZonPHP/parameters_dev.php`, `ZonPHP/inc/load_parameters.php`, and
  `ZonPHP/docs/configuration.md`.
* Add `legal_title`, `legal_impressum`, `legal_privacy`, and `legal_not_found` to
  `ZonPHP/inc/language/{de,en,fr,nl}.ini`.

### 3.4 License Documentation & Legacy Cleanup

* Add `THIRD_PARTY_LICENSES.md` at the repository root (MIT notice for `flag-icons` + table of all CDN libraries).
* Add a **License** section to `README.md` referencing `LICENSE` and `THIRD_PARTY_LICENSES.md`.
* Delete the 15 verified unused legacy image files.

---

## 4. Verification & Security Plan

* **PHP syntax:** Run `php -l` on all added and modified PHP files.
* **Path traversal & symlink protection:** Verify strict allow-list for `type` (`impressum`, `privacy`) and `lang`
  (`de`, `en`, `fr`, `nl`), `realpath()` directory boundary check, symlink rejection, and 1 MB size limit.
* **XSS protection:** Verify raw `<script>`, `<img onerror=...>`, `javascript:` links, and malformed email payloads in
  both `.custom.md` files and `[legal]` config values are escaped and neutralized.
* **Functional checks:** Verify override precedence, empty-field omission, populated rendering (`<br>` and `mailto:`),
  disabled-page 404 behavior, and parsing of all 4 `.ini` language files.
* **Git policy:** Do not commit changes to git.
