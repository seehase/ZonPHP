<?php
/**
 * Stateless-DB, file-triggered chunked reconcile engine (reconcile.job.php)
 * and chunked large-backlog importer (import.state.php).
 *
 * Security & reliability guarantees:
 * - Zero additional database tables.
 * - All reconcile files use .php with `<?php http_response_code(403); exit; ?>` on line 1.
 * - Deadlock-free OS flock() + MySQL GET_LOCK() (both auto-release on SIGKILL/timeout).
 * - Continuous atomic checkpointing (~3s / 10 files) for automatic timeout recovery.
 * - Strictly file-driven / additive: DB days without a CSV on disk are never touched.
 */

require_once __DIR__ . '/importer_registry.php';

const ZONPHP_PHP_GUARD = "<?php http_response_code(403); exit; ?>\n";
const ZONPHP_RECONCILE_JOB_FILE = 'reconcile.job.php';
const ZONPHP_RECONCILE_DONE_FILE = 'reconcile.done.php';
const ZONPHP_RECONCILE_STATE_FILE = 'reconcile.state.php';
const ZONPHP_RECONCILE_LOG_FILE = 'reconcile.log.php';
const ZONPHP_RECONCILE_LOCK_FILE = 'reconcile.lock.php';
const ZONPHP_IMPORT_STATE_FILE = 'import.state.php';
const ZONPHP_LARGE_IMPORT_THRESHOLD = 100;
const ZONPHP_RECONCILE_MAX_JOB_BYTES = 65536;
const ZONPHP_KWH_TOLERANCE = 0.005;

function getZonphpRootFilePath(string $filename): string
{
    return ROOT_DIR . DIRECTORY_SEPARATOR . basename($filename);
}

/**
 * Validate that a file path stays strictly within ROOT_DIR and is not a symlink.
 */
function isSafeRootFile(string $path): bool
{
    $baseRoot = realpath(ROOT_DIR);
    if ($baseRoot === false) {
        return false;
    }
    if (is_link($path)) {
        return false;
    }
    if (file_exists($path)) {
        $real = realpath($path);
        return $real !== false && strpos($real, $baseRoot . DIRECTORY_SEPARATOR) === 0;
    }
    $dir = realpath(dirname($path));
    return $dir !== false && $dir === $baseRoot;
}

/**
 * Acquire both OS-kernel flock() and MySQL session GET_LOCK() (auto-released on crash/SIGKILL).
 *
 * @return array{fp: resource, dbLockName: string}|null
 */
function acquireZonphpJobLock($con, array $params): ?array
{
    $lockPath = getZonphpRootFilePath(ZONPHP_RECONCILE_LOCK_FILE);
    if (!isSafeRootFile($lockPath)) {
        return null;
    }

    if (!file_exists($lockPath)) {
        if (!is_writable(ROOT_DIR)) {
            error_log("ZonPHP reconcile: ROOT_DIR is not writable, cannot create lock file");
            return null;
        }
        @file_put_contents($lockPath, ZONPHP_PHP_GUARD, LOCK_EX);
    }

    $fp = @fopen($lockPath, 'c+');
    if ($fp === false) {
        return null;
    }

    if (!@flock($fp, LOCK_EX | LOCK_NB)) {
        @fclose($fp);
        return null;
    }

    // Ensure PHP 403 guard is present on line 1 of lock file
    $stat = fstat($fp);
    if (is_array($stat) && (int)$stat['size'] === 0) {
        fwrite($fp, ZONPHP_PHP_GUARD);
        fflush($fp);
    }

    $dbName = isset($params['database']['database']) ? (string)$params['database']['database'] : 'zonphp';
    $dbLockName = 'zonphp_reconcile_' . md5($dbName . '|' . TABLE_PREFIX);

    $stmt = mysqli_prepare($con, "SELECT GET_LOCK(?, 0) AS locked");
    if ($stmt === false) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        return null;
    }
    mysqli_stmt_bind_param($stmt, "s", $dbLockName);
    $acquiredDb = false;
    if (mysqli_stmt_execute($stmt)) {
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            $row = mysqli_fetch_assoc($res);
            if ($row !== null && (int)$row['locked'] === 1) {
                $acquiredDb = true;
            }
        }
    }
    mysqli_stmt_close($stmt);

    if (!$acquiredDb) {
        @flock($fp, LOCK_UN);
        @fclose($fp);
        return null;
    }

    return array('fp' => $fp, 'dbLockName' => $dbLockName);
}

/**
 * Release both MySQL GET_LOCK() and OS flock().
 */
function releaseZonphpJobLock($con, ?array $lock): void
{
    if ($lock === null) {
        return;
    }
    if ($con && !empty($lock['dbLockName'])) {
        $stmt = @mysqli_prepare($con, "SELECT RELEASE_LOCK(?)");
        if ($stmt !== false) {
            $name = (string)$lock['dbLockName'];
            mysqli_stmt_bind_param($stmt, "s", $name);
            @mysqli_stmt_execute($stmt);
            @mysqli_stmt_close($stmt);
        }
    }
    if (isset($lock['fp']) && is_resource($lock['fp'])) {
        @flock($lock['fp'], LOCK_UN);
        @fclose($lock['fp']);
    }
}

/**
 * Atomically write a 403-guarded JSON state file (temp write + rename).
 */
function saveGuardedJsonState(string $filename, array $state): bool
{
    $targetPath = getZonphpRootFilePath($filename);
    if (!isSafeRootFile($targetPath) || !is_writable(ROOT_DIR)) {
        return false;
    }
    $state['updated_at'] = time();
    $json = json_encode($state, JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        return false;
    }
    $tmpPath = $targetPath . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    $payload = ZONPHP_PHP_GUARD . $json . "\n";
    if (@file_put_contents($tmpPath, $payload, LOCK_EX) === false) {
        @unlink($tmpPath);
        return false;
    }
    if (!@rename($tmpPath, $targetPath)) {
        @unlink($tmpPath);
        return false;
    }
    return true;
}

/**
 * Read a 403-guarded JSON state file.
 */
