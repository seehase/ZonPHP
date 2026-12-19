<?php
/**
 * Themed, offline-safe progress card and slim top banner for reconcile and large initial imports.
 * All dynamic values are strictly cast or escaped with htmlspecialchars() (zero raw HTML / zero innerHTML).
 */

function escapeProgressHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sanitizeThemeColor(string $value, string $fallback): string
{
    $trimmed = trim($value);
    if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $trimmed)) {
        return $trimmed;
    }
    return $fallback;
}

function formatDurationShort(int $seconds): string
{
    if ($seconds <= 0) {
        return '< 1s';
    }
    $hours = intdiv($seconds, 3600);
    $mins = intdiv($seconds % 3600, 60);
    $secs = $seconds % 60;
    if ($hours > 0) {
        return sprintf('%dh %dm', $hours, $mins);
    }
    if ($mins > 0) {
        return sprintf('%dm %02ds', $mins, $secs);
    }
    return sprintf('%ds', $secs);
}

/**
 * Compute derived progress metrics (percentage, rate, ETA) safely from a state array.
 *
 * @return array{pct: float, pctLabel: string, processed: int, total: int, remaining: int, rateLabel: string, etaLabel: string}
 */
function computeProgressMetrics(array $state): array
{
    $total = max(0, (int)($state['total_files'] ?? 0));
    $processed = max(0, min($total > 0 ? $total : PHP_INT_MAX, (int)($state['processed_files'] ?? 0)));
    $remaining = max(0, $total - $processed);

    $pct = ($total > 0) ? min(100.0, ($processed / $total) * 100.0) : (($state['status'] ?? '') === 'completed' ? 100.0 : 0.0);
    $pctLabel = number_format($pct, 1) . '%';

    $startedAt = (int)($state['started_at'] ?? time());
    $nowTs = (($state['status'] ?? '') === 'completed' && !empty($state['finished_at']))
        ? (int)$state['finished_at']
        : time();
    $elapsed = max(1, $nowTs - $startedAt);

    if ($processed > 0) {
        $rate = $processed / $elapsed;
        $rateLabel = number_format($rate, 1) . ' ' . getTxt('progress_files_per_sec');
        if ($remaining > 0 && $rate > 0.001) {
            $etaSec = (int)ceil($remaining / $rate);
            $etaLabel = '~' . formatDurationShort($etaSec);
        } else {
            $etaLabel = '0s';
        }
    } else {
        $rateLabel = getTxt('progress_calculating');
        $etaLabel = getTxt('progress_calculating');
    }

    return array(
        'pct'       => $pct,
        'pctLabel'  => $pctLabel,
        'processed' => $processed,
        'total'     => $total,
        'remaining' => $remaining,
        'rateLabel' => $rateLabel,
        'etaLabel'  => $etaLabel,
    );
}

/**
 * Render and output the full-page themed progress card (auto-refreshing while running,
 * auto-redirecting to index.php after 3s upon completion).
 */
