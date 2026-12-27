---
name: markdown-linting
description: Write or edit Markdown files in this repo (README.md, AGENTS.md, docs/plans/, ZonPHP/docs/, ZonPHP/legal/). Use for markdownlint-cli2 compliance.
---

# Markdown Linting

* Keep all Markdown files compliant with standard `markdownlint` / `markdownlint-cli2` rules.
* If `markdownlint-cli2` is installed locally, run `markdownlint-cli2 '**/*.md'` after changes and fix all reported
  errors before considering the work complete.

Follow these `markdownlint` rules when generating or modifying Markdown files:

1. **Line Length (MD013)**:
   * Limit lines to **120 characters**.
   * Exception: Tables and long URLs may exceed this limit.
   * Break long lines at appropriate points (e.g., after punctuation or between words).

2. **List Markers (MD030)**:
   * Use exactly **one space** after list markers (e.g., `* Item`, `1. Item`).
   * Do not use multiple spaces (e.g., `*   Item` is invalid).

3. **Fenced Code Blocks (MD031, MD040)**:
   * Always surround fenced code blocks with **blank lines** (one before, one after).
   * Always specify the **language** for the code block (e.g., `php`, `bash`, `ini`, `text`, `markdown`).

4. **Headings (MD024)**:
   * Do not use duplicate headings within the same document.
   * If similar sections are needed, make the headings unique (e.g., "Logging Usage", "Notification Usage").

5. **Inline HTML (MD033)**:
   * Inline HTML is allowed where needed (note: ZonPHP's in-app Markdown renderer in `ZonPHP/inc/markdown.php` escapes
     raw HTML, so avoid raw HTML in `ZonPHP/docs/*.md` and `ZonPHP/legal/*.md`).

6. **General Formatting**:
   * Ensure consistent indentation.
   * Use proper Markdown syntax for links and images.

7. **Table Column Style (MD060)**:
   * Use consistent spaces around pipe characters in Markdown tables, including delimiter rows.
