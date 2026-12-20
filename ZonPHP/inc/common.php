<?php /** @noinspection PhpUnused */
/**
 * common functions and constants
 */

function getTxt($key)
{
    return $_SESSION["txt"][$key] ?? "undefined key: " . $key;
}

function h($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function isValidLanguage($language): bool
{
    $LANGUAGES = array("en", "de", "fr", "nl");
    if (in_array(strtolower($language), $LANGUAGES)) {
        return true;
    } else {
        return false;
    }
}

function addCheckMessage($level, $message, $isFatal = false): void
{
    global $params;
    $params['check'][$level][] = $message;
    if ($isFatal) {
        $params['check']['failed'] = true;
    }
    $_SESSION['params'] = $params;
}


function addDebugInfo(string $msg): void
{
    global $params, $debugmode;
    if (!isset($_SESSION['debugMessages'])) {
        $_SESSION['debugMessages'] = array();
    }
    if (!isset($params) || (isset($params['debugEnabled']) && $params['debugEnabled'])) {
        $_SESSION['debugMessages'][] = (date("Y-m-d H:i:s - ") . $msg);
    }
    if ($debugmode) error_log(date("Y-m-d H:i:s - ") . $msg);
}

function addDBInfo(string $msg): void
{
    global $params;
    if (!isset($_SESSION['dbMessages'])) {
        $_SESSION['dbMessages'] = array();
    }
    if (!isset($params) || (isset($params['debugEnabled']) && $params['debugEnabled'])) {
        $_SESSION['dbMessages'][] = (date("Y-m-d H:i:s - ") . $msg);
    }
}

function checkChangedConfigFiles(): bool
{
    // check parameter.php
    $paramsFileDate = filemtime(ROOT_DIR . "/parameters.php");
    if (!isset($_SESSION['paramsFileDate'])) {
        $_SESSION['paramsFileDate'] = $paramsFileDate;
        addDebugInfo("checkChangedConfigFiles: paramsFileDate not found in session -> changed = true");
        return true;
    } else {
        if ($_SESSION['paramsFileDate'] < $paramsFileDate) {
            $_SESSION['paramsFileDate'] = $paramsFileDate;
            unset($_SESSION['params']);
            unset($_SESSION['txt']);
            unset($_SESSION['colors']);
            addDebugInfo("checkChangedConfigFiles: paramsFileDate has been changed -> changed = true");
            return true;
        }
    }
    // check parameter_dev.php if exists
    if (file_exists(ROOT_DIR . "/parameters_dev.php")) {
        $paramsDevFileDate = filemtime(ROOT_DIR . "/parameters_dev.php");
        if (!isset($_SESSION['paramsDevFileDate'])) {
            $_SESSION['paramsDevFileDate'] = $paramsDevFileDate;
            return true;
        } else {
            if ($_SESSION['paramsDevFileDate'] < $paramsDevFileDate) {
                $_SESSION['paramsDevFileDate'] = $paramsDevFileDate;
                unset($_SESSION['params']);
                unset($_SESSION['txt']);
                unset($_SESSION['colors']);
                addDebugInfo("checkChangedConfigFiles: parameter_dev changed -> changed = true");
                return true;
            }
        }
    }

    // check language files
    $languageFiles = scandir(ROOT_DIR . "/inc/language");
    $hash = "";
    foreach ($languageFiles as $file) {
        $hash .= filemtime(ROOT_DIR . "/inc/language/" . $file);
    }
    $hash = md5($hash);
    if (!isset($_SESSION['languageFilesHash'])) {
        $_SESSION['languageFilesHash'] = $hash;
    } else {
        if ($_SESSION['languageFilesHash'] != $hash) {
            $_SESSION['languageFilesHash'] = $hash;
            unset($_SESSION['txt']);
            addDebugInfo("checkChangedConfigFiles: language files changed -> changed = true");
            return true;
        }
    }

    // check themes files
    $themeFiles = scandir(ROOT_DIR . "/themes");
    $hash = "";
    foreach ($themeFiles as $file) {
        $hash .= filemtime(ROOT_DIR . "/themes/" . $file);
    }
    $hash = md5($hash);
    if (!isset($_SESSION['themeFilesHash'])) {
        $_SESSION['themeFilesHash'] = $hash;
    } else {
        if ($_SESSION['themeFilesHash'] != $hash) {
            $_SESSION['themeFilesHash'] = $hash;
            unset($_SESSION['colors']);
            addDebugInfo("checkChangedConfigFiles: themes files changed -> changed = true");
            return true;
        }
    }
    return false;
}

function controledatum($idag, $imaand, $ijaar): bool
{
    if (!checkdate($imaand, $idag, $ijaar)) {
        return false;
    } else {
        return true;
    }
}

function checktime($hour, $minute, $second): bool
{
    if ($hour > -1 && $hour < 24 && $minute > -1 && $minute < 60 && $second > -1 && $second < 60) {
        return true;
    } else {
        return false;
    }
}

/**
 * @param $string
 * @return string
 * remove all whitespaces, slashes, ... from given string
 */
function clean($string): string
{
    $string = preg_replace('/[^A-Za-z0-9_\-]/', '', $string); // Removes special chars.
    return preg_replace('/-+/', '-', $string); // Replaces multiple hyphens with single one.
}

function getLastImportDateForPlant(string $plantName, $con): string
{
    return getPlantBoundaryImportDate($plantName, $con, "DESC");
}

function getFirstImportDateForPlant(string $plantName, $con): string
{
    return getPlantBoundaryImportDate($plantName, $con, "ASC");
}

function getPlantBoundaryImportDate(string $plantName, $con, string $direction): string
{
    $dir = strtoupper($direction) === "ASC" ? "ASC" : "DESC";
    $sql = "SELECT Datum_Dag FROM " . TABLE_PREFIX . "_dag WHERE Naam = ? ORDER BY Datum_Dag $dir LIMIT 1";
    $stmt = mysqli_prepare($con, $sql);
    if ($stmt === false) {
        error_log("getPlantBoundaryImportDate prepare failed: " . mysqli_error($con));
        return NODATE;
    }
    mysqli_stmt_bind_param($stmt, "s", $plantName);
    if (!mysqli_stmt_execute($stmt)) {
        error_log("getPlantBoundaryImportDate execute failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return NODATE;
    }
    $result = mysqli_stmt_get_result($stmt);
    $date = NODATE;
    if ($result) {
        $row = mysqli_fetch_assoc($result);
        if ($row !== null && isset($row['Datum_Dag'])) {
            $date = (string)$row['Datum_Dag'];
        }
    }
    mysqli_stmt_close($stmt);
    addDebugInfo("getLastImportDate($plantName, $dir): $date");
    return $date;
}

function getStartDate($con): string
{
    $sql = "SELECT Datum_Dag FROM " . TABLE_PREFIX . "_dag ORDER BY Datum_Dag ASC LIMIT 1";
    return getLastImportDate($sql, $con);
}

function getLastImportDate(string $sql, $con): string
{
    $firstImportDate = NODATE;
    // get oldest import date from db
    $result = mysqli_query($con, $sql);
    if ($result === false) {
        error_log("getLastImportDate query failed: " . mysqli_error($con));
        return NODATE;
    }
    $row = mysqli_fetch_array($result);
    if ($row != null) {
        $firstImportDate = $row['Datum_Dag'];
    }
    addDebugInfo("getLastImportDate: $firstImportDate");
    return $firstImportDate;
}

function isValidTimezoneId($timezoneId): bool
{
    $zoneList = timezone_identifiers_list(); # list of (all) valid timezones
    return in_array($timezoneId, $zoneList); # set result
}

function prepareFarm(&$params, $con): void
{
    $params['farm']['installationDate'] = getStartDate($con);
    foreach ($params['PLANTS'] as $name => $plant) {
        $params['farm']['plants'][$name]['installationDate'] = getFirstImportDateForPlant($name, $con);
    }
    $_SESSION['params'] = $params;
}


/**
 * Safely resolve a plant directory under ROOT_DIR, preventing path traversal and symlink escapes.
 */
function resolveSafePlantDirectory(string $folderName): ?string
{
    $baseRoot = realpath(ROOT_DIR);
    if ($baseRoot === false) {
        return null;
    }
    $cleanFolder = basename($folderName);
    if ($cleanFolder === '' || $cleanFolder === '.' || $cleanFolder === '..' || $cleanFolder !== $folderName) {
        return null;
    }
    $candidate = $baseRoot . DIRECTORY_SEPARATOR . $cleanFolder;
    if (!is_dir($candidate) || is_link($candidate)) {
        return null;
    }
    $realDir = realpath($candidate);
    if ($realDir === false || strpos($realDir, $baseRoot . DIRECTORY_SEPARATOR) !== 0) {
        return null;
    }
    return $realDir;
}

/**
 * Scan a plant directory for daily import files matching prefix + datePattern + extension.
 * Strictly validates directory boundary, rejects symlinks, and verifies calendar dates round-trip.
 *
 * @return array<int, array{date: string, filename: string, path: string}>
 */
function scanPlantImportFiles(
    string $folderName,
    string $importPrefix,
    string $datePattern = "Ymd",
    string $fileExtension = ".csv",
    ?string $fromDate = null,
    ?string $toDate = null
): array {
    $directory = resolveSafePlantDirectory($folderName);
    if ($directory === null) {
        addDebugInfo("scanPlantImportFiles: directory for '$folderName' does not exist or is invalid");
        return array();
    }

    $entries = @scandir($directory);
    if (!is_array($entries)) {
        return array();
    }

    $prefixLen = strlen($importPrefix);
    $extLen = strlen($fileExtension);
    $sampleDate = (new DateTimeImmutable('2024-01-15', new DateTimeZone('UTC')))->format($datePattern);
    $dateLen = strlen($sampleDate);
    $expectedLen = $prefixLen + $dateLen + $extLen;
    $utc = new DateTimeZone('UTC');

    $matched = array();
    foreach ($entries as $filename) {
        if ($filename === '.' || $filename === '..') {
            continue;
        }
        if (strlen($filename) !== $expectedLen) {
            continue;
        }
        if ($prefixLen > 0 && substr($filename, 0, $prefixLen) !== $importPrefix) {
            continue;
        }
        if ($extLen > 0 && substr($filename, -$extLen) !== $fileExtension) {
            continue;
        }

        $datePart = substr($filename, $prefixLen, $dateLen);
        $dt = DateTimeImmutable::createFromFormat('!' . $datePattern, $datePart, $utc);
        if ($dt === false) {
            continue;
        }
        $errors = DateTimeImmutable::getLastErrors();
        if (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
            continue;
        }
        if ($dt->format($datePattern) !== $datePart) {
            continue;
        }

        $isoDate = $dt->format('Y-m-d');
        if ($fromDate !== null && $isoDate < $fromDate) {
            continue;
        }
        if ($toDate !== null && $isoDate > $toDate) {
            continue;
        }

        $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
        if (is_link($fullPath) || !is_file($fullPath)) {
            continue;
        }
        $realFile = realpath($fullPath);
        if ($realFile === false || strpos($realFile, $directory . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }

        $matched[$isoDate] = array(
            'date'     => $isoDate,
            'filename' => $filename,
            'path'     => $realFile,
        );
    }

    ksort($matched);
    return array_values($matched);
}

/**
 * Fetch existing daily totals from <prefix>_maand for a plant as ['YYYY-MM-DD' => float].
 *
 * @return array<string, float>
 */
function getExistingMaandDatesForPlant(
    string $plantName,
    $con,
    ?string $fromDate = null,
    ?string $toDate = null
): array {
    $sql = "SELECT DATE(Datum_Maand) AS day_date, Geg_Maand FROM " . TABLE_PREFIX . "_maand WHERE Naam = ?";
    $types = "s";
    $bindParams = array($plantName);

    if ($fromDate !== null) {
        $sql .= " AND Datum_Maand >= ?";
        $types .= "s";
        $bindParams[] = $fromDate . " 00:00:00";
    }
    if ($toDate !== null) {
        $sql .= " AND Datum_Maand <= ?";
        $types .= "s";
        $bindParams[] = $toDate . " 23:59:59";
    }

    $stmt = mysqli_prepare($con, $sql);
    if ($stmt === false) {
        error_log("getExistingMaandDatesForPlant prepare failed: " . mysqli_error($con));
        return array();
    }
    mysqli_stmt_bind_param($stmt, $types, ...$bindParams);
    if (!mysqli_stmt_execute($stmt)) {
        error_log("getExistingMaandDatesForPlant execute failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        return array();
    }

    $result = mysqli_stmt_get_result($stmt);
    $dates = array();
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            if (!empty($row['day_date'])) {
                $dates[(string)$row['day_date']] = (float)$row['Geg_Maand'];
            }
        }
    }
    mysqli_stmt_close($stmt);
    return $dates;
}

/**
 * Find missing CSV files within the sliding lookback window prior to $lastImportDate.
 * Fast (~1-2 ms): 1 indexed SQL query on _maand + up to $lookbackDays file_exists checks.
 *
 * @return array<int, array{date: string, filename: string, path: string}>
 */
function getMissingLookbackFiles(
    string $folderName,
    string $plantName,
    $lastImportDate,
    string $importPrefix,
    $con,
    int $lookbackDays = 14,
    string $datePattern = "Ymd",
    string $fileExtension = ".csv"
): array {
    if ($lookbackDays <= 0 || $lastImportDate === NODATE || empty($lastImportDate)) {
        return array();
    }

    $directory = resolveSafePlantDirectory($folderName);
    if ($directory === null) {
        return array();
    }

    try {
        $lastDate = new DateTimeImmutable(substr((string)$lastImportDate, 0, 10), new DateTimeZone('UTC'));
    } catch (Exception $e) {
        return array();
    }

    $windowEnd = $lastDate->modify('-1 day');
    $windowStart = $lastDate->modify('-' . $lookbackDays . ' days');
    $fromStr = $windowStart->format('Y-m-d');
    $toStr = $windowEnd->format('Y-m-d');

    $existingDates = getExistingMaandDatesForPlant($plantName, $con, $fromStr, $toStr);
    $emptyCache = (isset($_SESSION['emptyLookbackFiles']) && is_array($_SESSION['emptyLookbackFiles']))
        ? $_SESSION['emptyLookbackFiles']
        : array();

    $missing = array();
    $cursor = $windowStart;
    while ($cursor <= $windowEnd) {
        $isoDate = $cursor->format('Y-m-d');
        if (!isset($existingDates[$isoDate])) {
            $filename = $importPrefix . $cursor->format($datePattern) . $fileExtension;
            $fullPath = $directory . DIRECTORY_SEPARATOR . $filename;
            if (!is_link($fullPath) && is_file($fullPath)) {
                $realFile = realpath($fullPath);
                if ($realFile !== false && strpos($realFile, $directory . DIRECTORY_SEPARATOR) === 0) {
                    $cacheKey = $realFile . '|' . (int)@filemtime($realFile) . '|' . (int)@filesize($realFile);
                    if (!isset($emptyCache[$cacheKey])) {
                        $missing[] = array(
                            'date'     => $isoDate,
                            'filename' => $filename,
                            'path'     => $realFile,
                        );
                    }
                }
            }
        }
        $cursor = $cursor->modify('+1 day');
    }

    if (count($missing) > 0) {
        addDebugInfo("getMissingLookbackFiles($plantName): found " . count($missing) . " missing file(s) in [$fromStr .. $toStr]");
    }
    return $missing;
}

function markEmptyLookbackFile(string $filePath): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return;
    }
    if (!isset($_SESSION['emptyLookbackFiles']) || !is_array($_SESSION['emptyLookbackFiles'])) {
        $_SESSION['emptyLookbackFiles'] = array();
    }
    if (count($_SESSION['emptyLookbackFiles']) > 50) {
        $_SESSION['emptyLookbackFiles'] = array_slice($_SESSION['emptyLookbackFiles'], -25, null, true);
    }
    $cacheKey = $filePath . '|' . (int)@filemtime($filePath) . '|' . (int)@filesize($filePath);
    $_SESSION['emptyLookbackFiles'][$cacheKey] = true;
}