function readGuardedJsonState(string $filename): ?array
{
    $path = getZonphpRootFilePath($filename);
    if (!is_file($path) || !isSafeRootFile($path) || !is_readable($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if ($raw === false || $raw === '') {
        return null;
    }
    $lines = preg_split('/\r\n|\n|\r/', $raw, 2);
    if (!is_array($lines) || count($lines) < 2) {
        return null;
    }
    $decoded = json_decode(trim($lines[1]), true);
    return is_array($decoded) ? $decoded : null;
}

function deleteGuardedStateFile(string $filename): void
{
    $path = getZonphpRootFilePath($filename);
    if (is_file($path) && isSafeRootFile($path)) {
        @unlink($path);
    }
}

/**
 * Append one or more plain-text lines to the 403-guarded reconcile.log.php.
 * Never logs absolute server paths, DB credentials, or raw SQL errors.
 */
function appendReconcileLog(array $lines): void
{
    if (count($lines) === 0) {
        return;
    }
    $logPath = getZonphpRootFilePath(ZONPHP_RECONCILE_LOG_FILE);
    if (!isSafeRootFile($logPath) || !is_writable(ROOT_DIR)) {
        return;
    }
    $needsGuard = !file_exists($logPath) || @filesize($logPath) === 0;
    $out = $needsGuard ? ZONPHP_PHP_GUARD : '';
    $ts = gmdate('Y-m-d H:i:s') . ' UTC';
    foreach ($lines as $line) {
        $cleanLine = str_replace(array("\r", "\n"), ' ', (string)$line);
        $out .= "[$ts] $cleanLine\n";
    }
    @file_put_contents($logPath, $out, FILE_APPEND | LOCK_EX);
}

/**
 * Parse and strictly validate reconcile.job.php configuration.
 *
 * @return array{ok: bool, error: string, config: array<string, mixed>, hash: string}
 */
function parseReconcileJobFile(string $jobPath, array $params, bool $isCli = false): array
{
    if (!is_file($jobPath) || !isSafeRootFile($jobPath) || !is_readable($jobPath)) {
        return array('ok' => false, 'error' => 'Job file unreadable or invalid', 'config' => array(), 'hash' => '');
    }
    $size = @filesize($jobPath);
    if ($size === false || $size > ZONPHP_RECONCILE_MAX_JOB_BYTES) {
        return array('ok' => false, 'error' => 'Job file exceeds maximum size (64 KB)', 'config' => array(), 'hash' => '');
    }
    $raw = @file_get_contents($jobPath);
    if ($raw === false) {
        return array('ok' => false, 'error' => 'Cannot read job file', 'config' => array(), 'hash' => '');
    }
    $hash = hash('sha256', $raw);

    // Strip UTF-8 BOM and optional PHP 403 guard line(s)
    if (substr($raw, 0, 3) === "\xEF\xBB\xBF") {
        $raw = substr($raw, 3);
    }
    $rawLines = preg_split('/\r\n|\n|\r/', $raw);
    $iniLines = array();
    if (is_array($rawLines)) {
        foreach ($rawLines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '<?php') === 0 || strpos($trimmed, '?>') === 0) {
                continue;
            }
            if ($trimmed[0] === '#' || $trimmed[0] === ';') {
                continue;
            }
            $iniLines[] = $trimmed;
        }
    }

    $parsed = array();
    if (count($iniLines) > 0) {
        $iniParsed = @parse_ini_string(implode("\n", $iniLines), false, INI_SCANNER_TYPED);
        if (!is_array($iniParsed)) {
            return array('ok' => false, 'error' => 'Invalid INI syntax in reconcile.job.php', 'config' => array(), 'hash' => $hash);
        }
        $parsed = $iniParsed;
    }

    $allowedKeys = array(
        'start_date',
        'end_date',
        'plants',
        'missing_days_only',
        'dry_run',
        'force_reimport',
        'max_seconds_per_run',
        'show_progress_page',
    );
    foreach (array_keys($parsed) as $key) {
        if (!in_array((string)$key, $allowedKeys, true)) {
            return array('ok' => false, 'error' => "Unknown option in reconcile.job.php: " . preg_replace('/[^A-Za-z0-9_]/', '', (string)$key), 'config' => array(), 'hash' => $hash);
        }
    }

    $startDate = null;
    if (isset($parsed['start_date']) && trim((string)$parsed['start_date']) !== '') {
        $startDate = validateIsoDateStrict(trim((string)$parsed['start_date']));
        if ($startDate === null) {
            return array('ok' => false, 'error' => 'Invalid start_date (expected YYYY-MM-DD)', 'config' => array(), 'hash' => $hash);
        }
    }

    $endDate = null;
    if (isset($parsed['end_date']) && trim((string)$parsed['end_date']) !== '') {
        $endDate = validateIsoDateStrict(trim((string)$parsed['end_date']));
        if ($endDate === null) {
            return array('ok' => false, 'error' => 'Invalid end_date (expected YYYY-MM-DD)', 'config' => array(), 'hash' => $hash);
        }
    }

    if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
        return array('ok' => false, 'error' => 'start_date cannot be after end_date', 'config' => array(), 'hash' => $hash);
    }

    $configuredPlants = array_values(array_keys($params['PLANTS'] ?? array()));
    $selectedPlants = $configuredPlants;
    if (isset($parsed['plants']) && trim((string)$parsed['plants']) !== '') {
        $requested = preg_split('/\s*,\s*/', trim((string)$parsed['plants']));
        $validated = array();
        foreach ($requested as $p) {
            if ($p === '') {
                continue;
            }
            if (!in_array($p, $configuredPlants, true)) {
                return array('ok' => false, 'error' => 'Unknown plant in reconcile.job.php', 'config' => array(), 'hash' => $hash);
            }
            $validated[] = $p;
        }
        if (count($validated) === 0) {
            return array('ok' => false, 'error' => 'No valid plants specified', 'config' => array(), 'hash' => $hash);
        }
        $selectedPlants = array_values(array_unique($validated));
    }

    $missingOnly = parseStrictBoolOption($parsed, 'missing_days_only', true);
    $dryRun = parseStrictBoolOption($parsed, 'dry_run', false);
    $forceReimport = parseStrictBoolOption($parsed, 'force_reimport', false);
    $showProgressPage = parseStrictBoolOption($parsed, 'show_progress_page', true);

    $maxSeconds = 20;
    if (isset($parsed['max_seconds_per_run']) && is_numeric($parsed['max_seconds_per_run'])) {
        $maxSeconds = (int)$parsed['max_seconds_per_run'];
    }
    if ($isCli) {
        $maxSeconds = 0; // unlimited in CLI
    } else {
        $maxSeconds = max(5, min(300, $maxSeconds));
    }

    return array(
        'ok'     => true,
        'error'  => '',
        'hash'   => $hash,
        'config' => array(
            'start_date'          => $startDate,
            'end_date'            => $endDate,
            'plants'              => $selectedPlants,
            'missing_days_only'   => $missingOnly,
            'dry_run'             => $dryRun,
            'force_reimport'      => $forceReimport,
            'max_seconds_per_run' => $maxSeconds,
            'show_progress_page'  => $showProgressPage,
        ),
    );
}

