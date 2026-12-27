<?php
/**
 * Zero-dependency, XSS-safe Markdown-to-HTML renderer and safe doc discovery for ZonPHP.
 *
 * Security guarantees:
 * - Escapes all raw input via htmlspecialchars() before inline formatting (no raw HTML passthrough).
 * - Quotes all generated HTML attributes.
 * - Strictly allow-lists link schemes (https://, http://, #anchor, ?doc=<slug>, or sibling .md slug).
 * - Enforces realpath() directory boundary, symlink rejection, and 1 MB max file size.
 */

const ZONPHP_MAX_DOC_BYTES = 1048576; // 1 MB

/**
 * Discover all available .md documentation files inside $docsRoot, with optional localized overrides
 * under $docsRoot/<lang>/<slug>.md.
 *
 * @return array<string, array{slug: string, title: string, path: string}>
 */
function discoverZonphpDocs(string $docsRoot, string $lang = 'en'): array
{
    $realRoot = realpath($docsRoot);
    if ($realRoot === false || !is_dir($realRoot)) {
        return array();
    }

    $safeLang = (function_exists('isValidLanguage') && isValidLanguage($lang)) ? strtolower($lang) : 'en';
    $langDir = $realRoot . DIRECTORY_SEPARATOR . $safeLang;
    $realLangDir = (!is_link($langDir) && is_dir($langDir)) ? realpath($langDir) : false;
    if ($realLangDir !== false && strpos($realLangDir, $realRoot . DIRECTORY_SEPARATOR) !== 0) {
        $realLangDir = false;
    }

    $entries = @scandir($realRoot);
    if (!is_array($entries)) {
        return array();
    }

    $docs = array();
    foreach ($entries as $filename) {
        if ($filename === '.' || $filename === '..') {
            continue;
        }
        if (strtolower(substr($filename, -3)) !== '.md') {
            continue;
        }
        $slug = substr($filename, 0, -3);
        if (!preg_match('/^[a-zA-Z0-9_-]+$/', $slug)) {
            continue;
        }

        $candidate = $realRoot . DIRECTORY_SEPARATOR . $filename;
        if (is_link($candidate) || !is_file($candidate)) {
            continue;
        }
        $realFile = realpath($candidate);
        if ($realFile === false || strpos($realFile, $realRoot . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }

        // Optional localized override under docs/<lang>/<slug>.md
        if ($realLangDir !== false) {
            $locCandidate = $realLangDir . DIRECTORY_SEPARATOR . $filename;
            if (!is_link($locCandidate) && is_file($locCandidate)) {
                $realLoc = realpath($locCandidate);
                if ($realLoc !== false && strpos($realLoc, $realLangDir . DIRECTORY_SEPARATOR) === 0) {
                    $realFile = $realLoc;
                }
            }
        }

        $size = @filesize($realFile);
        if ($size === false || $size > ZONPHP_MAX_DOC_BYTES) {
            continue;
        }

        $title = extractMarkdownTitle($realFile, $slug);
        $docs[$slug] = array(
            'slug'  => $slug,
            'title' => $title,
            'path'  => $realFile,
        );
    }

    ksort($docs);
    return $docs;
}

/**
 * Extract the first H1 heading from a Markdown file, falling back to a formatted slug.
 */
function extractMarkdownTitle(string $filePath, string $fallbackSlug): string
{
    $fp = @fopen($filePath, 'r');
    if ($fp !== false) {
        for ($i = 0; $i < 30 && !feof($fp); $i++) {
            $line = fgets($fp, 1024);
            if ($line === false) {
                break;
            }
            $trimmed = trim($line);
            if (preg_match('/^#\s+(.+)$/', $trimmed, $m)) {
                fclose($fp);
                return trim(str_replace('`', '', $m[1]));
            }
        }
        fclose($fp);
    }
    return ucwords(str_replace(array('-', '_'), ' ', $fallbackSlug));
}

function escapeMdHtml(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function makeHeadingAnchor(string $rawHeading): string
{
    $slug = strtolower(trim($rawHeading));
    $slug = preg_replace('/[^a-z0-9\s\-]/', '', $slug);
    $slug = preg_replace('/[\s\-]+/', '-', (string)$slug);
    $slug = trim((string)$slug, '-');
    return $slug !== '' ? $slug : 'section';
}

/**
 * Sanitize a Markdown link target against a strict scheme/target allow-list.
 */
function sanitizeMarkdownUrl(string $rawUrl, array $validDocSlugs = array()): ?string
{
    $url = trim($rawUrl);
    if ($url === '') {
        return null;
    }

    // Internal heading anchor
    if ($url[0] === '#') {
        $anchor = preg_replace('/[^a-zA-Z0-9_-]/', '', substr($url, 1));
        return $anchor !== '' ? '#' . $anchor : null;
    }

    // Relative ?doc=<slug>
    if (preg_match('/^\?doc=([a-zA-Z0-9_-]+)(#[a-zA-Z0-9_-]+)?$/', $url, $m)) {
        $slug = $m[1];
        $hash = $m[2] ?? '';
        if (count($validDocSlugs) === 0 || in_array($slug, $validDocSlugs, true)) {
            return '?doc=' . rawurlencode($slug) . $hash;
        }
        return null;
    }

    // Sibling Markdown file link e.g. reconcile.md or ./reconcile.md#section
    if (preg_match('/^(?:\.\/)?([a-zA-Z0-9_-]+)\.md(#[a-zA-Z0-9_-]+)?$/', $url, $m)) {
        $slug = $m[1];
        $hash = $m[2] ?? '';
        if (count($validDocSlugs) === 0 || in_array($slug, $validDocSlugs, true)) {
            return '?doc=' . rawurlencode($slug) . $hash;
        }
        return null;
    }

    // External http(s) URL only
    if (preg_match('/^https?:\/\/[^\s<>"\'`]+$/i', $url)) {
        return $url;
    }

    // Strictly validated mailto: link
    if (stripos($url, 'mailto:') === 0) {
        $email = trim(substr($url, 7));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return 'mailto:' . $email;
        }
        return null;
    }

    // Reject javascript:, data:, vbscript:, file:, etc.
    return null;
}

/**
 * Format inline Markdown safely: escapes all raw text first, protects code spans,
 * then applies links, bold, italic, and strikethrough.
 */
function renderMarkdownInline(string $rawText, array $validDocSlugs = array()): string
{
    $escaped = escapeMdHtml($rawText);

    // 1. Protect inline code spans (`...`) using placeholders
    $codePlaceholders = array();
    $escaped = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codePlaceholders) {
        $idx = count($codePlaceholders);
        $token = "\x02CODE" . $idx . "\x03";
        $codePlaceholders[$token] = '<code>' . $m[1] . '</code>';
        return $token;
    }, $escaped);

    // 2. Markdown links [label](url)
    $escaped = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function ($m) use ($validDocSlugs) {
        $label = $m[1];
        $decodedUrl = html_entity_decode($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeUrl = sanitizeMarkdownUrl($decodedUrl, $validDocSlugs);
        if ($safeUrl === null) {
            return $label;
        }
        $href = escapeMdHtml($safeUrl);
        $isExternal = (stripos($safeUrl, 'http://') === 0 || stripos($safeUrl, 'https://') === 0);
        if ($isExternal) {
            return '<a href="' . $href . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
        }
        return '<a href="' . $href . '">' . $label . '</a>';
    }, (string)$escaped);

    // 3. Bold (**text** or __text__)
    $escaped = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', (string)$escaped);
    $escaped = preg_replace('/__(.+?)__/', '<strong>$1</strong>', (string)$escaped);

    // 4. Strikethrough (~~text~~)
    $escaped = preg_replace('/~~(.+?)~~/', '<del>$1</del>', (string)$escaped);

    // 5. Italic (*text*)
    $escaped = preg_replace('/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/', '<em>$1</em>', (string)$escaped);

    // 6. Restore inline code placeholders
    if (count($codePlaceholders) > 0) {
        $escaped = strtr((string)$escaped, $codePlaceholders);
    }

    return (string)$escaped;
}