/**
 * Compute exact DB timestamp bounds [start, end) for a local calendar day (YYYY-MM-DD),
 * properly handling DST transitions when timestamps are stored in UTC.
 *
 * @return array{start: string, end: string}
 */
function getLocalDayDbBounds(string $localDateYmd, bool $useUtc, string $timeZone): array
{
    if ($useUtc) {
        $tz = new DateTimeZone(isValidTimezoneId($timeZone) ? $timeZone : 'UTC');
        $utc = new DateTimeZone('UTC');
        $startLocal = new DateTimeImmutable($localDateYmd . ' 00:00:00', $tz);
        $endLocal = $startLocal->modify('+1 day');
        return array(
            'start' => $startLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
            'end'   => $endLocal->setTimezone($utc)->format('Y-m-d H:i:s'),
        );
    }
    $startLocal = new DateTimeImmutable($localDateYmd . ' 00:00:00', new DateTimeZone('UTC'));
    $endLocal = $startLocal->modify('+1 day');
    return array(
        'start' => $startLocal->format('Y-m-d H:i:s'),
        'end'   => $endLocal->format('Y-m-d H:i:s'),
    );
}

/**
 * Invalidate cached session date bounds so charts reflect newly imported/repaired dates immediately.
 */
function invalidateSessionDateCache(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        unset($_SESSION['lastupdate']);
        unset($_SESSION['STARTDATE']);
        unset($_SESSION['date_minimum']);
    }
}