function validateIsoDateStrict(string $dateStr): ?string
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateStr, new DateTimeZone('UTC'));
    if ($dt === false) {
        return null;
    }
    $errors = DateTimeImmutable::getLastErrors();
    if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
        return null;
    }
    return ($dt->format('Y-m-d') === $dateStr) ? $dateStr : null;
}

function parseStrictBoolOption(array $parsed, string $key, bool $default): bool
{
    if (!array_key_exists($key, $parsed)) {
        return $default;
    }
    $val = $parsed[$key];
    if (is_bool($val)) {
        return $val;
    }
    if (is_int($val)) {
        return $val !== 0;
    }
    $lower = strtolower(trim((string)$val));
    if (in_array($lower, array('1', 'true', 'yes', 'on'), true)) {
        return true;
    }
    if (in_array($lower, array('0', 'false', 'no', 'off', ''), true)) {
        return false;
    }
    return $default;
}

/**
 * Compute effective chunk time budget (seconds), safely leaving headroom below PHP's
 * original max_execution_time / web-server FastCGI idle timeout (commonly 30s).
 * Returns 0 for unlimited (CLI).
 */
function computeEffectiveChunkBudget(int $requestedSeconds, bool $isCli): int
{
    if ($isCli || $requestedSeconds <= 0) {
        @set_time_limit(0);
        return 0;
    }
    @ignore_user_abort(true);
    // Read original PHP limit BEFORE modifying it — web-server FastCGI idle timeouts
    // typically match php.ini's max_execution_time (e.g., 30s on MAMP & shared hosts).
    $originalPhpLimit = (int)ini_get('max_execution_time');
    if ($originalPhpLimit > 0) {
        $margin = ($originalPhpLimit <= 60) ? 10 : 15;
        $safeCap = max(5, $originalPhpLimit - $margin);
        $effective = min($requestedSeconds, $safeCap);
        return $effective;
    }
    @set_time_limit($requestedSeconds + 15);
    return $requestedSeconds;
}

/**
 * Load batched _dag day summaries ['YYYY-MM-DD' => ['count' => int, 'max_kwh' => float]]
 * for a plant and inclusive local date range [fromDate .. toDate].
 *
 * @return array<string, array{count: int, max_kwh: float}>
 */
function loadDagDaySummariesForRange(
    string $plantName,
    string $fromDate,
    string $toDate,
    $con,
    bool $useUtc,
    string $timeZone
): array {
    $dagTable = TABLE_PREFIX . "_dag";
    $summaries = array();

    if (!$useUtc) {
        $startStr = $fromDate . ' 00:00:00';
        $endStr = (new DateTimeImmutable($toDate . ' 00:00:00', new DateTimeZone('UTC')))
            ->modify('+1 day')
            ->format('Y-m-d H:i:s');
        $sql = "SELECT DATE(Datum_Dag) AS day_date, COUNT(*) AS row_cnt, MAX(kWh_Dag) AS max_kwh"
            . " FROM $dagTable"
            . " WHERE Naam = ? AND Datum_Dag >= ? AND Datum_Dag < ?"
            . " GROUP BY DATE(Datum_Dag)";
        $stmt = mysqli_prepare($con, $sql);
        if ($stmt === false) {
            error_log("loadDagDaySummariesForRange prepare failed: " . mysqli_error($con));
            return array();
        }
        mysqli_stmt_bind_param($stmt, "sss", $plantName, $startStr, $endStr);
        if (mysqli_stmt_execute($stmt)) {
            $res = mysqli_stmt_get_result($stmt);
            if ($res) {
                while ($row = mysqli_fetch_assoc($res)) {
                    $d = (string)$row['day_date'];
                    $summaries[$d] = array(
                        'count'   => (int)$row['row_cnt'],
                        'max_kwh' => (float)$row['max_kwh'],
                    );
                }
            }
        }
        mysqli_stmt_close($stmt);
        return $summaries;
    }

    // UTC mode: convert each row's UTC Datum_Dag into local calendar date in PHP for exact DST handling
    $tzLocal = new DateTimeZone(isValidTimezoneId($timeZone) ? $timeZone : 'UTC');
    $tzUtc = new DateTimeZone('UTC');
    $startBounds = getLocalDayDbBounds($fromDate, true, $timeZone);
    $endBounds = getLocalDayDbBounds($toDate, true, $timeZone);

    $sql = "SELECT Datum_Dag, kWh_Dag FROM $dagTable WHERE Naam = ? AND Datum_Dag >= ? AND Datum_Dag < ?";
    $stmt = mysqli_prepare($con, $sql);
    if ($stmt === false) {
        error_log("loadDagDaySummariesForRange(UTC) prepare failed: " . mysqli_error($con));
        return array();
    }
    mysqli_stmt_bind_param($stmt, "sss", $plantName, $startBounds['start'], $endBounds['end']);
    if (mysqli_stmt_execute($stmt)) {
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', (string)$row['Datum_Dag'], $tzUtc);
                if ($dt === false) {
                    continue;
                }
                $localDay = $dt->setTimezone($tzLocal)->format('Y-m-d');
                $kwh = (float)$row['kWh_Dag'];
                if (!isset($summaries[$localDay])) {
                    $summaries[$localDay] = array('count' => 1, 'max_kwh' => $kwh);
                } else {
                    $summaries[$localDay]['count']++;
                    if ($kwh > $summaries[$localDay]['max_kwh']) {
                        $summaries[$localDay]['max_kwh'] = $kwh;
                    }
                }
            }
        }
    }
    mysqli_stmt_close($stmt);
    return $summaries;
}