function renderProgressPage(array $state, array $params, array $colors, bool $isCompleted = false, ?int $refreshSecondsOverride = null): void
{
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self'; object-src 'none'; frame-ancestors 'self';");
    }

    $kind = ($state['kind'] ?? 'reconcile') === 'import' ? 'import' : 'reconcile';
    $isDryRun = !empty($state['dry_run']);
    $isQueued = (($state['status'] ?? '') === 'queued');
    $metrics = computeProgressMetrics($state);

    $farmName = escapeProgressHtml((string)($params['farm']['name'] ?? 'ZonPHP'));
    $title = escapeProgressHtml($kind === 'import' ? getTxt('progress_import_title') : getTxt('progress_reconcile_title'));
    $currentPlant = escapeProgressHtml((string)($state['current_plant'] ?? ''));
    $currentDate = escapeProgressHtml((string)($state['current_date'] ?? ''));

    $bgBody = sanitizeThemeColor((string)($colors['color_background_body'] ?? '#888888'), '#888888');
    $accent = sanitizeThemeColor((string)($colors['color_button_background'] ?? '#333192'), '#333192');
    $accentText = sanitizeThemeColor((string)($colors['color_button_text'] ?? '#ffffff'), '#ffffff');
    $barColor = sanitizeThemeColor((string)($colors['color_chartbar1'] ?? '#003399'), '#003399');

    $indexUrl = HTML_PATH . 'index.php';
    $refreshUrl = $isCompleted ? $indexUrl : $indexUrl;
    if ($refreshSecondsOverride !== null) {
        $refreshSeconds = max(1, $refreshSecondsOverride);
    } elseif ($isCompleted) {
        $refreshSeconds = 3;
    } elseif ($isQueued) {
        $refreshSeconds = 1;
    } else {
        $refreshSeconds = 4;
    }

    if ($isCompleted) {
        $badgeText = escapeProgressHtml(getTxt('progress_complete'));
        $badgeClass = 'zp-badge zp-badge-done';
        $barClass = 'zp-bar-fill zp-bar-done';
        $pctWidth = '100';
        $pctDisplay = '100.0%';
    } elseif ($isDryRun) {
        $badgeText = escapeProgressHtml(getTxt('progress_dry_run'));
        $badgeClass = 'zp-badge zp-badge-dry';
        $barClass = 'zp-bar-fill zp-bar-active';
        $pctWidth = number_format($metrics['pct'], 1, '.', '');
        $pctDisplay = escapeProgressHtml($metrics['pctLabel']);
    } else {
        $badgeText = escapeProgressHtml(getTxt('progress_running'));
        $badgeClass = 'zp-badge zp-badge-run';
        $barClass = 'zp-bar-fill zp-bar-active';
        $pctWidth = number_format($metrics['pct'], 1, '.', '');
        $pctDisplay = escapeProgressHtml($metrics['pctLabel']);
    }

    $filesFormatted = number_format($metrics['processed']) . ' / ' . number_format($metrics['total']);
    $currentDisplay = trim($currentPlant . ($currentDate !== '' ? ' · ' . $currentDate : ''));
    if ($currentDisplay === '') {
        $currentDisplay = '—';
    }

    if ($kind === 'reconcile') {
        $findingsLabel = escapeProgressHtml(getTxt('progress_findings'));
        $findingsValue = sprintf(
            '%s: %d · %s: %d · %s: %d',
            escapeProgressHtml(getTxt('progress_missing')),
            (int)($state['missing_count'] ?? 0),
            escapeProgressHtml(getTxt('progress_mismatched')),
            (int)($state['mismatched_count'] ?? 0),
            escapeProgressHtml(getTxt('progress_repaired')),
            (int)($state['repaired_count'] ?? 0)
        );
    } else {
        $findingsLabel = escapeProgressHtml(getTxt('progress_imported'));
        $findingsValue = sprintf(
            '%s: %s · %s: %s',
            escapeProgressHtml(getTxt('progress_imported')),
            number_format((int)($state['imported_count'] ?? 0)),
            escapeProgressHtml(getTxt('progress_remaining')),
            number_format($metrics['remaining'])
        );
    }

    $footerNote = $isCompleted
        ? escapeProgressHtml(getTxt('progress_redirecting'))
        : escapeProgressHtml(getTxt('progress_auto_refresh'));
    $btnText = $isCompleted
        ? escapeProgressHtml(getTxt('progress_go_dashboard'))
        : escapeProgressHtml(getTxt('progress_refresh_now'));
    $cssHref = escapeProgressHtml(HTML_PATH . 'inc/styles/progress.css');
    $logoSrc = escapeProgressHtml(HTML_PATH . 'inc/images/logo_reverse.svg');
    $safeRefreshUrl = escapeProgressHtml($refreshUrl);

    echo "<!DOCTYPE html>\n";
    echo '<html lang="' . escapeProgressHtml((string)($_SESSION['language'] ?? 'en')) . "\">\n";
    echo "<head>\n";
    echo "    <meta charset=\"UTF-8\">\n";
    echo "    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">\n";
    echo '    <meta http-equiv="refresh" content="' . (int)$refreshSeconds . ';url=' . $safeRefreshUrl . "\">\n";
    echo '    <title>' . $farmName . ' — ' . $title . "</title>\n";
    echo '    <link rel="stylesheet" href="' . $cssHref . "\">\n";
    echo "    <style>\n";
    echo "        :root {\n";
    echo "            --zp-bg: " . $bgBody . ";\n";
    echo "            --zp-accent: " . $accent . ";\n";
    echo "            --zp-accent-text: " . $accentText . ";\n";
    echo "            --zp-bar: " . $barColor . ";\n";
    echo "        }\n";
    echo "    </style>\n";
    echo "</head>\n";
    echo "<body class=\"zp-progress-body\">\n";
    echo "    <main class=\"zp-progress-card\">\n";
    echo "        <div class=\"zp-card-header\">\n";
    echo "            <div class=\"zp-brand\">\n";
    echo '                <img src="' . $logoSrc . "\" alt=\"ZonPHP\" class=\"zp-logo\">\n";
    echo "                <div>\n";
    echo '                    <div class="zp-farm-name">' . $farmName . "</div>\n";
    echo '                    <h1 class="zp-title">' . $title . "</h1>\n";
    echo "                </div>\n";
    echo "            </div>\n";
    echo '            <span class="' . $badgeClass . '">' . $badgeText . "</span>\n";
    echo "        </div>\n";
    echo "        <div class=\"zp-bar-section\">\n";
    echo "            <div class=\"zp-bar-meta\">\n";
    echo '                <span class="zp-bar-pct">' . $pctDisplay . "</span>\n";
    echo '                <span class="zp-bar-count">' . escapeProgressHtml($filesFormatted) . ' ' . escapeProgressHtml(getTxt('progress_files')) . "</span>\n";
    echo "            </div>\n";
    echo '            <div class="zp-bar-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $pctWidth . "\">\n";
    echo '                <div class="' . $barClass . '" style="width: ' . $pctWidth . "%\"></div>\n";
    echo "            </div>\n";
    echo "        </div>\n";
    echo "        <div class=\"zp-stats-grid\">\n";
    echo "            <div class=\"zp-stat-tile\">\n";
    echo '                <div class="zp-stat-label">' . escapeProgressHtml(getTxt('progress_current')) . "</div>\n";
    echo '                <div class="zp-stat-value">' . $currentDisplay . "</div>\n";
    echo "            </div>\n";
    echo "            <div class=\"zp-stat-tile\">\n";
    echo '                <div class="zp-stat-label">' . escapeProgressHtml(getTxt('progress_speed_eta')) . "</div>\n";
    echo '                <div class="zp-stat-value">' . escapeProgressHtml($metrics['rateLabel']) . ' · ' . escapeProgressHtml($metrics['etaLabel']) . "</div>\n";
    echo "            </div>\n";
    echo "            <div class=\"zp-stat-tile zp-stat-wide\">\n";
    echo '                <div class="zp-stat-label">' . $findingsLabel . "</div>\n";
    echo '                <div class="zp-stat-value">' . $findingsValue . "</div>\n";
    echo "            </div>\n";
    echo "        </div>\n";
    echo "        <div class=\"zp-card-footer\">\n";
    echo '            <span class="zp-footer-note">' . $footerNote . "</span>\n";
    echo '            <a class="zp-btn" href="' . $safeRefreshUrl . '">' . $btnText . "</a>\n";
    echo "        </div>\n";
    echo "    </main>\n";
    echo "</body>\n";
    echo "</html>\n";
}

