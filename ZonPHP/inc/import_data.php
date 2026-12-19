<?php
global $params, $colors, $con, $debugmode;

$importer = clean((string)($params['importer'] ?? ''));
if ($debugmode) error_log("Call Importer --> ");

$isCli = (PHP_SAPI === 'cli');
$scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
$isChartAjax = (strpos($scriptName, '/charts/') !== false)
    || (strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest');
$isTriggerEndpoint = (basename($scriptName) === 'trigger_import.php');
$canRenderHtmlProgress = !$isCli && !$isChartAjax && !$isTriggerEndpoint;

// 1. On-demand file-triggered reconcile (only when reconcile.job.php exists in ROOT_DIR)
$reconcileJobPath = ROOT_DIR . DIRECTORY_SEPARATOR . 'reconcile.job.php';
if (is_file($reconcileJobPath)) {
    require_once ROOT_DIR . '/inc/reconcile.php';

    if ($isChartAjax) {
        // Never block or hijack AJAX chart fetches with reconcile chunks
        return;
    }

    $jobPreview = parseReconcileJobFile($reconcileJobPath, $params, $isCli);
    $wantsProgressPage = $canRenderHtmlProgress && $jobPreview['ok'] && !empty($jobPreview['config']['show_progress_page']);

    // Instant first-load progress card (< 0.1s) before starting the first heavy chunk
    if ($wantsProgressPage) {
        $bootState = bootstrapReconcileStateIfNeeded($params);
        if (is_array($bootState)) {
            require_once ROOT_DIR . '/inc/progress_view.php';
            if (function_exists('fastcgi_finish_request')) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                renderProgressPage($bootState, $params, $colors ?? array(), false, 4);
                @fastcgi_finish_request();
                runReconcileStep($con, $params, false);
                exit;
            }
            renderProgressPage($bootState, $params, $colors ?? array(), false, 1);
            exit;
        }
    }

    // On PHP-FPM in progress-page mode: flush current progress card first, then run chunk asynchronously
    if ($wantsProgressPage && function_exists('fastcgi_finish_request')) {
        $currentState = readGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE);
        if (is_array($currentState) && in_array($currentState['status'] ?? '', array('queued', 'running'), true)) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            require_once ROOT_DIR . '/inc/progress_view.php';
            renderProgressPage($currentState, $params, $colors ?? array(), false, 4);
            @fastcgi_finish_request();
            runReconcileStep($con, $params, false);
            exit;
        }
    }

    // On PHP-FPM in non-blocking dashboard banner mode, defer chunk until after HTML response is flushed
    if (!$wantsProgressPage && $canRenderHtmlProgress && function_exists('fastcgi_finish_request')) {
        $currentState = readGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE);
        if (is_array($currentState) && in_array($currentState['status'] ?? '', array('queued', 'running'), true)) {
            $GLOBALS['zonphpProgressBannerState'] = $currentState;
        }
        register_shutdown_function(function () use ($con, $params) {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }
            if (function_exists('fastcgi_finish_request')) {
                @fastcgi_finish_request();
            }
            if (is_file(ROOT_DIR . DIRECTORY_SEPARATOR . ZONPHP_RECONCILE_JOB_FILE)) {
                runReconcileStep($con, $params, false);
            }
        });
        return;
    }

    // Release PHP session lock before potentially long chunk so other tabs never block
    if (!$isCli && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $result = runReconcileStep($con, $params, $isCli);
    $action = $result['action'];
    $state = $result['state'];

    if ($wantsProgressPage && in_array($action, array('in_progress', 'busy', 'completed'), true) && is_array($state)) {
        require_once ROOT_DIR . '/inc/progress_view.php';
        renderProgressPage($state, $params, $colors ?? array(), $action === 'completed');
        exit;
    }

    if (!$wantsProgressPage && in_array($action, array('in_progress', 'busy'), true) && is_array($state)) {
        $GLOBALS['zonphpProgressBannerState'] = $state;
    }

    if ($isTriggerEndpoint && is_array($state)) {
        echo "Reconcile [$action]: " . (int)($state['processed_files'] ?? 0) . "/" . (int)($state['total_files'] ?? 0)
            . " (missing=" . (int)($state['missing_count'] ?? 0)
            . ", mismatched=" . (int)($state['mismatched_count'] ?? 0)
            . ", repaired=" . (int)($state['repaired_count'] ?? 0) . ")\n";
    }
    return;
}