/**
 * Build the ordered work list of files to check for reconcile.
 *
 * @return array<int, array{folder: string, date: string, filename: string, path: string, plants: array<int, array{name: string, index: int}>}>
 */
function buildReconcileFileList(string $importer, array $params, array $config): array
{
    $workList = array();
    $fromDate = $config['start_date'];
    $toDate = $config['end_date'];
    $selectedPlants = $config['plants'];

    if ($importer === 'sunny_explorer_multi') {
        $allPlantNames = array_values(array_keys($params['PLANTS']));
        $targets = array();
        foreach ($allPlantNames as $idx => $pName) {
            if (in_array($pName, $selectedPlants, true)) {
                $targets[] = array('name' => $pName, 'index' => $idx);
            }
        }
        foreach ($params['PLANTS'] as $folderName => $folderPlant) {
            $spec = getImporterFileSpec($importer, $folderPlant);
            $files = scanPlantImportFiles((string)$folderName, $spec['prefix'], $spec['datePattern'], $spec['extension'], $fromDate, $toDate);
            foreach ($files as $file) {
                $workList[] = array(
                    'folder'   => (string)$folderName,
                    'date'     => $file['date'],
                    'filename' => $file['filename'],
                    'path'     => $file['path'],
                    'plants'   => $targets,
                );
            }
        }
        return $workList;
    }

    foreach ($selectedPlants as $plantName) {
        if (!isset($params['PLANTS'][$plantName])) {
            continue;
        }
        $plant = $params['PLANTS'][$plantName];
        $spec = getImporterFileSpec($importer, $plant);
        $files = scanPlantImportFiles((string)$plantName, $spec['prefix'], $spec['datePattern'], $spec['extension'], $fromDate, $toDate);
        foreach ($files as $file) {
            $workList[] = array(
                'folder'   => (string)$plantName,
                'date'     => $file['date'],
                'filename' => $file['filename'],
                'path'     => $file['path'],
                'plants'   => array(array('name' => (string)$plantName, 'index' => 0)),
            );
        }
    }

    return $workList;
}

/**
 * Fast bootstrap (< 0.1s) for first web load so the progress dialog can render immediately
 * before the first potentially long chunk runs.
 *
 * @return array<string, mixed>|null Initial state if bootstrapped, null if already initialized or invalid
 */
function bootstrapReconcileStateIfNeeded(array $params): ?array
{
    $jobPath = getZonphpRootFilePath(ZONPHP_RECONCILE_JOB_FILE);
    if (!is_file($jobPath) || !is_writable(ROOT_DIR) || !is_writable($jobPath)) {
        return null;
    }

    $parsedJob = parseReconcileJobFile($jobPath, $params, false);
    if (!$parsedJob['ok'] || empty($parsedJob['config']['show_progress_page'])) {
        return null;
    }

    $importer = clean((string)($params['importer'] ?? ''));
    if (!isSupportedModernImporter($importer)) {
        return null;
    }

    $jobHash = $parsedJob['hash'];
    $existingState = readGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE);
    if (is_array($existingState)
        && ($existingState['job_hash'] ?? '') === $jobHash
        && in_array($existingState['status'] ?? '', array('queued', 'running'), true)
    ) {
        return null; // Already initialized — proceed to execute chunk
    }

    $config = $parsedJob['config'];
    $workList = buildReconcileFileList($importer, $params, $config);
    $state = array(
        'kind'              => 'reconcile',
        'status'            => 'queued',
        'log_started'       => false,
        'job_hash'          => $jobHash,
        'dry_run'           => (bool)$config['dry_run'],
        'missing_days_only' => (bool)$config['missing_days_only'],
        'force_reimport'    => (bool)$config['force_reimport'],
        'total_files'       => count($workList),
        'processed_files'   => 0,
        'matched_count'     => 0,
        'missing_count'     => 0,
        'mismatched_count'  => 0,
        'repaired_count'    => 0,
        'empty_count'       => 0,
        'error_count'       => 0,
        'current_plant'     => $config['plants'][0] ?? '',
        'current_date'      => $workList[0]['date'] ?? '',
        'cursor_folder'     => '',
        'cursor_date'       => '',
        'started_at'        => time(),
        'updated_at'        => time(),
    );

    if (!saveGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE, $state)) {
        return null;
    }
    return $state;
}

/**
 * Fast bootstrap for large initial/backlog imports (>= 100 pending files) so the progress
 * dialog renders immediately on the first visit.
 */
function bootstrapBacklogImportStateIfNeeded(string $importer, $con, array $params): ?array
{
    if (!isSupportedModernImporter($importer) || !is_writable(ROOT_DIR)) {
        return null;
    }
    $existingState = readGuardedJsonState(ZONPHP_IMPORT_STATE_FILE);
    if (is_array($existingState) && in_array($existingState['status'] ?? '', array('queued', 'running'), true)) {
        return null;
    }

    $pending = collectPendingForwardFilesForImporter($importer, $con, $params);
    $total = count($pending);
    if ($total < ZONPHP_LARGE_IMPORT_THRESHOLD) {
        return null;
    }

    $state = array(
        'kind'            => 'import',
        'status'          => 'queued',
        'dry_run'         => false,
        'total_files'     => $total,
        'processed_files' => 0,
        'imported_count'  => 0,
        'empty_count'     => 0,
        'error_count'     => 0,
        'current_plant'   => $pending[0]['plants'][0]['name'] ?? '',
        'current_date'    => $pending[0]['date'] ?? '',
        'started_at'      => time(),
        'updated_at'      => time(),
    );

    if (!saveGuardedJsonState(ZONPHP_IMPORT_STATE_FILE, $state)) {
        return null;
    }
    return $state;
}