/**
 * Render a slim inline progress banner below the top navigation bar when
 * reconcile runs in non-blocking dashboard mode (show_progress_page = false).
 */
function renderSlimProgressBanner(array $state, array $colors): string
{
    $kind = ($state['kind'] ?? 'reconcile') === 'import' ? 'import' : 'reconcile';
    $metrics = computeProgressMetrics($state);
    $title = escapeProgressHtml($kind === 'import' ? getTxt('progress_import_title') : getTxt('progress_reconcile_title'));
    $plant = escapeProgressHtml((string)($state['current_plant'] ?? ''));
    $barColor = sanitizeThemeColor((string)($colors['color_chartbar1'] ?? '#003399'), '#003399');
    $pctWidth = number_format($metrics['pct'], 1, '.', '');
    $cssHref = escapeProgressHtml(HTML_PATH . 'inc/styles/progress.css');

    $summary = sprintf(
        '%s%s: %s / %s (%s) · %s',
        $title,
        $plant !== '' ? ' (' . $plant . ')' : '',
        number_format($metrics['processed']),
        number_format($metrics['total']),
        escapeProgressHtml($metrics['pctLabel']),
        escapeProgressHtml($metrics['etaLabel'])
    );

    return '<link rel="stylesheet" href="' . $cssHref . '">'
        . '<div class="zp-slim-banner" role="status">'
        . '<div class="zp-slim-text">' . $summary . '</div>'
        . '<div class="zp-slim-track"><div class="zp-slim-fill" style="width:' . $pctWidth . '%;background-color:' . $barColor . ';"></div></div>'
        . '</div>';
}
