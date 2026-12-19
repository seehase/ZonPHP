<?php
global $con, $params;

require_once ROOT_DIR . '/inc/sunny_explorer_parser.php';

// Loop over all plants and import each plant separately
foreach ($params['PLANTS'] as $name => $plant) {
    $lastImportDate = getLastImportDateForPlant($name, $con);
    $files_to_import = getFilesToImport($name, $lastImportDate, $plant['importPrefix'] . "-");
    $importDateFormat = $plant['importDateFormat'];
    $isExplicitDateFormat = !empty($plant['importDateFormatExplicit']);
    addDebugInfo("sunny_explorer_multi_cumulated: LastStartImportDate: $lastImportDate - ImportFilesCount: " . count($files_to_import));

    foreach ($files_to_import as $import_filename) {
        addDebugInfo("sunny_explorer_multi_cumulated: importFile: $import_filename");
        $importData = readSunnyExplorerLines($import_filename);
        $dbValues = mapLinesToDBValues($importData, $name, $lastImportDate, $importDateFormat, $isExplicitDateFormat);
        prepareAndInsertData($dbValues, $con);
    }
}

function mapLinesToDBValues(
    array $lines,
    string $name,
    $lastImportDate,
    $importDateFormat,
    bool $isExplicitDateFormat = false
): array {
    global $params;

    $dbValues = array();
    if (count($lines) === 0) {
        return $dbValues;
    }

    $convertToUtc = !empty($params['importLocalDateAsUTC']);
    $timeZone = isset($params['timeZone']) ? (string) $params['timeZone'] : 'UTC';
    $parsed = parseSunnyExplorerCsv($lines, (string) $importDateFormat, $isExplicitDateFormat, $convertToUtc, $timeZone);

    $converterCounter = $parsed['meta']['converterCount'];
    if ($converterCounter < 1) {
        addDebugInfo("sunny_explorer_multi_cumulated: no converter columns detected");
        return $dbValues;
    }

    $precision = $parsed['meta']['precision'];
    $lastImportTs = ($lastImportDate !== null && $lastImportDate !== '') ? strtotime((string) $lastImportDate) : false;
    $sumMinkWhCounter = null;

    foreach ($parsed['rows'] as $row) {
        $sumCurrentkWhCounter = 0.0;
        $sumCurrentWatt = 0.0;
        $allValid = true;

        for ($i = 0; $i < $converterCounter; $i++) {
            if (!isset($row['inverters'][$i])
                || $row['inverters'][$i]['kwh'] === null
                || $row['inverters'][$i]['watt'] === null
            ) {
                $allValid = false;
                break;
            }
            $sumCurrentkWhCounter += $row['inverters'][$i]['kwh'];
            $sumCurrentWatt += $row['inverters'][$i]['watt'];
        }

        if (!$allValid) {
            continue;
        }

        if ($sumMinkWhCounter === null) {
            $sumMinkWhCounter = $sumCurrentkWhCounter;
        }

        $sumCurrentWatt = round($sumCurrentWatt, 3);
        if ($sumCurrentWatt <= 0) {
            continue;
        }

        if ($lastImportTs !== false && $row['unixTimestamp'] <= $lastImportTs) {
            continue;
        }

        $cummulatedkWh = round($sumCurrentkWhCounter - $sumMinkWhCounter, $precision);
        $dbValues[] = array(
            'name'          => $name,
            'timestamp'     => $row['timestamp'],
            'watt'          => $sumCurrentWatt,
            'cummulatedkWh' => $cummulatedkWh,
        );
    }

    addDebugInfo("sunny_explorer_multi_cumulated: mapLinesToDBValues: ImportedLines: " . count($lines) . " - DataRows: " . count($dbValues));
    return $dbValues;
}