/**
 * Execute one time-bounded chunk (or full CLI pass) of reconcile.job.php.
 *
 * @return array{action: string, state: array<string, mixed>|null, show_progress_page: bool, error: string}
 *   action values: 'none' | 'busy' | 'in_progress' | 'completed' | 'error'
 */
function runReconcileStep($con, array $params, bool $isCli = false, ?array $cliOverrideConfig = null): array
{
    $jobPath = getZonphpRootFilePath(ZONPHP_RECONCILE_JOB_FILE);
    $hasJobFile = is_file($jobPath);

    if (!$hasJobFile && $cliOverrideConfig === null) {
        return array('action' => 'none', 'state' => null, 'show_progress_page' => false, 'error' => '');
    }

    // Fail-closed writability check when triggered by reconcile.job.php (prevents infinite loops)
    if ($hasJobFile && (!is_writable(ROOT_DIR) || !is_writable($jobPath))) {
        $msg = 'ZonPHP reconcile aborted (fail-closed): ZonPHP directory or reconcile.job.php is not writable by PHP.';
        error_log($msg);
        addDebugInfo($msg);
        return array('action' => 'error', 'state' => null, 'show_progress_page' => false, 'error' => $msg);
    }

    if ($cliOverrideConfig !== null) {
        $config = $cliOverrideConfig;
        $jobHash = 'cli_' . hash('sha256', (string)json_encode($config));
    } else {
        $parsedJob = parseReconcileJobFile($jobPath, $params, $isCli);
        if (!$parsedJob['ok']) {
            $err = $parsedJob['error'];
            error_log("ZonPHP reconcile config error: $err");
            appendReconcileLog(array("ERROR: $err — renaming reconcile.job.php to reconcile.done.php"));
            @rename($jobPath, getZonphpRootFilePath(ZONPHP_RECONCILE_DONE_FILE));
            deleteGuardedStateFile(ZONPHP_RECONCILE_STATE_FILE);
            return array('action' => 'error', 'state' => null, 'show_progress_page' => false, 'error' => $err);
        }
        $config = $parsedJob['config'];
        $jobHash = $parsedJob['hash'];
    }

    $showProgressPage = !$isCli && !empty($config['show_progress_page']);

    // Acquire non-blocking auto-releasing lock (OS flock + MySQL GET_LOCK)
    $lock = acquireZonphpJobLock($con, $params);
    if ($lock === null) {
        $existingState = readGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE);
        return array(
            'action'             => 'busy',
            'state'              => $existingState,
            'show_progress_page' => $showProgressPage,
            'error'              => '',
        );
    }

    $stateRef = null;
    $shutdownActive = true;
    register_shutdown_function(function () use (&$stateRef, &$shutdownActive) {
        if ($shutdownActive && is_array($stateRef) && ($stateRef['status'] ?? '') === 'running') {
            saveGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE, $stateRef);
        }
    });

    try {
        $importer = clean((string)($params['importer'] ?? ''));
        if (!isSupportedModernImporter($importer)) {
            $msg = "Importer '$importer' does not support reconcile (supported: sunny_explorer, sunny_explorer_multi, sunny_explorer_multi_cumulated, sunny_webbox_csv, sunny_webbox_csv_ta, import_json).";
            appendReconcileLog(array("ABORT: $msg"));
            if ($hasJobFile) {
                @rename($jobPath, getZonphpRootFilePath(ZONPHP_RECONCILE_DONE_FILE));
            }
            deleteGuardedStateFile(ZONPHP_RECONCILE_STATE_FILE);
            $shutdownActive = false;
            releaseZonphpJobLock($con, $lock);
            return array('action' => 'error', 'state' => null, 'show_progress_page' => false, 'error' => $msg);
        }

        $workList = buildReconcileFileList($importer, $params, $config);
        $totalFiles = count($workList);

        $existingState = readGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE);
        $isResume = is_array($existingState)
            && ($existingState['job_hash'] ?? '') === $jobHash
            && in_array($existingState['status'] ?? '', array('queued', 'running'), true);

        if ($isResume) {
            $state = $existingState;
            $state['status'] = 'running';
            $state['total_files'] = $totalFiles;
            if (empty($state['log_started'])) {
                $modeLabel = $config['missing_days_only'] ? 'missing_days_only' : 'full_verify';
                $dryLabel = $config['dry_run'] ? 'DRY-RUN' : 'APPLY';
                $rangeLabel = ($config['start_date'] ?? 'start') . ' .. ' . ($config['end_date'] ?? 'latest');
                appendReconcileLog(array(
                    "=== Reconcile START ($modeLabel, $dryLabel, range: $rangeLabel, files: $totalFiles) ===",
                ));
                $state['log_started'] = true;
                $state['started_at'] = time();
                saveGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE, $state);
            }
        } else {
            $state = array(
                'kind'              => 'reconcile',
                'status'            => 'running',
                'log_started'       => true,
                'job_hash'          => $jobHash,
                'dry_run'           => (bool)$config['dry_run'],
                'missing_days_only' => (bool)$config['missing_days_only'],
                'force_reimport'    => (bool)$config['force_reimport'],
                'total_files'       => $totalFiles,
                'processed_files'   => 0,
                'matched_count'     => 0,
                'missing_count'     => 0,
                'mismatched_count'  => 0,
                'repaired_count'    => 0,
                'empty_count'       => 0,
                'error_count'       => 0,
                'current_plant'     => $config['plants'][0] ?? '',
                'current_date'      => '',
                'cursor_folder'     => '',
                'cursor_date'       => '',
                'started_at'        => time(),
                'updated_at'        => time(),
            );
            $modeLabel = $config['missing_days_only'] ? 'missing_days_only' : 'full_verify';
            $dryLabel = $config['dry_run'] ? 'DRY-RUN' : 'APPLY';
            $rangeLabel = ($config['start_date'] ?? 'start') . ' .. ' . ($config['end_date'] ?? 'latest');
            appendReconcileLog(array(
                "=== Reconcile START ($modeLabel, $dryLabel, range: $rangeLabel, files: $totalFiles) ===",
            ));
            saveGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE, $state);
        }

        $stateRef = &$state;

        // Preload _maand dates per plant (1 fast indexed query per plant)
        $maandByPlant = array();
        foreach ($config['plants'] as $pName) {
            $maandByPlant[$pName] = getExistingMaandDatesForPlant($pName, $con, $config['start_date'], $config['end_date']);
        }

        $useUtc = !empty($params['importLocalDateAsUTC']);
        $timeZone = isset($params['timeZone']) ? (string)$params['timeZone'] : 'UTC';
        $budgetSeconds = computeEffectiveChunkBudget((int)$config['max_seconds_per_run'], $isCli);
        $requestStart = (!$isCli && isset($_SERVER['REQUEST_TIME_FLOAT'])) ? (float)$_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
        $chunkStart = $requestStart;
        $lastCheckpointTime = microtime(true);
        $filesSinceCheckpoint = 0;
        $dagSummaryCache = array(); // plant => ['loadedUntil' => 'YYYY-MM-DD', 'data' => [...]]

        // Find start index from cursor
        $startIndex = 0;
        if ($isResume && $state['cursor_date'] !== '') {
            $cursorFolder = (string)$state['cursor_folder'];
            $cursorDate = (string)$state['cursor_date'];
            for ($i = 0; $i < $totalFiles; $i++) {
                if ($workList[$i]['folder'] === $cursorFolder && $workList[$i]['date'] === $cursorDate) {
                    $startIndex = $i + 1;
                    break;
                }
            }
        }

        $pendingLogLines = array();
        $completed = true;

        for ($idx = $startIndex; $idx < $totalFiles; $idx++) {
            if ($budgetSeconds > 0 && (microtime(true) - $chunkStart) >= $budgetSeconds) {
                $completed = false;
                break;
            }

            $item = $workList[$idx];
            $date = $item['date'];
            $filename = $item['filename'];
            $filePath = $item['path'];
            $folder = $item['folder'];

            $state['current_plant'] = $item['plants'][0]['name'] ?? $folder;
            $state['current_date'] = $date;

            $sharedParseCache = array();
            $didWriteDb = false;

            foreach ($item['plants'] as $target) {
                $pName = $target['name'];
                $invIdx = (int)$target['index'];
                $plantCfg = $params['PLANTS'][$pName];
                $existsInMaand = isset($maandByPlant[$pName][$date]);

                if ($config['missing_days_only']) {
                    if ($existsInMaand) {
                        $state['matched_count']++;
                        continue;
                    }

                    // Missing day: parse & import
                    $parsed = parseImportFileForPlant($importer, $filePath, $pName, $plantCfg, $params, null, $invIdx, $sharedParseCache);
                    if ($parsed['status'] === 'error') {
                        $state['error_count']++;
                        $pendingLogLines[] = "ERROR ($pName $date $filename): " . $parsed['error'];
                        continue;
                    }
                    if ($parsed['status'] === 'empty' || $parsed['rowCount'] === 0) {
                        $state['empty_count']++;
                        continue;
                    }

                    $state['missing_count']++;
                    if ($config['dry_run']) {
                        $pendingLogLines[] = sprintf(
                            "DRY-RUN MISSING (%s %s %s): CSV has %d rows / %.3f kWh",
                            $pName, $date, $filename, $parsed['rowCount'], $parsed['finalKwh']
                        );
                    } else {
                        if (replaceDayData($pName, $date, $parsed['rows'], $con, $useUtc, $timeZone)) {
                            $state['repaired_count']++;
                            $maandByPlant[$pName][$date] = $parsed['finalKwh'];
                            $didWriteDb = true;
                            $pendingLogLines[] = sprintf(
                                "IMPORTED MISSING (%s %s %s): %d rows / %.3f kWh",
                                $pName, $date, $filename, $parsed['rowCount'], $parsed['finalKwh']
                            );
                        } else {
                            $state['error_count']++;
                            $pendingLogLines[] = "ERROR DB WRITE ($pName $date $filename)";
                        }
                    }
                    continue;
                }

                // Full verify mode (missing_days_only = false)
                $parsed = parseImportFileForPlant($importer, $filePath, $pName, $plantCfg, $params, null, $invIdx, $sharedParseCache);
                if ($parsed['status'] === 'error') {
                    $state['error_count']++;
                    $pendingLogLines[] = "ERROR ($pName $date $filename): " . $parsed['error'];
                    continue;
                }
                if ($parsed['status'] === 'empty' || $parsed['rowCount'] === 0) {
                    // Data preservation guarantee: NEVER delete existing DB rows on empty/corrupt CSV
                    $state['empty_count']++;
                    if ($existsInMaand) {
                        $pendingLogLines[] = "SKIP EMPTY CSV ($pName $date $filename): existing DB rows preserved";
                    }
                    continue;
                }

                // Lazily load batched _dag summary window (~90 days at a time)
                if (!isset($dagSummaryCache[$pName]) || $date > $dagSummaryCache[$pName]['loadedUntil']) {
                    $batchEndIdx = min($totalFiles - 1, $idx + 120);
                    $batchToDate = $date;
                    for ($j = $idx; $j <= $batchEndIdx; $j++) {
                        if ($workList[$j]['folder'] === $folder && $workList[$j]['date'] > $batchToDate) {
                            $batchToDate = $workList[$j]['date'];
                        }
                    }
                    $dagSummaryCache[$pName] = array(
                        'loadedUntil' => $batchToDate,
                        'data'        => loadDagDaySummariesForRange($pName, $date, $batchToDate, $con, $useUtc, $timeZone),
                    );
                }

                $dagDay = $dagSummaryCache[$pName]['data'][$date] ?? null;
                $dbRows = $dagDay !== null ? (int)$dagDay['count'] : 0;
                $dbDagKwh = $dagDay !== null ? (float)$dagDay['max_kwh'] : 0.0;
                $dbMaandKwh = $existsInMaand ? (float)$maandByPlant[$pName][$date] : null;

                $csvRows = (int)$parsed['rowCount'];
                $csvKwh = (float)$parsed['finalKwh'];

                $isMissing = (!$existsInMaand && $dbRows === 0);
                $isMismatch = !$isMissing && (
                    $dbRows !== $csvRows
                    || abs($dbDagKwh - $csvKwh) > ZONPHP_KWH_TOLERANCE
                    || $dbMaandKwh === null
                    || abs($dbMaandKwh - $csvKwh) > ZONPHP_KWH_TOLERANCE
                );

                if (!$isMissing && !$isMismatch && !$config['force_reimport']) {
                    $state['matched_count']++;
                    continue;
                }

                if ($isMissing) {
                    $state['missing_count']++;
                    $tag = 'MISSING';
                } elseif ($isMismatch) {
                    $state['mismatched_count']++;
                    $tag = 'MISMATCH';
                } else {
                    $tag = 'FORCE';
                }

                if ($config['dry_run']) {
                    $pendingLogLines[] = sprintf(
                        "DRY-RUN %s (%s %s %s): DB=%d rows/%.3f kWh (maand=%s) vs CSV=%d rows/%.3f kWh",
                        $tag,
                        $pName,
                        $date,
                        $filename,
                        $dbRows,
                        $dbDagKwh,
                        $dbMaandKwh === null ? 'none' : sprintf('%.3f', $dbMaandKwh),
                        $csvRows,
                        $csvKwh
                    );
                } else {
                    if (replaceDayData($pName, $date, $parsed['rows'], $con, $useUtc, $timeZone)) {
                        $state['repaired_count']++;
                        $maandByPlant[$pName][$date] = $csvKwh;
                        $didWriteDb = true;
                        $pendingLogLines[] = sprintf(
                            "REPAIRED %s (%s %s %s): DB was %d rows/%.3f kWh -> CSV %d rows/%.3f kWh",
                            $tag,
                            $pName,
                            $date,
                            $filename,
                            $dbRows,
                            $dbDagKwh,
                            $csvRows,
                            $csvKwh
                        );
                    } else {
                        $state['error_count']++;
                        $pendingLogLines[] = "ERROR DB WRITE ($pName $date $filename)";
                    }
                }
            }

            $state['processed_files'] = $idx + 1;
            $state['cursor_folder'] = $folder;
            $state['cursor_date'] = $date;
            $filesSinceCheckpoint++;

            $now = microtime(true);
            if ($didWriteDb || $filesSinceCheckpoint >= 10 || ($now - $lastCheckpointTime) >= 2.0) {
                if (count($pendingLogLines) > 0) {
                    appendReconcileLog($pendingLogLines);
                    $pendingLogLines = array();
                }
                saveGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE, $state);
                $lastCheckpointTime = $now;
                $filesSinceCheckpoint = 0;
            }
        }

        if (count($pendingLogLines) > 0) {
            appendReconcileLog($pendingLogLines);
            $pendingLogLines = array();
        }

        if ($completed) {
            $elapsed = max(1, time() - (int)$state['started_at']);
            $state['status'] = 'completed';
            $state['finished_at'] = time();
            appendReconcileLog(array(
                sprintf(
                    "=== Reconcile COMPLETE in %ds: scanned=%d matched=%d missing=%d mismatched=%d repaired=%d empty=%d errors=%d ===",
                    $elapsed,
                    (int)$state['processed_files'],
                    (int)$state['matched_count'],
                    (int)$state['missing_count'],
                    (int)$state['mismatched_count'],
                    (int)$state['repaired_count'],
                    (int)$state['empty_count'],
                    (int)$state['error_count']
                ),
            ));
            deleteGuardedStateFile(ZONPHP_RECONCILE_STATE_FILE);
            if ($hasJobFile) {
                @rename($jobPath, getZonphpRootFilePath(ZONPHP_RECONCILE_DONE_FILE));
            }
            if ((int)$state['repaired_count'] > 0) {
                invalidateSessionDateCache();
            }
            $shutdownActive = false;
            releaseZonphpJobLock($con, $lock);
            return array(
                'action'             => 'completed',
                'state'              => $state,
                'show_progress_page' => $showProgressPage,
                'error'              => '',
            );
        }

        // Chunk budget reached — checkpoint and wait for next trigger
        saveGuardedJsonState(ZONPHP_RECONCILE_STATE_FILE, $state);
        $shutdownActive = false;
        releaseZonphpJobLock($con, $lock);
        return array(
            'action'             => 'in_progress',
            'state'              => $state,
            'show_progress_page' => $showProgressPage,
            'error'              => '',
        );
    } catch (Throwable $e) {
        error_log("ZonPHP reconcile exception: " . $e->getMessage());
        $shutdownActive = false;
        releaseZonphpJobLock($con, $lock);
        return array(
            'action'             => 'error',
            'state'              => is_array($stateRef) ? $stateRef : null,
            'show_progress_page' => false,
            'error'              => 'Reconcile encountered an internal error (check PHP error log).',
        );
    }
}

