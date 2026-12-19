<?php
global $con, $params;

require_once ROOT_DIR . '/inc/sunny_explorer_parser.php';

// Loop over all plants; only one folder should contain the CSV files with values for all converters
foreach ($params['PLANTS'] as $name => $plant) {
    $lastImportDate = getLastImportDateForPlant($name, $con);
    $files_to_import = getFilesToImport($name, $lastImportDate, $plant['importPrefix'] . "-");
    addDebugInfo("sunny_explorer_multi: LastStartImportDate: $lastImportDate - ImportFilesCount: " . count($files_to_import));

    foreach ($files_to_import as $import_filename) {
        addDebugInfo("sunny_explorer_multi: importFile: $import_filename");
        $importData = readSunnyExplorerLines($import_filename);
        $parsedCache = array();
        $index = 0;

        foreach ($params['PLANTS'] as $importName => $importPlant) {
            addDebugInfo("sunny_explorer_multi: importFile: $import_filename -> plant: $importName");
            $plantLastImportDate = getLastImportDateForPlant($importName, $con);
            $plantDateFormat = $importPlant['importDateFormat'];
            $plantIsExplicitDateFormat = !empty($importPlant['importDateFormatExplicit']);

            $cacheKey = $plantDateFormat . '|' . ($plantIsExplicitDateFormat ? '1' : '0');
            if (!isset($parsedCache[$cacheKey])) {
                $convertToUtc = !empty($params['importLocalDateAsUTC']);
                $timeZone = isset($params['timeZone']) ? (string) $params['timeZone'] : 'UTC';
                $parsedCache[$cacheKey] = parseSunnyExplorerCsv(
                    $importData,
                    (string) $plantDateFormat,
                    $plantIsExplicitDateFormat,
                    $convertToUtc,
                    $timeZone
                );
            }

            $dbValues = mapLinesToDBValues(
                $importData,
                $importName,
                $plantLastImportDate,
                $plantDateFormat,
                $index,
                $plantIsExplicitDateFormat,
                $parsedCache[$cacheKey]
            );
            prepareAndInsertData($dbValues, $con);
            $index++;
        }
    }
}

function mapLinesToDBValues(
    array $lines,
    string $name,
    $lastImportDate,
    $importDateFormat,
    $index,
    bool $isExplicitDateFormat = false,
    ?array $parsedCsv = null
): array {
    global $params;

    $dbValues = array();
    if ($parsedCsv === null && count($lines) === 0) {
        return $dbValues;
    }

    if ($parsedCsv === null) {
        $convertToUtc = !empty($params['importLocalDateAsUTC']);
        $timeZone = isset($params['timeZone']) ? (string) $params['timeZone'] : 'UTC';
        $parsedCsv = parseSunnyExplorerCsv($lines, (string) $importDateFormat, $isExplicitDateFormat, $convertToUtc, $timeZone);
    }

    $precision = $parsedCsv['meta']['precision'];
    $lastImportTs = ($lastImportDate !== null && $lastImportDate !== '') ? strtotime((string) $lastImportDate) : false;
    $minkWhCounter = null;

    foreach ($parsedCsv['rows'] as $row) {
        if (!isset($row['inverters'][$index])) {
            continue;
        }

        $currentkWhCounter = $row['inverters'][$index]['kwh'];
        $currentWatt = $row['inverters'][$index]['watt'];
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

    addDebugInfo("sunny_explorer_multi: mapLinesToDBValues: ImportedLines: " . count($lines) . " - DataRows: " . count($dbValues));
    return $dbValues;
}