function getFilesToImport(string $folderName, $lastImportDate, $importPrefix, $datePattern = "Ymd", $fileExtentsion = ".csv"): array
{
    $directory = resolveSafePlantDirectory($folderName);
    $files_to_import = array();

    addDebugInfo("getFilesToImport: directory: " . ($directory ?? ($folderName . ' (invalid)')));
    if ($directory === null) {
        addDebugInfo("getFilesToImport: directory for $folderName does not exist");
        return array();
    }

    if ($lastImportDate == NODATE) {
        // initial load, no data found in database: find oldest valid file safely
        $allFiles = scanPlantImportFiles($folderName, (string)$importPrefix, (string)$datePattern, (string)$fileExtentsion);
        if (count($allFiles) === 0) {
            return array();
        }
        $lastImportDate = $allFiles[0]['date'] . " 00:00:00";
        addDebugInfo("getFilesToImport: start on empty DB oldest file in dir: $lastImportDate");
    }

    // last import DateTime at midnight
    $lastDateTimeAtMidnight = new DateTime($lastImportDate);
    $lastDateTimeAtMidnight->setTime(0, 0, 0);
    $tomorrow = new DateTime('tomorrow');
    $nextDayToImport = $lastDateTimeAtMidnight;
    for ($i = 0; $i <= 365; $i++) {
        if ($nextDayToImport > $tomorrow) {
            // skip if date is in future
            break;
        }

        $nextDayToImportString = date($datePattern, $nextDayToImport->getTimestamp());
        $filename = $directory . DIRECTORY_SEPARATOR . $importPrefix . $nextDayToImportString . $fileExtentsion;
        if (!is_link($filename) && is_file($filename)) {
            $realFile = realpath($filename);
            if ($realFile !== false && strpos($realFile, $directory . DIRECTORY_SEPARATOR) === 0) {
                $files_to_import[] = $realFile;
            }
        }
        $nextDayToImport->modify("+1 day");
    }
    addDebugInfo("getFilesToImport: Files to import: " . count($files_to_import));
    return $files_to_import;
}