// 2. Large initial/backlog import detection (>= 100 pending files or active import.state.php)
if (strlen($importer) > 0 && !$isChartAjax) {
    require_once ROOT_DIR . '/inc/importer_registry.php';
    if (isSupportedModernImporter($importer)) {
        $importStatePath = ROOT_DIR . DIRECTORY_SEPARATOR . 'import.state.php';
        $hasActiveImportState = is_file($importStatePath);
        $now = time();
        $lastImportRun = isset($_SESSION['LastImportRun']) ? (int)$_SESSION['LastImportRun'] : ($now - 10);

        if ($hasActiveImportState || $lastImportRun < $now - 5 || $isTriggerEndpoint) {
            require_once ROOT_DIR . '/inc/reconcile.php';

            // Instant first-load progress card (< 0.1s) on large initial imports
            if ($canRenderHtmlProgress && !$hasActiveImportState) {
                $bootImport = bootstrapBacklogImportStateIfNeeded($importer, $con, $params);
                if (is_array($bootImport)) {
                    require_once ROOT_DIR . '/inc/progress_view.php';
                    if (function_exists('fastcgi_finish_request')) {
                        if (session_status() === PHP_SESSION_ACTIVE) {
                            session_write_close();
                        }
                        renderProgressPage($bootImport, $params, $colors ?? array(), false, 4);
                        @fastcgi_finish_request();
                        runChunkedBacklogImportIfNeeded($importer, $con, $params, false);
                        exit;
                    }
                    renderProgressPage($bootImport, $params, $colors ?? array(), false, 1);
                    exit;
                }
            }

            if ($canRenderHtmlProgress && $hasActiveImportState && function_exists('fastcgi_finish_request')) {
                $curImport = readGuardedJsonState(ZONPHP_IMPORT_STATE_FILE);
                if (is_array($curImport) && in_array($curImport['status'] ?? '', array('queued', 'running'), true)) {
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_write_close();
                    }
                    require_once ROOT_DIR . '/inc/progress_view.php';
                    renderProgressPage($curImport, $params, $colors ?? array(), false, 4);
                    @fastcgi_finish_request();
                    runChunkedBacklogImportIfNeeded($importer, $con, $params, false);
                    exit;
                }
            }

            if ($hasActiveImportState && !$isCli && session_status() === PHP_SESSION_ACTIVE) {
                session_write_close();
            }

            $backlog = runChunkedBacklogImportIfNeeded($importer, $con, $params, $isCli);
            if (in_array($backlog['action'], array('in_progress', 'busy', 'completed'), true) && is_array($backlog['state'])) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['LastImportRun'] = time();
                }
                if ($canRenderHtmlProgress) {
                    require_once ROOT_DIR . '/inc/progress_view.php';
                    renderProgressPage($backlog['state'], $params, $colors ?? array(), $backlog['action'] === 'completed');
                    exit;
                }
                if ($isTriggerEndpoint) {
                    $st = $backlog['state'];
                    echo "Import [" . $backlog['action'] . "]: " . (int)($st['processed_files'] ?? 0) . "/" . (int)($st['total_files'] ?? 0) . "\n";
                }
                return;
            }
        }
    }
}

// 3. Normal incremental import + Layer 1 sliding lookback window (throttled to 5s per session)
$now = time();
if (!isset($_SESSION['LastImportRun'])) {
    $_SESSION['LastImportRun'] = $now - 10;
}
$lastImportRun = $_SESSION['LastImportRun'];
if ($lastImportRun < $now - 5) {
    if ($debugmode) error_log("DO IMPORTING --> ");
    // check file is not "" and run only all 5s (prevent multi load on index page)
    if (strlen($importer) > 0) {
        $_SESSION['LastImportRun'] = time();
        $importerFile = ROOT_DIR . "/importer/" . $importer . ".php";
        // check that file exists under /importer folder
        if (file_exists($importerFile)) {
            include_once $importerFile;
        }
        // Layer 1: automatically import late-arriving missing CSV files in the lookback window
        require_once ROOT_DIR . '/inc/importer_registry.php';
        if (isSupportedModernImporter($importer)) {
            runModernImporterLookback($importer, $con, $params);
        }
        $_SESSION['LastImportRun'] = time();
    }
} else {
    if ($debugmode) error_log("importer skipped --> " . ($lastImportRun < $now - 5) . " -> " . $lastImportRun . " < " . $now . " - 5");
}