/**
 * Split a Markdown table row into trimmed cell strings.
 *
 * @return array<int, string>
 */
function splitMarkdownTableRow(string $line): array
{
    $trimmed = trim($line);
    if (strlen($trimmed) > 0 && $trimmed[0] === '|') {
        $trimmed = substr($trimmed, 1);
    }
    if (strlen($trimmed) > 0 && substr($trimmed, -1) === '|') {
        $trimmed = substr($trimmed, 0, -1);
    }
    $cells = explode('|', $trimmed);
    return array_map('trim', $cells);
}

/**
 * Render a Markdown document string into safe HTML.
 */
function renderMarkdownToSafeHtml(string $markdown, array $validDocSlugs = array()): string
{
    if (substr($markdown, 0, 3) === "\xEF\xBB\xBF") {
        $markdown = substr($markdown, 3);
    }
    $lines = preg_split('/\r\n|\n|\r/', $markdown);
    if (!is_array($lines)) {
        return '';
    }

    $html = array();
    $total = count($lines);
    $i = 0;

    while ($i < $total) {
        $line = $lines[$i];
        $trimmed = trim($line);

        // Blank line
        if ($trimmed === '') {
            $i++;
            continue;
        }

        // Fenced code block (``` or ~~~)
        if (preg_match('/^(`{3,}|~{3,})\s*([a-zA-Z0-9_-]*)\s*$/', $trimmed, $m)) {
            $fenceChar = $m[1][0];
            $fenceLen = strlen($m[1]);
            $lang = $m[2];
            $i++;
            $codeLines = array();
            while ($i < $total) {
                $closeTrim = trim($lines[$i]);
                if (preg_match('/^' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}\s*$/', $closeTrim)) {
                    $i++;
                    break;
                }
                $codeLines[] = $lines[$i];
                $i++;
            }
            $langAttr = ($lang !== '') ? ' class="language-' . escapeMdHtml($lang) . '"' : '';
            $html[] = '<pre><code' . $langAttr . '>' . escapeMdHtml(implode("\n", $codeLines)) . '</code></pre>';
            continue;
        }

        // Heading (# .. ######)
        if (preg_match('/^(#{1,6})\s+(.+?)\s*#*$/', $trimmed, $m)) {
            $level = strlen($m[1]);
            $anchor = escapeMdHtml(makeHeadingAnchor($m[2]));
            $html[] = '<h' . $level . ' id="' . $anchor . '">' . renderMarkdownInline($m[2], $validDocSlugs) . '</h' . $level . '>';
            $i++;
            continue;
        }

        // Horizontal rule
        if (preg_match('/^(?:---+|\*\*\*+|___+)$/', $trimmed)) {
            $html[] = '<hr>';
            $i++;
            continue;
        }

        // Blockquote / GitHub-style alert (> [!NOTE] ...)
        if (preg_match('/^>\s?(.*)$/', $trimmed)) {
            $quoteLines = array();
            while ($i < $total && preg_match('/^>\s?(.*)$/', trim($lines[$i]), $qm)) {
                $quoteLines[] = $qm[1];
                $i++;
            }
            $calloutClass = '';
            $calloutTitle = '';
            if (count($quoteLines) > 0 && preg_match('/^\[!(NOTE|TIP|IMPORTANT|WARNING|CAUTION)\]\s*(.*)$/i', trim($quoteLines[0]), $cm)) {
                $type = strtolower($cm[1]);
                $calloutClass = ' class="md-callout md-callout-' . escapeMdHtml($type) . '"';
                $calloutTitle = '<div class="md-callout-title">' . escapeMdHtml(strtoupper($type)) . '</div>';
                if (trim($cm[2]) !== '') {
                    $quoteLines[0] = trim($cm[2]);
                } else {
                    array_shift($quoteLines);
                }
            }
            $bodyParts = array();
            foreach ($quoteLines as $ql) {
                $bodyParts[] = renderMarkdownInline($ql, $validDocSlugs);
            }
            $html[] = '<blockquote' . $calloutClass . '>' . $calloutTitle . '<p>' . implode('<br>', $bodyParts) . '</p></blockquote>';
            continue;
        }

        // Table (header row + separator row like | --- | --- |)
        if (strpos($trimmed, '|') !== false && ($i + 1) < $total
            && preg_match('/^\|?\s*:?-{3,}:?\s*(?:\|\s*:?-{3,}:?\s*)+\|?$/', trim($lines[$i + 1]))
        ) {
            $headers = splitMarkdownTableRow($trimmed);
            $i += 2;
            $rows = array();
            while ($i < $total && trim($lines[$i]) !== '' && strpos($lines[$i], '|') !== false) {
                $rows[] = splitMarkdownTableRow($lines[$i]);
                $i++;
            }
            $tableHtml = '<div class="md-table-wrap"><table><thead><tr>';
            foreach ($headers as $hCell) {
                $tableHtml .= '<th>' . renderMarkdownInline($hCell, $validDocSlugs) . '</th>';
            }
            $tableHtml .= '</tr></thead><tbody>';
            foreach ($rows as $rCells) {
                $tableHtml .= '<tr>';
                foreach ($rCells as $cell) {
                    $tableHtml .= '<td>' . renderMarkdownInline($cell, $validDocSlugs) . '</td>';
                }
                $tableHtml .= '</tr>';
            }
            $tableHtml .= '</tbody></table></div>';
            $html[] = $tableHtml;
            continue;
        }

        // Unordered list (- or * or +)
        if (preg_match('/^[-*+]\s+(.+)$/', $trimmed)) {
            $items = array();
            while ($i < $total && preg_match('/^\s*[-*+]\s+(.+)$/', $lines[$i], $lm)) {
                $items[] = '<li>' . renderMarkdownInline($lm[1], $validDocSlugs) . '</li>';
                $i++;
            }
            $html[] = '<ul>' . implode("\n", $items) . '</ul>';
            continue;
        }

        // Ordered list (1. ...)
        if (preg_match('/^\d+\.\s+(.+)$/', $trimmed)) {
            $items = array();
            while ($i < $total && preg_match('/^\s*\d+\.\s+(.+)$/', $lines[$i], $lm)) {
                $items[] = '<li>' . renderMarkdownInline($lm[1], $validDocSlugs) . '</li>';
                $i++;
            }
            $html[] = '<ol>' . implode("\n", $items) . '</ol>';
            continue;
        }

        // Paragraph (collect consecutive plain lines; support two-space hard line breaks)
        $paraParts = array();
        while ($i < $total) {
            $rawCur = $lines[$i];
            $curTrim = trim($rawCur);
            if ($curTrim === ''
                || preg_match('/^(#{1,6}\s+|`{3,}|~{3,}|>|[-*+]\s+|\d+\.\s+|(?:---+|\*\*\*+|___+)$)/', $curTrim)
            ) {
                break;
            }
            $hasHardBreak = (substr($rawCur, -2) === '  ');
            $paraParts[] = array(
                'html' => renderMarkdownInline($curTrim, $validDocSlugs),
                'br'   => $hasHardBreak,
            );
            $i++;
        }
        if (count($paraParts) > 0) {
            $paraOut = '';
            $lastIdx = count($paraParts) - 1;
            foreach ($paraParts as $idx => $part) {
                $paraOut .= $part['html'];
                if ($idx < $lastIdx) {
                    $paraOut .= $part['br'] ? '<br>' : ' ';
                }
            }
            $html[] = '<p>' . $paraOut . '</p>';
        }
    }

    return implode("\n", $html);
}
