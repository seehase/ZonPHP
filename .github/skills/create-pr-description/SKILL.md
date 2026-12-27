---
name: create-pr-description
description: Create a copy-and-paste ready pull request title and Markdown description from the branch changes, using .github/pull_request_template.md. Use only when the user says "create pr description".
---

# Create PR Description

Run this when the user asks for a "create pr description" (never automatically). Do not commit, push, or open the PR.

## Steps

1. **Collect changes:** Run `git status`, `git log origin/master..HEAD --oneline`, and
   `git diff origin/master..HEAD --stat`; read the diff only as far as needed to understand the main topic.
2. **Title:** Use a concise conventional title such as `feat: Short description` or `fix: Short description`.
   * Keep it short and precise; if several things changed, describe only the most important topic.
   * Start the short description with a capital letter, e.g. `feat: Add multi-language legal pages`.
3. **Description:** Fill in `.github/pull_request_template.md`, keeping its headings and order.
   * **Summary:** One or two sentences.
   * **Changes:** Only the main changes as short bullets (no file-by-file listing). Also note intentional
     repo-maintenance changes (e.g., `AGENTS.md`, `README.md`, `.github/skills/`, `docs/plans/`) as a short bullet so
     reviewers know they are deliberate.
   * **Reviewer Notes:** Mention configuration, upgrade, or behavioral impact (such as new `parameters.php` options or
     version bumps in `ZonPHP/inc/version_info.php`); remove the HTML comment placeholders.
   * **Related Issues:** Link relevant GitHub issues (e.g., `Fixes #123`) or omit if none apply.
4. **Output format:** Present the title and description each in its own fenced code block so they can be copied
   directly. Use a four-backtick fence for the description (it is Markdown and may contain inner code fences), and a
   plain `text` fence for the title. Print nothing else except an optional one-line note if needed.

## Output Example

Title:

```text
feat: Add multi-language legal pages
```

Description:

````markdown
# Summary

Short summary of the delivered change.

## Changes

* Main change one
* Main change two

## Reviewer Notes

Short notes on configuration, version bump, or verification.

## Related Issues

Closes #123
````
