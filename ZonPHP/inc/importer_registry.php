<?php
/**
 * Unified importer registry and single-file parsing adapters for modern ZonPHP importers.
 * Used by both normal lookback/backlog imports and the on-demand reconcile engine.
 */

require_once __DIR__ . '/sunny_explorer_parser.php';

const ZONPHP_MAX_IMPORT_FILE_BYTES = 10485760; // 10 MB

/**
 * Returns true if the configured importer uses the modern daily-file pipeline.
 */
function isSupportedModernImporter(string $importer): bool
{
    return in_array($importer, array(
        'sunny_explorer',
        'sunny_explorer_multi',
        'sunny_explorer_multi_cumulated',
        'sunny_webbox_csv',
        'sunny_webbox_csv_ta',
        'import_json',
    ), true);
}

/**
 * Returns file-naming spec for a modern importer and plant.
 *
 * @return array{prefix: string, datePattern: string, extension: string, isMultiPlantPerFile: bool}
 */
function getImporterFileSpec(string $importer, array $plant): array
{
    $importPrefix = isset($plant['importPrefix']) ? (string)$plant['importPrefix'] : '';
    switch ($importer) {
        case 'sunny_explorer':
        case 'sunny_explorer_multi_cumulated':
            return array(
                'prefix'              => $importPrefix . '-',
                'datePattern'         => 'Ymd',
                'extension'           => '.csv',
                'isMultiPlantPerFile' => false,
            );
        case 'sunny_explorer_multi':
            return array(
                'prefix'              => $importPrefix . '-',
                'datePattern'         => 'Ymd',
                'extension'           => '.csv',
                'isMultiPlantPerFile' => true,
            );
        case 'sunny_webbox_csv':
        case 'sunny_webbox_csv_ta':
            return array(
                'prefix'              => '',
                'datePattern'         => 'Y-m-d',
                'extension'           => '.csv',
                'isMultiPlantPerFile' => false,
            );
        case 'import_json':
            return array(
                'prefix'              => $importPrefix,
                'datePattern'         => 'ymd',
                'extension'           => '.js',
                'isMultiPlantPerFile' => false,
            );
        default:
            return array(
                'prefix'              => $importPrefix . '-',
                'datePattern'         => 'Ymd',
                'extension'           => '.csv',
                'isMultiPlantPerFile' => false,
            );
    }
}

/**
 * Safely read non-empty trimmed lines from a plain text import file (no die(), size-bounded).
 *
 * @return array{ok: bool, lines: array<int, string>, error: string}
 */
function readSafePlainImportLines(string $filePath): array
{
    if (!is_file($filePath) || !is_readable($filePath) || is_link($filePath)) {
        return array('ok' => false, 'lines' => array(), 'error' => 'unreadable');
    }
    $size = @filesize($filePath);
    if ($size === false || $size > ZONPHP_MAX_IMPORT_FILE_BYTES) {
        return array('ok' => false, 'lines' => array(), 'error' => 'size_exceeded');
    }
    if ($size === 0) {
        return array('ok' => true, 'lines' => array(), 'error' => '');
    }
    $content = @file_get_contents($filePath);
    if ($content === false) {
        return array('ok' => false, 'lines' => array(), 'error' => 'read_failed');
    }
    if (substr($content, 0, 3) === "\xEF\xBB\xBF") {
        $content = substr($content, 3);
    }
    $rawLines = preg_split('/\r\n|\n|\r/', $content);
    if (!is_array($rawLines)) {
        return array('ok' => false, 'lines' => array(), 'error' => 'split_failed');
    }
    $lines = array();
    foreach ($rawLines as $line) {
        $trimmed = trim($line);
        if ($trimmed !== '') {
            $lines[] = $trimmed;
        }
    }
    return array('ok' => true, 'lines' => $lines, 'error' => '');
}

/**
 * Parse a single import file for one plant and return normalized DB rows.
 * Pass $lastImportDate = null to parse all valid rows (for backfill/reconcile).
 *
 * @return array{status: string, rows: array<int, array<string, mixed>>, rowCount: int, finalKwh: float, error: string}
 */
