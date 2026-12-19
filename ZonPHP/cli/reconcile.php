<?php
/**
 * Owner-only CLI runner for ZonPHP reconcile.
 * Strictly enforces PHP_SAPI === 'cli' (returns 403 Forbidden if invoked via web server).
 *
 * Usage:
 *   php ZonPHP/cli/reconcile.php
 *   php ZonPHP/cli/reconcile.php --missing-only --dry-run
 *   php ZonPHP/cli/reconcile.php --full-verify --start-date=2023-01-01 --apply
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

define('ROOT_DIR', realpath(dirname(__DIR__)));
if (ROOT_DIR === false) {
    fwrite(STDERR, "ERROR: Cannot resolve ZonPHP ROOT_DIR.\n");
    exit(1);
}
if (!defined('HTML_PATH')) {
    define('HTML_PATH', '/');
}
if (!defined('NODATE')) {
    define('NODATE', '2000-01-01');
}

$debugmode = false;
$_SESSION = array();

require_once ROOT_DIR . '/inc/version_info.php';
require_once ROOT_DIR . '/inc/common.php';
require_once ROOT_DIR . '/inc/load_parameters.php';

// Load parameters without web redirects
$iniString = readParameterFile();
$params = parse_ini_string($iniString, true);
if (!is_array($params)) {
    fwrite(STDERR, "ERROR: Cannot parse parameters.php / parameters_dev.php.\n");
    exit(1);
}
vadidateParams($params);
if (!defined('TABLE_PREFIX')) {
    define('TABLE_PREFIX', $params['database']['tablePrefix']);
}
if (!defined('PLANT_NAMES')) {
    define('PLANT_NAMES', $params['PLANT_NAMES']);
}
date_default_timezone_set('UTC');

require_once ROOT_DIR . '/inc/reconcile.php';

// Parse CLI arguments
$longOpts = array(
    'start-date:',
    'end-date:',
    'plants:',
    'missing-only',
    'full-verify',
    'dry-run',
    'apply',
    'force-reimport',
    'help',
);
$opts = getopt('h', $longOpts);

if (isset($opts['h']) || isset($opts['help'])) {
    echo "ZonPHP Reconcile CLI\n";
    echo "Usage: php ZonPHP/cli/reconcile.php [options]\n\n";
    echo "If no mode/range flags are passed and ZonPHP/reconcile.job.php exists, that job file is executed.\n";
    echo "Options:\n";
    echo "  --missing-only           Only import days missing in DB (default when using CLI flags)\n";
    echo "  --full-verify            Compare every CSV against DB to fix partial/corrected days\n";
    echo "  --dry-run                Preview findings without modifying the DB (default when using CLI flags)\n";
    echo "  --apply                  Apply repairs to the database\n";
    echo "  --force-reimport         Force re-import every day in range (with --full-verify)\n";
    echo "  --start-date=YYYY-MM-DD  Optional lower date bound\n";
    echo "  --end-date=YYYY-MM-DD    Optional upper date bound\n";
    echo "  --plants=P1,P2           Optional comma-separated plant filter\n";
    echo "  -h, --help               Show this help\n";
    exit(0);
}

$hasCliFlags = false;
foreach (array('start-date', 'end-date', 'plants', 'missing-only', 'full-verify', 'dry-run', 'apply', 'force-reimport') as $k) {
    if (array_key_exists($k, $opts)) {
        $hasCliFlags = true;
        break;
    }
}

$jobPath = getZonphpRootFilePath(ZONPHP_RECONCILE_JOB_FILE);
$cliOverrideConfig = null;

if ($hasCliFlags) {
    $startDate = null;
    if (isset($opts['start-date'])) {
        $startDate = validateIsoDateStrict(trim((string)$opts['start-date']));
        if ($startDate === null) {
            fwrite(STDERR, "ERROR: Invalid --start-date (expected YYYY-MM-DD).\n");
            exit(1);
        }
    }
    $endDate = null;
    if (isset($opts['end-date'])) {
        $endDate = validateIsoDateStrict(trim((string)$opts['end-date']));
        if ($endDate === null) {
            fwrite(STDERR, "ERROR: Invalid --end-date (expected YYYY-MM-DD).\n");
            exit(1);
        }
    }
    if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
        fwrite(STDERR, "ERROR: --start-date cannot be after --end-date.\n");
        exit(1);
    }

    $configuredPlants = array_values(array_keys($params['PLANTS']));
    $selectedPlants = $configuredPlants;
    if (isset($opts['plants'])) {
        $requested = preg_split('/\s*,\s*/', trim((string)$opts['plants']));
        $selectedPlants = array();
        foreach ($requested as $p) {
            if ($p === '') {
                continue;
            }
            if (!in_array($p, $configuredPlants, true)) {
                fwrite(STDERR, "ERROR: Unknown plant '$p'. Configured: " . implode(', ', $configuredPlants) . "\n");
                exit(1);
            }
            $selectedPlants[] = $p;
        }
        if (count($selectedPlants) === 0) {
            fwrite(STDERR, "ERROR: No valid plants specified.\n");
            exit(1);
        }
    }

    $missingOnly = !isset($opts['full-verify']);
    if (isset($opts['missing-only'])) {
        $missingOnly = true;
    }
    $dryRun = !isset($opts['apply']);
    if (isset($opts['dry-run'])) {
        $dryRun = true;
    }
    $forceReimport = isset($opts['force-reimport']);

    $cliOverrideConfig = array(
        'start_date'          => $startDate,
        'end_date'            => $endDate,
        'plants'              => $selectedPlants,
        'missing_days_only'   => $missingOnly,
        'dry_run'             => $dryRun,
        'force_reimport'      => $forceReimport,
        'max_seconds_per_run' => 0,
        'show_progress_page'  => false,
    );
} elseif (!is_file($jobPath)) {
    fwrite(STDERR, "No reconcile.job.php found and no CLI options given. Run with --help for usage.\n");
    exit(1);
}

mysqli_report(MYSQLI_REPORT_OFF);
$con = mysqli_connect(
    $params['database']['host'],
    $params['database']['username'],
    $params['database']['password'],
    $params['database']['database']
);
if (!$con) {
    fwrite(STDERR, "ERROR: Cannot connect to database.\n");
    exit(1);
}

$t0 = microtime(true);
$result = runReconcileStep($con, $params, true, $cliOverrideConfig);
$elapsed = round(microtime(true) - $t0, 2);
mysqli_close($con);

if ($result['action'] === 'busy') {
    fwrite(STDERR, "BUSY: Another reconcile or import is currently running.\n");
    exit(2);
}
if ($result['action'] === 'error') {
    fwrite(STDERR, "ERROR: " . $result['error'] . "\n");
    exit(1);
}

$st = $result['state'] ?? array();
echo sprintf(
    "Reconcile %s in %.2fs | scanned=%d matched=%d missing=%d mismatched=%d repaired=%d empty=%d errors=%d\n",
    strtoupper((string)$result['action']),
    $elapsed,
    (int)($st['processed_files'] ?? 0),
    (int)($st['matched_count'] ?? 0),
    (int)($st['missing_count'] ?? 0),
    (int)($st['mismatched_count'] ?? 0),
    (int)($st['repaired_count'] ?? 0),
    (int)($st['empty_count'] ?? 0),
    (int)($st['error_count'] ?? 0)
);
exit(0);