/**
 * add file-separator and dateformat
 */
function readImportFile(string $filename, int $linesToSkip): array
{
    $file = fopen($filename, "r") or die ("Cannot open " . $filename);
    $lineCounter = 1;
    $lines = array();
    while (!feof($file)) {
        $line = trim(fgets($file, 1024));
        if ($lineCounter > $linesToSkip && !empty($line)) {
            $lines[] = $line;
        }
        $lineCounter++;
    }
    fclose($file);
    addDebugInfo("readImportFile: filename: $filename - $linesToSkip lines skipped - " . count($lines) . " read");
    return $lines;
}

function readIniFile(string $filename): string
{
    $file = fopen($filename, "r") or die ("Cannot open " . $filename);
    $lines = array();
    while (!feof($file)) {
        $line = trim(fgets($file, 1024));
        if (!isComment($line)) {
            $lines[] = $line;
        }
    }
    fclose($file);
    addDebugInfo("readIniFile: filename: $filename - " . count($lines) . " lines read");
    return implode(PHP_EOL, $lines);
}

function readParameterFile(): string
{
    if (file_exists(ROOT_DIR . "/parameters_dev.php")) {
        $filename = ROOT_DIR . "/parameters_dev.php";
    } else {
        $filename = ROOT_DIR . "/parameters.php";
    }
    return readIniFile($filename);
}