function parseImportFileForPlant(
    string $importer,
    string $filePath,
    string $plantName,
    array $plant,
    array $params,
    ?string $lastImportDate = null,
    int $inverterIndex = 0,
    ?array &$sharedParseCache = null
): array {
    if (!is_file($filePath) || !is_readable($filePath) || is_link($filePath)) {
        return array('status' => 'error', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => 'unreadable');
    }
    $size = @filesize($filePath);
    if ($size === false || $size > ZONPHP_MAX_IMPORT_FILE_BYTES) {
        return array('status' => 'error', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => 'size_exceeded');
    }
    if ($size === 0) {
        return array('status' => 'empty', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => '');
    }

    $convertToUtc = !empty($params['importLocalDateAsUTC']);
    $timeZone = isset($params['timeZone']) ? (string)$params['timeZone'] : 'UTC';
    $importDateFormat = isset($plant['importDateFormat']) ? (string)$plant['importDateFormat'] : 'd-m-Y H:i:s';
    $isExplicitDateFormat = !empty($plant['importDateFormatExplicit']);
    $lastImportTs = ($lastImportDate !== null && $lastImportDate !== '' && $lastImportDate !== NODATE)
        ? strtotime($lastImportDate)
        : false;

    if ($importer === 'sunny_explorer' || $importer === 'sunny_explorer_multi' || $importer === 'sunny_explorer_multi_cumulated') {
        $cacheKey = $filePath . '|' . $importDateFormat . '|' . ($isExplicitDateFormat ? '1' : '0');
        if (is_array($sharedParseCache) && isset($sharedParseCache[$cacheKey])) {
            $parsed = $sharedParseCache[$cacheKey];
        } else {
            $lines = readSunnyExplorerLines($filePath);
            if (count($lines) === 0) {
                return array('status' => 'empty', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => '');
            }
            $parsed = parseSunnyExplorerCsv($lines, $importDateFormat, $isExplicitDateFormat, $convertToUtc, $timeZone);
            if (is_array($sharedParseCache)) {
                $sharedParseCache[$cacheKey] = $parsed;
            }
        }

        $precision = $parsed['meta']['precision'];
        $dbValues = array();

        if ($importer === 'sunny_explorer_multi_cumulated') {
            $converterCounter = (int)$parsed['meta']['converterCount'];
            if ($converterCounter < 1) {
                return array('status' => 'empty', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => '');
            }
            $sumMinkWhCounter = null;
            foreach ($parsed['rows'] as $row) {
                $sumKwh = 0.0;
                $sumWatt = 0.0;
                $allValid = true;
                for ($i = 0; $i < $converterCounter; $i++) {
                    if (!isset($row['inverters'][$i])
                        || $row['inverters'][$i]['kwh'] === null
                        || $row['inverters'][$i]['watt'] === null
                    ) {
                        $allValid = false;
                        break;
                    }
                    $sumKwh += $row['inverters'][$i]['kwh'];
                    $sumWatt += $row['inverters'][$i]['watt'];
                }
                if (!$allValid) {
                    continue;
                }
                if ($sumMinkWhCounter === null) {
                    $sumMinkWhCounter = $sumKwh;
                }
                $sumWatt = round($sumWatt, 3);
                if ($sumWatt <= 0 || !is_finite($sumWatt)) {
                    continue;
                }
                if ($lastImportTs !== false && $row['unixTimestamp'] <= $lastImportTs) {
                    continue;
                }
                $cumKwh = round($sumKwh - $sumMinkWhCounter, $precision);
                if (!is_finite($cumKwh)) {
                    continue;
                }
                $dbValues[] = array(
                    'name'          => $plantName,
                    'timestamp'     => $row['timestamp'],
                    'watt'          => $sumWatt,
                    'cummulatedkWh' => $cumKwh,
                );
            }
        } else {
            $idx = ($importer === 'sunny_explorer_multi') ? $inverterIndex : 0;
            $minkWhCounter = null;
            foreach ($parsed['rows'] as $row) {
                if (!isset($row['inverters'][$idx])) {
                    continue;
                }
                $currentKwh = $row['inverters'][$idx]['kwh'];
                $currentWatt = $row['inverters'][$idx]['watt'];
                if ($currentKwh === null || $currentWatt === null) {
                    continue;
                }
                if ($minkWhCounter === null) {
                    $minkWhCounter = $currentKwh;
                }
                $currentWatt = round($currentWatt, 3);
                if ($currentWatt <= 0 || !is_finite($currentWatt)) {
                    continue;
                }
                if ($lastImportTs !== false && $row['unixTimestamp'] <= $lastImportTs) {
                    continue;
                }
                $cumKwh = round($currentKwh - $minkWhCounter, $precision);
                if (!is_finite($cumKwh)) {
                    continue;
                }
                $dbValues[] = array(
                    'name'          => $plantName,
                    'timestamp'     => $row['timestamp'],
                    'watt'          => $currentWatt,
                    'cummulatedkWh' => $cumKwh,
                );
            }
        }

        return finalizeParsedRowsResult($dbValues);
    }

    if ($importer === 'sunny_webbox_csv' || $importer === 'sunny_webbox_csv_ta') {
        $read = readSafePlainImportLines($filePath);
        if (!$read['ok']) {
            return array('status' => 'error', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => $read['error']);
        }
        $lines = $read['lines'];
        if (count($lines) === 0) {
            return array('status' => 'empty', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => '');
        }

        $isTa = ($importer === 'sunny_webbox_csv_ta');
        $wattCol = 23;
        $kwhCol = 15;
        $dbValues = array();
        $minkWhCounter = null;
        $lineCounter = 0;

        foreach ($lines as $line) {
            $lineCounter++;
            if ($lineCounter === 8 && !$isExplicitDateFormat) {
                $importDateFormat = parseImportDateTimeFormat($line, $importDateFormat);
            }
            if ($lineCounter <= 8) {
                continue;
            }
            $lineValues = explode(';', $line);
            if (count($lineValues) <= 2) {
                continue;
            }

            $dateFromCsv = trim($lineValues[0]);
            if ($convertToUtc) {
                $convertedDate = convertLocalDateTime($dateFromCsv, $importDateFormat, true);
            } else {
                $convertedDate = $dateFromCsv;
            }
            $ts = convertToUnixTimestamp($convertedDate);
            if ($ts === '0' || !is_numeric($ts) || (int)$ts <= 0) {
                continue;
            }
            $unixTs = (int)$ts;
            $currentTimeStamp = date('Y-m-d H:i:s', $unixTs);

            if ($isTa && $currentTimeStamp < '2013-12-09 23:59:59') {
                $wattCol = 5;
                $kwhCol = 1;
            }
            if (!isset($lineValues[$kwhCol]) || !isset($lineValues[$wattCol])) {
                continue;
            }

            $kwhStr = trim(str_replace(',', '.', $lineValues[$kwhCol]));
            if ($kwhStr === '' || !is_numeric($kwhStr)) {
                continue;
            }
            $currentKwh = (float)$kwhStr;
            if (!is_finite($currentKwh)) {
                continue;
            }
            if ($minkWhCounter === null || $currentKwh < $minkWhCounter) {
                $minkWhCounter = $currentKwh;
            }

            $wattStr = trim(str_replace(',', '.', $lineValues[$wattCol]));
            $currentWatt = ($wattStr !== '' && is_numeric($wattStr)) ? (float)$wattStr : 0.0;
            if ($currentWatt <= 0 || !is_finite($currentWatt)) {
                continue;
            }
            if ($lastImportTs !== false && $unixTs <= $lastImportTs) {
                continue;
            }

            $cumKwh = round($currentKwh - $minkWhCounter, 3);
            $dbValues[] = array(
                'name'          => $plantName,
                'timestamp'     => $currentTimeStamp,
                'watt'          => round($currentWatt, 3),
                'cummulatedkWh' => $cumKwh,
            );
        }

        return finalizeParsedRowsResult($dbValues);
    }

    if ($importer === 'import_json') {
        $read = readSafePlainImportLines($filePath);
        if (!$read['ok']) {
            return array('status' => 'error', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => $read['error']);
        }
        $lines = $read['lines'];
        if (count($lines) === 0) {
            return array('status' => 'empty', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => '');
        }

        $dbValues = array();
        $lineCounter = 0;
        foreach ($lines as $line) {
            $lineCounter++;
            if ($lineCounter <= 1) {
                continue;
            }
            $val1 = substr($line, 9, -1);
            if ($val1 === false || strlen($val1) < 19) {
                continue;
            }
            $valdate = substr($val1, 0, 17);
            $valValues = substr($val1, 18);
            $lineValues = explode(';', $valValues);
            if (count($lineValues) <= 4) {
                continue;
            }

            $newDateTime = DateTime::createFromFormat('!d.m.y H:i:s', $valdate);
            if ($newDateTime === false) {
                continue;
            }
            $formattedDate = $newDateTime->format('Y-m-d H:i:s');
            if ($convertToUtc) {
                $convertedDate = convertLocalDateTime($formattedDate, 'Y-m-d H:i:s', true);
            } else {
                $convertedDate = $formattedDate;
            }
            $ts = convertToUnixTimestamp($convertedDate);
            if ($ts === '0' || !is_numeric($ts) || (int)$ts <= 0) {
                continue;
            }
            $unixTs = (int)$ts;
            $currentTimeStamp = date('Y-m-d H:i:s', $unixTs);

            $kwhStr = trim(str_replace(',', '.', $lineValues[2]));
            $wattStr = trim(str_replace(',', '.', $lineValues[0]));
            if ($kwhStr === '' || !is_numeric($kwhStr) || $wattStr === '' || !is_numeric($wattStr)) {
                continue;
            }
            $currentWatt = (float)$wattStr;
            $cumKwh = round(((float)$kwhStr) / 1000.0, 3);
            if ($currentWatt <= 0 || !is_finite($currentWatt) || !is_finite($cumKwh)) {
                continue;
            }
            if ($lastImportTs !== false && $unixTs <= $lastImportTs) {
                continue;
            }

            $dbValues[] = array(
                'name'          => $plantName,
                'timestamp'     => $currentTimeStamp,
                'watt'          => round($currentWatt, 3),
                'cummulatedkWh' => $cumKwh,
            );
        }

        return finalizeParsedRowsResult($dbValues);
    }

    return array('status' => 'error', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => 'unsupported_importer');
}

