# Plan: Copy & Adapt AI Instructions, Local Agent Rules, and Repository Skills

## 1. Goal

Copy and adapt the AI assistant instructions, local `.agents/` setup, and `.github/skills/` from
`/Users/seehausen/Developer/neowx-material` into the **ZonPHP** repository so AI tools have accurate ZonPHP
architecture context, planning rules, and reusable repository skills.

---

## 2. Source Inventory & Adaptation Mapping

| Source (`neowx-material`) | Target (`ZonPHP`) | Planned Adaptation |
| :--- | :--- | :--- |
| `AGENTS.md` | `AGENTS.md` | Rewrite for ZonPHP's PHP 8 / MySQL / Chart.js 4 / Bootstrap 5 architecture, directory layout, security rules, multi-language files, version check workflow (`ZonPHP/inc/version_info.php`), plan-first rule (`docs/plans/`), and `.github/skills/` usage. |
| `GEMINI.md` (`-> AGENTS.md` symlink) | `GEMINI.md` (`-> AGENTS.md` symlink) | Create relative symlink `GEMINI.md -> AGENTS.md` so both stay permanently in sync. |
| `.github/skills/create-pr-description/SKILL.md` | `.github/skills/create-pr-description/SKILL.md` | Adapt for ZonPHP (`origin/master..HEAD`, `.github/pull_request_template.md`, GitHub issue references instead of `[EPDF-1234]`, and conventional prefixes like `feat:` / `fix:` / `docs:` / `chore:`). |
| `.github/pull_request_template.md` *(referenced by PR skill)* | `.github/pull_request_template.md` | Copy the PR template so `create-pr-description` has a real template in ZonPHP. |
| `.github/skills/markdown-linting/SKILL.md` | `.github/skills/markdown-linting/SKILL.md` | Adapt for ZonPHP Markdown files (`README.md`, `AGENTS.md`, `docs/plans/*.md`, `ZonPHP/docs/*.md`, `ZonPHP/legal/*.md`); remove references to non-existent `.pre-commit-config.yaml` and note optional `markdownlint-cli2` usage. |
| `.agents/rules/local_environment.md` *(symlink to global `neowx-material.md`)* | `.agents/rules/local_environment.md` | Create a ZonPHP-specific local environment rule (MAMP workspace `/Applications/MAMP/htdocs/ZonPHP`, MAMP PHP 8 CLI path, local `parameters_dev.php` override, and manual git commit rule) instead of linking `neowx-material`'s NAS runbook. |
| `.agents/chezmoi_setup_guide.md` | `.agents/chezmoi_setup_guide.md` *(optional)* | Personal macOS dotfiles guide; copy only if you want it duplicated here (otherwise omit). |
| `.gitignore` (`/.agents/`) | `.gitignore` | Add `/.agents/` to `.gitignore` (matching `neowx-material`) so local personal environment notes/rules are never committed to the public repository. |

---

## 3. Detailed Changes

### 3.1 `AGENTS.md` and `GEMINI.md`

* **Project Overview & Stack:** PHP 8+, MySQL/MariaDB (`mysqli` prepared statements), Chart.js 4.4 + plugins via CDN,
  Bootstrap 5, jQuery/jQuery UI, zero-dependency Markdown renderer (`ZonPHP/inc/markdown.php`).
* **Directory Structure:** Accurate tree covering `ZonPHP/` (`inc/`, `charts/`, `pages/`, `importer/`, `cli/`, `docs/`,
  `legal/`, `themes/`), `EMU/`, `docs/plans/`, `.github/skills/`, and `.github/workflows/`.
* **Development Guidelines & Constraints:**
  * **Configuration:** `ZonPHP/parameters.php` (INI with `<?php` header), local `ZonPHP/parameters_dev.php` override
    (gitignored), validation in `ZonPHP/inc/load_parameters.php` and `ZonPHP/validate.php`.
  * **Security:** Always escape HTML via `h()`, use prepared statements (`mysqli_prepare`), enforce `realpath()`
    directory boundaries and symlink rejection for file reads (`markdown.php`, `legal.php`), and never hardcode
    personal details or credentials in tracked files.
  * **Localization & Legal:** Keep all 4 languages (`de`, `en`, `fr`, `nl`) in sync across
    `ZonPHP/inc/language/*.ini` and `ZonPHP/legal/*_<lang>.md`.
  * **Version Management:** Pull requests to `master` must bump `$version` in `ZonPHP/inc/version_info.php` (enforced
    by `.github/workflows/pr-version-check.yml`). Note that `$zonPHPSessionID` is derived from `$version`.
  * **Git Policy:** Never commit changes to git unless explicitly requested; the maintainer commits manually.
  * **Create Plan First:** Before implementing changes, create a plan file in `docs/plans/` describing what will be
    done and wait for explicit approval before implementing.
  * **Repository Skills:** Always check `.github/skills/*/SKILL.md` and follow matching skills.
* **Symlink:** Create `GEMINI.md -> AGENTS.md`.

### 3.2 `.github/skills/` & `.github/pull_request_template.md`

* Copy and adapt `.github/skills/create-pr-description/SKILL.md` and `.github/pull_request_template.md`.
* Copy and adapt `.github/skills/markdown-linting/SKILL.md` to match ZonPHP's Markdown structure and rules.

### 3.3 `.agents/` & `.gitignore`

* Add `/.agents/` to `.gitignore`.
* Create `.agents/rules/local_environment.md` with ZonPHP's local MAMP development details (no `neowx-material` NAS
  references).

---

## 4. Verification & Security Plan

* Verify `GEMINI.md` is a valid relative symlink resolving to `AGENTS.md`.
* Verify `git status` confirms `/.agents/` is ignored and cannot be accidentally staged or committed.
* Verify no `neowx-material` paths, WeeWX references, Cheetah/SCSS instructions, or personal credentials remain in any
  tracked file (`AGENTS.md`, `GEMINI.md`, `.github/skills/**`, `.github/pull_request_template.md`).
* Verify Markdown formatting compliance (line length <= 120 chars outside tables, blank lines and language tags on
  fenced code blocks, single-space list markers, unique headings).
* Do not commit changes to git.