function readWeewxFile(): string
{
    $filename = ROOT_DIR . "/weewx.ini.php";
    if (file_exists($filename)) {
        return readIniFile($filename);
    } else return "";
}

function isComment(string $input): bool
{
    if (strlen($input) > 0) {
        $char = substr($input, 0, 1);
        if ($char === ";" || $char === "#" || $char === "/" || $char === "*" || $char === "<" || $char === "-" || $char === "⌃" || $char === "⌄") {
            return true;
        }
    }
    return false;
}

function prepareAndInsertData(array $dbValues, $con): void
{
    if (count($dbValues) === 0) {
        return;
    }

    usort($dbValues, function ($first, $second) {
        return strnatcmp($first['timestamp'], $second['timestamp']);
    });

    $firstRow = $dbValues[0];
    $lastRow = $dbValues[count($dbValues) - 1];
    $name = (string)$firstRow['name'];
    $currentDate = date("Y-m-d", strtotime((string)$firstRow['timestamp']));
    $cummulatedkWh = (float)$lastRow['cummulatedkWh'];

    $dagTable = TABLE_PREFIX . "_dag";
    $maandTable = TABLE_PREFIX . "_maand";

    mysqli_begin_transaction($con);
    try {
        $stmtDag = mysqli_prepare(
            $con,
            "INSERT IGNORE INTO $dagTable (IndexDag, Datum_Dag, Geg_Dag, kWh_Dag, Naam) VALUES (?, ?, ?, ?, ?)"
        );
        if ($stmtDag === false) {
            throw new RuntimeException("prepare dag insert failed: " . mysqli_error($con));
        }

        foreach ($dbValues as $row) {
            $timeStamp = (string)$row['timestamp'];
            $rowName = (string)$row['name'];
            $id = $timeStamp . $rowName;
            $watt = (float)$row['watt'];
            $kwh = (float)$row['cummulatedkWh'];
            mysqli_stmt_bind_param($stmtDag, "ssdds", $id, $timeStamp, $watt, $kwh, $rowName);
            if (!mysqli_stmt_execute($stmtDag)) {
                $err = mysqli_stmt_error($stmtDag);
                mysqli_stmt_close($stmtDag);
                throw new RuntimeException("execute dag insert failed: " . $err);
            }
        }
        mysqli_stmt_close($stmtDag);

        $maandStart = $currentDate . " 00:00:00";
        $maandEnd = (new DateTimeImmutable($maandStart, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d H:i:s');

        $stmtDel = mysqli_prepare($con, "DELETE FROM $maandTable WHERE Naam = ? AND Datum_Maand >= ? AND Datum_Maand < ?");
        if ($stmtDel === false) {
            throw new RuntimeException("prepare maand delete failed: " . mysqli_error($con));
        }
        mysqli_stmt_bind_param($stmtDel, "sss", $name, $maandStart, $maandEnd);
        if (!mysqli_stmt_execute($stmtDel)) {
            $err = mysqli_stmt_error($stmtDel);
            mysqli_stmt_close($stmtDel);
            throw new RuntimeException("execute maand delete failed: " . $err);
        }
        mysqli_stmt_close($stmtDel);

        $indexMaand = $currentDate . $name;
        $stmtMaand = mysqli_prepare(
            $con,
            "INSERT INTO $maandTable (IndexMaand, Datum_Maand, Geg_Maand, Naam) VALUES (?, ?, ?, ?)"
        );
        if ($stmtMaand === false) {
            throw new RuntimeException("prepare maand insert failed: " . mysqli_error($con));
        }
        mysqli_stmt_bind_param($stmtMaand, "ssds", $indexMaand, $maandStart, $cummulatedkWh, $name);
        if (!mysqli_stmt_execute($stmtMaand)) {
            $err = mysqli_stmt_error($stmtMaand);
            mysqli_stmt_close($stmtMaand);
            throw new RuntimeException("execute maand insert failed: " . $err);
        }
        mysqli_stmt_close($stmtMaand);

        mysqli_commit($con);
        addDebugInfo("prepareAndInsertData: data to insert: " . count($dbValues));
    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("prepareAndInsertData error: " . $e->getMessage());
        addDebugInfo("prepareAndInsertData: failed to insert data for $name ($currentDate)");
    }
}

/**
 * Atomically replace all _dag and _maand rows for a single plant and local calendar day.
 * Never deletes existing rows if $dbValues is empty (data preservation guarantee).
 */
function replaceDayData(
    string $plantName,
    string $localDateYmd,
    array $dbValues,
    $con,
    bool $useUtc,
    string $timeZone
): bool {
    if (count($dbValues) === 0) {
        return false;
    }

    usort($dbValues, function ($first, $second) {
        return strnatcmp($first['timestamp'], $second['timestamp']);
    });

    $bounds = getLocalDayDbBounds($localDateYmd, $useUtc, $timeZone);
    $lastRow = $dbValues[count($dbValues) - 1];
    $finalKwh = (float)$lastRow['cummulatedkWh'];

    $dagTable = TABLE_PREFIX . "_dag";
    $maandTable = TABLE_PREFIX . "_maand";
    $maandStart = $localDateYmd . " 00:00:00";
    $maandEnd = (new DateTimeImmutable($maandStart, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d H:i:s');

    mysqli_begin_transaction($con);
    try {
        $stmtDelDag = mysqli_prepare($con, "DELETE FROM $dagTable WHERE Naam = ? AND Datum_Dag >= ? AND Datum_Dag < ?");
        if ($stmtDelDag === false) {
            throw new RuntimeException("prepare dag delete failed: " . mysqli_error($con));
        }
        mysqli_stmt_bind_param($stmtDelDag, "sss", $plantName, $bounds['start'], $bounds['end']);
        if (!mysqli_stmt_execute($stmtDelDag)) {
            $err = mysqli_stmt_error($stmtDelDag);
            mysqli_stmt_close($stmtDelDag);
            throw new RuntimeException("execute dag delete failed: " . $err);
        }
        mysqli_stmt_close($stmtDelDag);

        $stmtInsDag = mysqli_prepare(
            $con,
            "INSERT IGNORE INTO $dagTable (IndexDag, Datum_Dag, Geg_Dag, kWh_Dag, Naam) VALUES (?, ?, ?, ?, ?)"
        );
        if ($stmtInsDag === false) {
            throw new RuntimeException("prepare dag insert failed: " . mysqli_error($con));
        }
        foreach ($dbValues as $row) {
            $timeStamp = (string)$row['timestamp'];
            $id = $timeStamp . $plantName;
            $watt = (float)$row['watt'];
            $kwh = (float)$row['cummulatedkWh'];
            mysqli_stmt_bind_param($stmtInsDag, "ssdds", $id, $timeStamp, $watt, $kwh, $plantName);
            if (!mysqli_stmt_execute($stmtInsDag)) {
                $err = mysqli_stmt_error($stmtInsDag);
                mysqli_stmt_close($stmtInsDag);
                throw new RuntimeException("execute dag insert failed: " . $err);
            }
        }
        mysqli_stmt_close($stmtInsDag);

        $stmtDelMaand = mysqli_prepare($con, "DELETE FROM $maandTable WHERE Naam = ? AND Datum_Maand >= ? AND Datum_Maand < ?");
        if ($stmtDelMaand === false) {
            throw new RuntimeException("prepare maand delete failed: " . mysqli_error($con));
        }
        mysqli_stmt_bind_param($stmtDelMaand, "sss", $plantName, $maandStart, $maandEnd);
        if (!mysqli_stmt_execute($stmtDelMaand)) {
            $err = mysqli_stmt_error($stmtDelMaand);
            mysqli_stmt_close($stmtDelMaand);
            throw new RuntimeException("execute maand delete failed: " . $err);
        }
        mysqli_stmt_close($stmtDelMaand);

        $indexMaand = $localDateYmd . $plantName;
        $stmtInsMaand = mysqli_prepare(
            $con,
            "INSERT INTO $maandTable (IndexMaand, Datum_Maand, Geg_Maand, Naam) VALUES (?, ?, ?, ?)"
        );
        if ($stmtInsMaand === false) {
            throw new RuntimeException("prepare maand insert failed: " . mysqli_error($con));
        }
        mysqli_stmt_bind_param($stmtInsMaand, "ssds", $indexMaand, $maandStart, $finalKwh, $plantName);
        if (!mysqli_stmt_execute($stmtInsMaand)) {
            $err = mysqli_stmt_error($stmtInsMaand);
            mysqli_stmt_close($stmtInsMaand);
            throw new RuntimeException("execute maand insert failed: " . $err);
        }
        mysqli_stmt_close($stmtInsMaand);

        mysqli_commit($con);
        addDebugInfo("replaceDayData: replaced $plantName ($localDateYmd) with " . count($dbValues) . " rows ($finalKwh kWh)");
        return true;
    } catch (Throwable $e) {
        mysqli_rollback($con);
        error_log("replaceDayData error ($plantName / $localDateYmd): " . $e->getMessage());
        return false;
    }
}

/**
 * Find HTML path if they are not a substring, but expecting at least they have a part in common
 *
 * Example:
 * ROOT_DIR:      /mnt/web405/b0/65/52610665/htdocs/zonphp
 * DOCUMENT_ROOT: /home/strato/http/premium/rid/06/65/52610665/htdocs
 * ==>
 * ROOT_DIR:      65/52610665/htdocs/zonphp
 * DOCUMENT_ROOT: 65/52610665/htdocs
 * ==> Substing -> /zonphp
 * @noinspection PhpStrFunctionsInspection
 */
function getHTMLPATH(string $path1, $path2): string
{
    if (strpos($path1, $path2) !== false) {
        // default case, ROOT_DIR is part of DOCUMENT_ROOT
        return str_replace('\\', '/', substr($path1, strlen($path2)));
    } else {
        if (strlen($path1) > strlen($path2)) {
            $longerPaths = explode("/", $path1);
            $shorterPaths = explode("/", $path2);
        } else {
            $longerPaths = explode("/", $path2);
            $shorterPaths = explode("/", $path1);
        }
        $cnt = 0;
        foreach ($longerPaths as $item) {
            $idx = array_search($item, $shorterPaths);
            if (!$idx) {
                unset($longerPaths[$cnt]);
                $cnt++;
            } else {
                break;
            }
        }
        $cnt = 0;
        foreach ($shorterPaths as $item) {
            $idx = array_search($item, $longerPaths);
            if (!$idx) {
                unset($shorterPaths[$cnt]);
                $cnt++;
            } else {
                break;
            }
        }
        if (count($shorterPaths) > count($longerPaths)) {
            $longerPath = implode("/", $shorterPaths);
            $shorterPath = implode("/", $longerPaths);
        } else {
            $longerPath = implode("/", $longerPaths);
            $shorterPath = implode("/", $shorterPaths);
        }
        if (stripos($longerPath, $shorterPath) !== false) {
            return substr($longerPath, strlen($shorterPath));
        }
    }
    return "/";
}

function convertDateTime(string $dateStr): string
{
    try {
        $newDateTime = new DateTime($dateStr);
        $newDateTime->setTimezone(new DateTimeZone("UTC"));
        return $newDateTime->format("Y-m-d H:i:s");
    } catch (Exception $e) {
        error_log($e);
        return "";
    }
}

function convertToLocalDateTime(string $dateStr, string $dateFormat = "Y-m-d H:i:s"): string
{
    global $params;
    try {
        $tz_to = $params['timeZone'];
        $importDateFormat = "Y-m-d H:i:s";
        $newDateTime = DateTime::createFromFormat($importDateFormat, $dateStr, new DateTimeZone("UTC"));
        $newDateTime->setTimezone(new DateTimeZone($tz_to));
        return $newDateTime->format($dateFormat);
    } catch (Exception $e) {
        error_log($e);
        return "";
    }
}

function convertDateTimeToLocalDateTime(int $dateTime, string $dateFormat = "Y-m-d H:i:s"): string
{
    global $params;
    try {
        $tz_to = $params['timeZone'];
        $newDateTime = new DateTime();
        $newDateTime->setTimestamp($dateTime);
        $newDateTime->setTimezone(new DateTimeZone($tz_to));
        return $newDateTime->format($dateFormat);
    } catch (Exception $e) {
        error_log($e);
        return "";
    }
}

function convertLocalDateTime(string $dateStr, string $importDateFormat = "Y-m-d H:i:s", bool $force = false): string
{
    global $params;
    if ($force || !$params['database']['UTC_is_used']) {
        $tz_from = $params['timeZone'];
        try {
            $newDateTime = DateTime::createFromFormat($importDateFormat, $dateStr, new DateTimeZone($tz_from));
            if ($newDateTime) {
                $newDateTime->setTimezone(new DateTimeZone("UTC"));
                return $newDateTime->format("Y-m-d H:i:s");
            } else {
                return $dateStr;
            }
        } catch (Exception $e) {
            error_log($e);
            return $dateStr;
        }
    } else {
        // Date is already in UTC
        return $dateStr;
    }
}

function convertToUnixTimestamp($datetime): string
{
    $cleanDate = str_replace('/', '-', $datetime);
    $cleanDate = strtotime($cleanDate . "");
    if ($cleanDate === false) {
        addDebugInfo("convertToUnixTimestamp: cannot convert date: $datetime");
        return "0";
    } else {
        return $cleanDate;
    }
}

// get min UnixTimeStamp from given date
function getMinUnixTimestamp(string $dateStr): int
{
    $newDateTime = DateTime::createFromFormat("Y-m-d", $dateStr, new DateTimeZone("UTC"));
    $newDateTime->setTime(0, 0, 0);
    return $newDateTime->getTimestamp();
}

// get max UnixTimeStamp from given date
function getMaxUnixTimestamp(string $dateStr): int
{
    $newDateTime = DateTime::createFromFormat("Y-m-d", $dateStr, new DateTimeZone("UTC"));
    $newDateTime->setTime(23, 59, 59);
    return $newDateTime->getTimestamp();
}

function hasErrorOrWarnings(): bool
{
    if (count($_SESSION['params']['check']['ERROR']) > 0 || count($_SESSION['params']['check']['WARN']) > 0) {
        return true;
    } else {
        return false;
    }
}

// build colors per inverter array
function colorsPerInverter(): array
{
    global $colors;
    $myColors = array();
    for ($k = 0; $k < count(PLANT_NAMES); $k++) {
        $col1 = "color_inverter" . $k . "_chartbar_min";
        $col1 = "'" . $colors[$col1] . "'";
        $myColors[PLANT_NAMES[$k]]['min'] = $col1;
        $col1 = "color_inverter" . $k . "_chartbar_max";
        $col1 = "'" . $colors[$col1] . "'";
        $myColors[PLANT_NAMES[$k]]['max'] = $col1;
    }
    return $myColors;
}

// build colors per inverter array
function colorsPerInverterJS(): array
{
    global $colors;
    $myColors = array();
    for ($k = 0; $k < count(PLANT_NAMES); $k++) {
        $col1 = "color_inverter" . $k . "_chartbar_min";
        $col1 = $colors[$col1];
        $myColors[PLANT_NAMES[$k]]['min'] = $col1;
        $col1 = "color_inverter" . $k . "_chartbar_max";
        $col1 = $colors[$col1];
        $myColors[PLANT_NAMES[$k]]['max'] = $col1;
    }
    return $myColors;
}

// Check for empty fields during importing CSV files
function hasValidValues(array $values, int $index): bool
{
    if (count($values) >= (($index + 1) * 2 + 1)) {
        $date = $values[0];
        $fieldkWh = $values[($index * 2) + 1];
        $fieldWatt = $values[($index * 2) + 2];
        return strlen($date) > 0 && strlen($fieldkWh) > 0 && strlen($fieldWatt) > 0;
    }
    return false;
}

function hasAllValidValues(array $values, int $inverterCount): bool
{
    $result = true;
    for ($i = 0; $i < $inverterCount; $i++) {
        $result = ($result && hasValidValues($values, $i));
    }
    return $result;
}

function getPhpInfo(): string
{
    ob_start();
    phpinfo();
    $html = ob_get_contents();
    ob_end_clean();

    /// Delete styles from output
    $html = preg_replace('#(\n?<style[^>]*?>.*?</style[^>]*?>)|(\n?<style[^>]*?/>)#is', '', $html);
    $html = preg_replace('#(\n?<head[^>]*?>.*?</head[^>]*?>)|(\n?<head[^>]*?/>)#is', '', $html);
    // Delete DOCTYPE from output
    $html = preg_replace('/<!DOCTYPE html PUBLIC.*?>/is', '', $html);
    // Delete body and html tags
    $html = preg_replace('/<html.*?>.*?<body.*?>/is', '', $html);
    return preg_replace('/<\/body><\/html>/i', '', $html);
}

/**
 * Try to parse dateformat from CSV which is normally written in line 9
 * dd.MM.yyyy HH:mm:ss;kWh;kW
 * -->  "d.m.Y H:i:s"
 */
function parseImportDateTimeFormat(string $line, string $default, string $delimiter = ";"): string
{
    $parts = explode($delimiter, $line);
    if (count($parts) > 0 && trim($parts[0]) !== "") {
        $tokenMap = array(
            "yyyy" => "Y",
            "YYYY" => "Y",
            "yy"   => "y",
            "YY"   => "y",
            "dd"   => "d",
            "DD"   => "d",
            "MM"   => "m",
            "HH"   => "H",
            "hh"   => "h",
            "mm"   => "i",
            "ss"   => "s",
            "tt"   => "A",
        );
        $format = strtr(trim($parts[0]), $tokenMap);
        addDebugInfo("parseImportDateTimeFormat: parsed import format from CSV: $line -> $format");
        return $format;
    } else {
        addDebugInfo("parseImportDateTimeFormat: cannot parse import format from CSV: $line using default: $default override in [plant][importDateFormat] if needed");
        return $default;
    }
}