/**
 * Deduplicate/sort parsed rows by timestamp and summarize count + final daily kWh.
 *
 * @return array{status: string, rows: array<int, array<string, mixed>>, rowCount: int, finalKwh: float, error: string}
 */
function finalizeParsedRowsResult(array $dbValues): array
{
    if (count($dbValues) === 0) {
        return array('status' => 'empty', 'rows' => array(), 'rowCount' => 0, 'finalKwh' => 0.0, 'error' => '');
    }

    // Deduplicate by timestamp keeping first occurrence (matches INSERT IGNORE behavior)
    $byTs = array();
    foreach ($dbValues as $row) {
        $ts = (string)$row['timestamp'];
        if (!isset($byTs[$ts])) {
            $byTs[$ts] = $row;
        }
    }
    ksort($byTs);
    $uniqueRows = array_values($byTs);
    $lastRow = $uniqueRows[count($uniqueRows) - 1];

    return array(
        'status'   => 'ok',
        'rows'     => $uniqueRows,
        'rowCount' => count($uniqueRows),
        'finalKwh' => (float)$lastRow['cummulatedkWh'],
        'error'    => '',
    );
}

/**
 * Layer 1: Import late-arriving missing CSV files within the sliding lookback window.
 * Returns number of days imported.
 */
function runModernImporterLookback(string $importer, $con, array $params): int
{
    if (!isSupportedModernImporter($importer)) {
        return 0;
    }
    $lookbackDays = isset($params['importLookbackDays']) ? (int)$params['importLookbackDays'] : 14;
    if ($lookbackDays <= 0 || empty($params['PLANTS'])) {
        return 0;
    }

    $useUtc = !empty($params['importLocalDateAsUTC']);
    $timeZone = isset($params['timeZone']) ? (string)$params['timeZone'] : 'UTC';
    $importedCount = 0;

    if ($importer === 'sunny_explorer_multi') {
        $plantList = array_values(array_keys($params['PLANTS']));
        foreach ($params['PLANTS'] as $folderName => $folderPlant) {
            $spec = getImporterFileSpec($importer, $folderPlant);
            $folderDir = resolveSafePlantDirectory((string)$folderName);
            if ($folderDir === null) {
                continue;
            }
            $missingByDate = array();
            foreach ($plantList as $idx => $targetPlantName) {
                $lastDate = getLastImportDateForPlant($targetPlantName, $con);
                $missing = getMissingLookbackFiles(
                    (string)$folderName,
                    $targetPlantName,
                    $lastDate,
                    $spec['prefix'],
                    $con,
                    $lookbackDays,
                    $spec['datePattern'],
                    $spec['extension']
                );
                foreach ($missing as $item) {
                    $missingByDate[$item['date']]['file'] = $item;
                    $missingByDate[$item['date']]['targets'][] = array(
                        'name'  => $targetPlantName,
                        'index' => $idx,
                    );
                }
            }

            ksort($missingByDate);
            foreach ($missingByDate as $date => $entry) {
                $file = $entry['file'];
                $sharedCache = array();
                $anyRows = false;
                foreach ($entry['targets'] as $target) {
                    $targetPlant = $params['PLANTS'][$target['name']];
                    $parsed = parseImportFileForPlant(
                        $importer,
                        $file['path'],
                        $target['name'],
                        $targetPlant,
                        $params,
                        null,
                        (int)$target['index'],
                        $sharedCache
                    );
                    if ($parsed['status'] === 'ok' && count($parsed['rows']) > 0) {
                        $anyRows = true;
                        if (replaceDayData($target['name'], $date, $parsed['rows'], $con, $useUtc, $timeZone)) {
                            $importedCount++;
                        }
                    }
                }
                if (!$anyRows) {
                    markEmptyLookbackFile($file['path']);
                }
            }
        }
        return $importedCount;
    }

    foreach ($params['PLANTS'] as $plantName => $plant) {
        $spec = getImporterFileSpec($importer, $plant);
        $lastImportDate = getLastImportDateForPlant((string)$plantName, $con);
        $missingFiles = getMissingLookbackFiles(
            (string)$plantName,
            (string)$plantName,
            $lastImportDate,
            $spec['prefix'],
            $con,
            $lookbackDays,
            $spec['datePattern'],
            $spec['extension']
        );
        foreach ($missingFiles as $file) {
            $parsed = parseImportFileForPlant($importer, $file['path'], (string)$plantName, $plant, $params, null, 0);
            if ($parsed['status'] === 'ok' && count($parsed['rows']) > 0) {
                if (replaceDayData((string)$plantName, $file['date'], $parsed['rows'], $con, $useUtc, $timeZone)) {
                    $importedCount++;
                }
            } elseif ($parsed['status'] === 'empty') {
                markEmptyLookbackFile($file['path']);
            }
        }
    }

    if ($importedCount > 0) {
        invalidateSessionDateCache();
    }
    return $importedCount;
}