/**
 * Chunked backlog importer for large initial/catch-up imports (>= 100 pending files).
 * Uses the same auto-releasing locks and ~3s continuous checkpointing (import.state.php).
 *
 * @return array{action: string, state: array<string, mixed>|null}
 *   action values: 'none' | 'busy' | 'in_progress' | 'completed'
 */
function runChunkedBacklogImportIfNeeded(string $importer, $con, array $params, bool $isCli = false): array
{
    if (!isSupportedModernImporter($importer)) {
        return array('action' => 'none', 'state' => null);
    }

    $existingState = readGuardedJsonState(ZONPHP_IMPORT_STATE_FILE);
    $pending = collectPendingForwardFilesForImporter($importer, $con, $params);
    $pendingCount = count($pending);

    if ($existingState === null && $pendingCount < ZONPHP_LARGE_IMPORT_THRESHOLD) {
        return array('action' => 'none', 'state' => null);
    }
    if ($pendingCount === 0) {
        deleteGuardedStateFile(ZONPHP_IMPORT_STATE_FILE);
        return array('action' => 'none', 'state' => null);
    }

    // If ROOT_DIR is not writable, skip state file and fall back cleanly to normal import
    if (!is_writable(ROOT_DIR)) {
        return array('action' => 'none', 'state' => null);
    }

    $lock = acquireZonphpJobLock($con, $params);
    if ($lock === null) {
        return array('action' => 'busy', 'state' => $existingState);
    }

    $stateRef = null;
    $shutdownActive = true;
    register_shutdown_function(function () use (&$stateRef, &$shutdownActive) {
        if ($shutdownActive && is_array($stateRef) && ($stateRef['status'] ?? '') === 'running') {
            saveGuardedJsonState(ZONPHP_IMPORT_STATE_FILE, $stateRef);
        }
    });

    try {
        // Re-collect after acquiring lock so count is exact
        $pending = collectPendingForwardFilesForImporter($importer, $con, $params);
        $remainingTotal = count($pending);
        if ($remainingTotal === 0) {
            deleteGuardedStateFile(ZONPHP_IMPORT_STATE_FILE);
            $shutdownActive = false;
            releaseZonphpJobLock($con, $lock);
            return array('action' => 'none', 'state' => null);
        }

        if (is_array($existingState) && in_array($existingState['status'] ?? '', array('queued', 'running'), true)) {
            $state = $existingState;
            $wasQueued = (($state['status'] ?? '') === 'queued');
            $state['status'] = 'running';
            if ($wasQueued) {
                $state['started_at'] = time();
            }
            $alreadyDone = (int)($state['processed_files'] ?? 0);
            $state['total_files'] = max((int)($state['total_files'] ?? 0), $alreadyDone + $remainingTotal);
            if ($wasQueued) {
                saveGuardedJsonState(ZONPHP_IMPORT_STATE_FILE, $state);
            }
        } else {
            $state = array(
                'kind'            => 'import',
                'status'          => 'running',
                'dry_run'         => false,
                'total_files'     => $remainingTotal,
                'processed_files' => 0,
                'imported_count'  => 0,
                'empty_count'     => 0,
                'error_count'     => 0,
                'current_plant'   => $pending[0]['plants'][0]['name'] ?? '',
                'current_date'    => $pending[0]['date'] ?? '',
                'started_at'      => time(),
                'updated_at'      => time(),
            );
            saveGuardedJsonState(ZONPHP_IMPORT_STATE_FILE, $state);
        }

        $stateRef = &$state;

        $useUtc = !empty($params['importLocalDateAsUTC']);
        $timeZone = isset($params['timeZone']) ? (string)$params['timeZone'] : 'UTC';
        $budgetSeconds = computeEffectiveChunkBudget(18, $isCli);
        $requestStart = (!$isCli && isset($_SERVER['REQUEST_TIME_FLOAT'])) ? (float)$_SERVER['REQUEST_TIME_FLOAT'] : microtime(true);
        $chunkStart = $requestStart;
        $lastCheckpointTime = microtime(true);
        $filesSinceCheckpoint = 0;

        $completed = true;
        foreach ($pending as $item) {
            if ($budgetSeconds > 0 && (microtime(true) - $chunkStart) >= $budgetSeconds) {
                $completed = false;
                break;
            }

            $date = $item['date'];
            $filePath = $item['path'];
            $state['current_plant'] = $item['plants'][0]['name'] ?? $item['folder'];
            $state['current_date'] = $date;

            $sharedParseCache = array();
            $anyImported = false;
            foreach ($item['plants'] as $target) {
                $pName = $target['name'];
                $invIdx = (int)$target['index'];
                $plantCfg = $params['PLANTS'][$pName];
                $lastDate = $item['lastImportByPlant'][$pName] ?? NODATE;

                // Only apply row cutoff for the boundary day itself; newer days parse completely
                $cutoff = ($lastDate !== NODATE && substr($lastDate, 0, 10) === $date) ? $lastDate : null;
                $parsed = parseImportFileForPlant($importer, $filePath, $pName, $plantCfg, $params, $cutoff, $invIdx, $sharedParseCache);
                if ($parsed['status'] === 'error') {
                    $state['error_count']++;
                    continue;
                }
                if ($parsed['status'] === 'ok' && $parsed['rowCount'] > 0) {
                    if ($cutoff === null) {
                        replaceDayData($pName, $date, $parsed['rows'], $con, $useUtc, $timeZone);
                    } else {
                        prepareAndInsertData($parsed['rows'], $con);
                    }
                    $anyImported = true;
                }
            }

            $state['processed_files']++;
            if ($anyImported) {
                $state['imported_count']++;
            } else {
                $state['empty_count']++;
            }
            $filesSinceCheckpoint++;

            $now = microtime(true);
            if ($filesSinceCheckpoint >= 10 || ($now - $lastCheckpointTime) >= 2.0) {
                saveGuardedJsonState(ZONPHP_IMPORT_STATE_FILE, $state);
                $lastCheckpointTime = $now;
                $filesSinceCheckpoint = 0;
            }
        }

        if ($completed) {
            $state['processed_files'] = $state['total_files'];
            $state['status'] = 'completed';
            $state['finished_at'] = time();
            deleteGuardedStateFile(ZONPHP_IMPORT_STATE_FILE);
            invalidateSessionDateCache();
            $shutdownActive = false;
            releaseZonphpJobLock($con, $lock);
            return array('action' => 'completed', 'state' => $state);
        }

        saveGuardedJsonState(ZONPHP_IMPORT_STATE_FILE, $state);
        $shutdownActive = false;
        releaseZonphpJobLock($con, $lock);
        return array('action' => 'in_progress', 'state' => $state);
    } catch (Throwable $e) {
        error_log("ZonPHP backlog import exception: " . $e->getMessage());
        $shutdownActive = false;
        releaseZonphpJobLock($con, $lock);
        return array('action' => 'none', 'state' => null);
    }
}
