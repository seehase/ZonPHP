<?php
global $con, $params;

require_once ROOT_DIR . '/inc/sunny_explorer_parser.php';

// Loop over all plants and import each plant separately
foreach ($params['PLANTS'] as $name => $plant) {
    $lastImportDate = getLastImportDateForPlant($name, $con);
    $files_to_import = getFilesToImport($name, $lastImportDate, $plant['importPrefix'] . "-");
    $importDateFormat = $plant['importDateFormat'];
    $isExplicitDateFormat = !empty($plant['importDateFormatExplicit']);
    addDebugInfo("sunny_explorer: LastStartImportDate: $lastImportDate - ImportFilesCount: " . count($files_to_import));

    foreach ($files_to_import as $import_filename) {
        addDebugInfo("sunny_explorer: importFile: $import_filename");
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

    $precision = $parsed['meta']['precision'];
    $lastImportTs = ($lastImportDate !== null && $lastImportDate !== '') ? strtotime((string) $lastImportDate) : false;
    $minkWhCounter = null;

    foreach ($parsed['rows'] as $row) {
        if (!isset($row['inverters'][0])) {
            continue;
        }

        $currentkWhCounter = $row['inverters'][0]['kwh'];
        $currentWatt = $row['inverters'][0]['watt'];
        if ($currentkWhCounter === null || $currentWatt === null) {
            continue;
        }

        if ($minkWhCounter === null) {
            $minkWhCounter = $currentkWhCounter;
        }

        $currentWatt = round($currentWatt, 3);
        if ($currentWatt <= 0) {
            continue;
        }

        if ($lastImportTs !== false && $row['unixTimestamp'] <= $lastImportTs) {
            continue;
        }

        $cummulatedkWh = round($currentkWhCounter - $minkWhCounter, $precision);
        $dbValues[] = array(
            'name'          => $name,
            'timestamp'     => $row['timestamp'],
            'watt'          => $currentWatt,
            'cummulatedkWh' => $cummulatedkWh,
        );
    }

    addDebugInfo("sunny_explorer: mapLinesToDBValues: Lines read: " . count($lines) . " - imported DataRows: " . count($dbValues));

    return $dbValues;
}