/**
 * Scan all pending forward files (from lastImportDate onward, no 365-day cap) for modern importers.
 * Used to detect large initial/backlog imports (>= 100 files) for chunked progress execution.
 *
 * @return array<int, array{folder: string, date: string, filename: string, path: string, plants: array<int, array{name: string, index: int}>, lastImportByPlant: array<string, string>}>
 */
function collectPendingForwardFilesForImporter(string $importer, $con, array $params): array
{
    if (!isSupportedModernImporter($importer) || empty($params['PLANTS'])) {
        return array();
    }

    $todayPlusOne = (new DateTimeImmutable('tomorrow', new DateTimeZone('UTC')))->format('Y-m-d');
    $pending = array();

    if ($importer === 'sunny_explorer_multi') {
        $plantNames = array_values(array_keys($params['PLANTS']));
        $lastByPlant = array();
        $minStartDate = null;
        foreach ($plantNames as $pName) {
            $lastDate = getLastImportDateForPlant($pName, $con);
            $lastByPlant[$pName] = $lastDate;
            if ($lastDate === NODATE) {
                $minStartDate = null; // need all files from beginning
                break;
            }
            $d = substr($lastDate, 0, 10);
            if ($minStartDate === null || $d < $minStartDate) {
                $minStartDate = $d;
            }
        }
        foreach ($plantNames as $pName) {
            if (!isset($lastByPlant[$pName])) {
                $lastByPlant[$pName] = getLastImportDateForPlant($pName, $con);
            }
        }

        $targets = array();
        foreach ($plantNames as $idx => $pName) {
            $targets[] = array('name' => $pName, 'index' => $idx);
        }

        foreach ($params['PLANTS'] as $folderName => $folderPlant) {
            $spec = getImporterFileSpec($importer, $folderPlant);
            $files = scanPlantImportFiles((string)$folderName, $spec['prefix'], $spec['datePattern'], $spec['extension'], $minStartDate, $todayPlusOne);
            foreach ($files as $file) {
                $pending[] = array(
                    'folder'            => (string)$folderName,
                    'date'              => $file['date'],
                    'filename'          => $file['filename'],
                    'path'              => $file['path'],
                    'plants'            => $targets,
                    'lastImportByPlant' => $lastByPlant,
                );
            }
        }
        return $pending;
    }

    foreach ($params['PLANTS'] as $plantName => $plant) {
        $spec = getImporterFileSpec($importer, $plant);
        $lastImportDate = getLastImportDateForPlant((string)$plantName, $con);
        $fromDate = ($lastImportDate === NODATE) ? null : substr($lastImportDate, 0, 10);
        $files = scanPlantImportFiles((string)$plantName, $spec['prefix'], $spec['datePattern'], $spec['extension'], $fromDate, $todayPlusOne);
        foreach ($files as $file) {
            $pending[] = array(
                'folder'            => (string)$plantName,
                'date'              => $file['date'],
                'filename'          => $file['filename'],
                'path'              => $file['path'],
                'plants'            => array(array('name' => (string)$plantName, 'index' => 0)),
                'lastImportByPlant' => array((string)$plantName => $lastImportDate),
            );
        }
    }

    return $pending;
}
