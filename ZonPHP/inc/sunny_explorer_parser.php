<?php
/**
 * Shared resilient CSV parser for Sunny Explorer / SBFspot importers
 * (sunny_explorer.php, sunny_explorer_multi.php, sunny_explorer_multi_cumulated.php).
 */

/**
 * Safely read non-empty lines from a Sunny Explorer / SBFspot CSV file.
 * - Validates regular readable file and size cap (default 10 MB)
 * - Strips leading UTF-8 BOM
 * - Normalizes CR/LF, LF, and CR-only line endings
 * - Preserves leading tab characters (important for tab-delimited metadata rows)
 */
function readSunnyExplorerLines(string $filename, int $maxBytes = 10485760): array
{
    if (!is_file($filename) || !is_readable($filename)) {
        addDebugInfo("sunny_explorer_parser: cannot read file: $filename");
        return array();
    }

    $size = filesize($filename);
    if ($size === false || $size === 0) {
        addDebugInfo("sunny_explorer_parser: empty file skipped: $filename");
        return array();
    }
    if ($size > $maxBytes) {
        addDebugInfo("sunny_explorer_parser: file exceeds size limit ($size > $maxBytes bytes): $filename");
        return array();
    }

    $content = file_get_contents($filename);
    if ($content === false) {
        addDebugInfo("sunny_explorer_parser: failed to read file contents: $filename");
        return array();
    }

    // Strip UTF-8 BOM if present
    if (strncmp($content, "\xEF\xBB\xBF", 3) === 0) {
        $content = substr($content, 3);
    }

    $rawLines = preg_split('/\r\n|\n|\r/', $content);
    if ($rawLines === false) {
        return array();
    }

    $lines = array();
    foreach ($rawLines as $line) {
        if (trim($line) === '') {
            continue;
        }
        $lines[] = $line;
    }

    addDebugInfo("sunny_explorer_parser: read " . count($lines) . " non-empty lines from $filename");
    return $lines;
}

/**
 * Parse an Excel/Sunny Explorer `sep=<char>` directive line.
 * Returns the single-character delimiter or null if the line is not a sep= directive.
 */
function parseSunnyExplorerSepDirective(string $line): ?string
{
    if (!preg_match('/^\s*sep=(.+)$/i', $line, $matches)) {
        return null;
    }

    $raw = $matches[1];
    if ($raw === "\t" || strtolower(trim($raw)) === '\t') {
        return "\t";
    }
    if ($raw === ' ') {
        return ' ';
    }

    $trimmed = trim($raw);
    if (strlen($trimmed) === 3 && (($trimmed[0] === '"' && $trimmed[2] === '"') || ($trimmed[0] === "'" && $trimmed[2] === "'"))) {
        $trimmed = $trimmed[1];
    }

    if (strlen($trimmed) === 1) {
        return $trimmed;
    }

    return null;
}

/**
 * Parse pipe-delimited Sunny Explorer / SBFspot metadata header, e.g.:
 * Version CSV1|Tool SE|Linebreaks CR/LF|Delimiter semicolon|Decimalpoint comma|Precision 3
 *
 * Returns an associative array of parsed metadata keys, or null if not a metadata header.
 */
function parseSunnyExplorerMetaHeader(string $line): ?array
{
    if (strpos($line, '|') === false) {
        return null;
    }

    $delimiterMap = array(
        'semicolon' => ';',
        'comma'     => ',',
        'tab'       => "\t",
        'pipe'      => '|',
        'space'     => ' ',
    );

    $decimalMap = array(
        'comma'  => ',',
        'dot'    => '.',
        'point'  => '.',
        'period' => '.',
        ','      => ',',
        '.'      => '.',
    );

    $meta = array();
    $recognized = false;
    $segments = explode('|', $line);

    foreach ($segments as $segment) {
        $segment = trim($segment);
        if ($segment === '') {
            continue;
        }
        $parts = preg_split('/\s+/', $segment, 2);
        if ($parts === false || count($parts) < 2) {
            continue;
        }

        $key = strtolower(trim($parts[0]));
        $val = trim($parts[1]);
        $valLower = strtolower($val);

        switch ($key) {
            case 'version':
                $meta['version'] = $val;
                $recognized = true;
                break;
            case 'tool':
                $meta['tool'] = $val;
                $recognized = true;
                break;
            case 'linebreaks':
                $meta['linebreaks'] = $val;
                $recognized = true;
                break;
            case 'delimiter':
                if (isset($delimiterMap[$valLower])) {
                    $meta['delimiter'] = $delimiterMap[$valLower];
                    $recognized = true;
                } elseif (strlen($val) === 1) {
                    $meta['delimiter'] = $val;
                    $recognized = true;
                }
                break;
            case 'decimalpoint':
                if (isset($decimalMap[$valLower])) {
                    $meta['decimalPoint'] = $decimalMap[$valLower];
                    $recognized = true;
                }
                break;
            case 'precision':
                if (ctype_digit($val)) {
                    $precision = (int) $val;
                    if ($precision >= 0 && $precision <= 9) {
                        $meta['precision'] = $precision;
                        $recognized = true;
                    }
                }
                break;
        }
    }

    return $recognized ? $meta : null;
}

/**
 * Check whether a CSV line is an explicit comment line (# or //).
 * Note: lines starting with `;` are NOT treated as comments here because `;` is the
 * standard CSV delimiter for empty-first-column metadata rows (e.g. `;SN: 2100494125;...`).
 */
function isSunnyExplorerCommentLine(string $line): bool
{
    $trimmed = ltrim($line, ' ');
    return strncmp($trimmed, '#', 1) === 0 || strncmp($trimmed, '//', 2) === 0;
}

/**
 * Fallback delimiter detection used only when neither `sep=` nor `Delimiter` header is present.
 */
function detectSunnyExplorerDelimiterFallback(array $lines, int $startIndex = 0): string
{
    $candidates = array(';', "\t", ',');
    $scores = array(';' => 0, "\t" => 0, ',' => 0);
    $checked = 0;
    $total = count($lines);

    for ($i = $startIndex; $i < $total && $checked < 20; $i++) {
        $line = $lines[$i];
        if (isSunnyExplorerCommentLine($line)) {
            continue;
        }
        $checked++;
        foreach ($candidates as $cand) {
            $cols = str_getcsv($line, $cand, '"', '');
            if (count($cols) >= 3) {
                $scores[$cand]++;
            }
        }
    }

    // Prefer ';' when tied with ',' (European decimal commas can otherwise look like separators)
    $best = ';';
    $bestScore = $scores[';'];
    foreach (array("\t", ',') as $cand) {
        if ($scores[$cand] > $bestScore) {
            $best = $cand;
            $bestScore = $scores[$cand];
        }
    }

    return $best;
}

/**
 * Convert a Sunny Explorer / SBFspot date-time pattern (e.g. "dd.MM.yyyy HH:mm:ss")
 * into a PHP DateTime format string (e.g. "d.m.Y H:i:s").
 * Returns null if the input does not look like a date-time format specification.
 */
function convertSunnyExplorerDatePatternToPhpFormat(string $pattern): ?string
{
    $pattern = trim($pattern);
    if ($pattern === '' || preg_match('/\d/', $pattern)) {
        return null;
    }

    // Must contain only valid date/time format tokens and standard separators
    $stripped = preg_replace('/(yyyy|YYYY|yy|YY|dd|DD|MM|HH|hh|mm|ss|tt|[dMHh])/', '', $pattern);
    $stripped = preg_replace('/[\.\-\/\:\s\'T]/', '', (string) $stripped);
    if ($stripped !== '') {
        return null;
    }

    // Require year, month, and day tokens to avoid matching arbitrary short text
    $hasYear = preg_match('/(yyyy|YYYY|yy|YY)/', $pattern) === 1;
    $hasMonth = preg_match('/(MM|M)/', $pattern) === 1;
    $hasDay = preg_match('/(dd|DD|d)/', $pattern) === 1;
    if (!$hasYear || !$hasMonth || !$hasDay) {
        return null;
    }

    // Escape ISO literal 'T' between date and time (e.g. yyyy-MM-ddTHH:mm:ss or yyyy-MM-dd'T'HH:mm:ss)
    $normalized = preg_replace("/(?<=[ydmYDM])'?T'?(?=[Hh])/", '\\\\T', $pattern);

    $tokenMap = array(
        'yyyy' => 'Y',
        'YYYY' => 'Y',
        'yy'   => 'y',
        'YY'   => 'y',
        'dd'   => 'd',
        'DD'   => 'd',
        'MM'   => 'm',
        'HH'   => 'H',
        'hh'   => 'h',
        'mm'   => 'i',
        'ss'   => 's',
        'tt'   => 'A',
        'd'    => 'j',
        'M'    => 'n',
        'H'    => 'G',
        'h'    => 'g',
    );

    return strtr((string) $normalized, $tokenMap);
}

/**
 * Look up unit conversion factor.
 * - kind 'energy' converts to kWh (default 1.0 for kWh)
 * - kind 'power'  converts to W   (default 1000.0 for kW)
 */
function parseSunnyExplorerUnitScale(string $unit, string $kind): ?float
{
    $normalized = strtolower(trim($unit));
    if ($kind === 'energy') {
        $map = array(
            'wh'  => 0.001,
            'kwh' => 1.0,
            'mwh' => 1000.0,
        );
        return $map[$normalized] ?? null;
    }

    if ($kind === 'power') {
        $map = array(
            'w'     => 1.0,
            'watt'  => 1.0,
            'watts' => 1.0,
            'kw'    => 1000.0,
            'mw'    => 1000000.0,
        );
        return $map[$normalized] ?? null;
    }

    return null;
}

/**
 * Check whether columns 1..N of a row contain recognized electrical energy/power units.
 */
function isSunnyExplorerUnitRow(array $cols): bool
{
    $count = count($cols);
    if ($count < 3) {
        return false;
    }

    $recognizedUnits = 0;
    for ($i = 1; $i < $count; $i++) {
        $cell = (string) $cols[$i];
        if (parseSunnyExplorerUnitScale($cell, 'energy') !== null || parseSunnyExplorerUnitScale($cell, 'power') !== null) {
            $recognizedUnits++;
        }
    }

    return $recognizedUnits >= 2;
}

/**
 * Strictly parse a date-time string using an explicit PHP DateTime format.
 * Uses the '!' format prefix so omitted time components (e.g. seconds in "d.m.Y H:i")
 * deterministically zero out instead of inheriting current clock seconds.
 *
 * Returns ['timestamp' => 'Y-m-d H:i:s', 'unixTimestamp' => int] or null on failure.
 */
function parseSunnyExplorerDateTime(string $rawDate, string $dateFormat, bool $convertToUtc, string $timeZone): ?array
{
    $rawDate = trim($rawDate);
    $dateFormat = ltrim(trim($dateFormat), '!');
    if ($rawDate === '' || $dateFormat === '') {
        return null;
    }

    try {
        $sourceTz = new DateTimeZone($convertToUtc ? $timeZone : 'UTC');
    } catch (Exception $e) {
        addDebugInfo("sunny_explorer_parser: invalid timezone '$timeZone', falling back to UTC");
        $sourceTz = new DateTimeZone('UTC');
    }

    $dt = DateTime::createFromFormat('!' . $dateFormat, $rawDate, $sourceTz);
    if ($dt === false) {
        return null;
    }

    $errors = DateTime::getLastErrors();
    if ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0)) {
        return null;
    }

    if ($convertToUtc) {
        $dt->setTimezone(new DateTimeZone('UTC'));
    }

    $timestamp = $dt->format('Y-m-d H:i:s');
    $unixTimestamp = strtotime($timestamp);
    if ($unixTimestamp === false) {
        return null;
    }

    return array(
        'timestamp'     => $timestamp,
        'unixTimestamp' => $unixTimestamp,
    );
}

/**
 * Parse and validate a numeric CSV cell according to the detected decimal point.
 * Returns a finite float or null if empty/invalid.
 */
function parseSunnyExplorerNumber(string $rawValue, string $decimalPoint): ?float
{
    $val = trim($rawValue);
    if ($val === '') {
        return null;
    }

    if ($decimalPoint === ',') {
        if (strpos($val, ',') !== false && strpos($val, '.') !== false) {
            $val = str_replace('.', '', $val);
        }
        $val = str_replace(',', '.', $val);
    } else {
        if (strpos($val, ',') !== false && preg_match('/^[+-]?\d{1,3}(,\d{3})+(\.\d+)?$/', $val)) {
            $val = str_replace(',', '', $val);
        }
    }

    if (!is_numeric($val)) {
        return null;
    }

    $num = (float) $val;
    if (!is_finite($num)) {
        return null;
    }

    return $num;
}

/**
 * Parse Sunny Explorer / SBFspot CSV lines into normalized metadata and data rows.
 *
 * Date format resolution priority (no ambiguous data-row autodetection):
 *   1. Explicit `importDateFormat` from parameters.php (`$isExplicitDateFormat === true`) always wins.
 *   2. Otherwise, date-time pattern parsed from the CSV's format/unit header row.
 *
 * @param array  $lines                Non-empty CSV lines (from readSunnyExplorerLines or legacy readImportFile)
 * @param string $configuredDateFormat Configured or default importDateFormat
 * @param bool   $isExplicitDateFormat True when user explicitly set importDateFormat in parameters.php
 * @param bool   $convertToUtc         Whether to convert local CSV timestamps to UTC
 * @param string $timeZone             Plant local timezone (used when $convertToUtc is true)
 * @return array{meta: array, rows: array}
 */
function parseSunnyExplorerCsv(
    array $lines,
    string $configuredDateFormat,
    bool $isExplicitDateFormat,
    bool $convertToUtc,
    string $timeZone
): array {
    $delimiter = null;
    $delimiterFromSep = false;
    $decimalPoint = null;
    $precision = 3;
    $linebreaks = null;
    $tool = null;

    $activeDateFormat = $isExplicitDateFormat ? trim($configuredDateFormat) : null;
    $dateFormatSource = $isExplicitDateFormat ? 'explicit' : 'none';
    $converterCount = 0;
    $unitScales = array();
    $dataStarted = false;
    $rows = array();
    $skippedLines = 0;

    // Pass 1: Read file-level preamble directives (sep= and Version|...|Delimiter|Decimalpoint|Precision)
    $bodyStartIndex = 0;
    $lineCount = count($lines);
    for ($i = 0; $i < $lineCount; $i++) {
        $line = $lines[$i];
        if (isSunnyExplorerCommentLine($line)) {
            $skippedLines++;
            $bodyStartIndex = $i + 1;
            continue;
        }

        $sep = parseSunnyExplorerSepDirective($line);
        if ($sep !== null) {
            $delimiter = $sep;
            $delimiterFromSep = true;
            $skippedLines++;
            $bodyStartIndex = $i + 1;
            continue;
        }

        $meta = parseSunnyExplorerMetaHeader($line);
        if ($meta !== null) {
            if (isset($meta['delimiter'])) {
                if ($delimiterFromSep && $delimiter !== $meta['delimiter']) {
                    addDebugInfo("sunny_explorer_parser: delimiter mismatch between sep=('$delimiter') and header ('{$meta['delimiter']}'); keeping sep=");
                } elseif (!$delimiterFromSep) {
                    $delimiter = $meta['delimiter'];
                }
            }
            if (isset($meta['decimalPoint'])) {
                $decimalPoint = $meta['decimalPoint'];
            }
            if (isset($meta['precision'])) {
                $precision = $meta['precision'];
            }
            if (isset($meta['linebreaks'])) {
                $linebreaks = $meta['linebreaks'];
            }
            if (isset($meta['tool'])) {
                $tool = $meta['tool'];
            }
            $skippedLines++;
            $bodyStartIndex = $i + 1;
            continue;
        }

        // Reached first non-directive line
        break;
    }

    if ($delimiter === null) {
        $delimiter = detectSunnyExplorerDelimiterFallback($lines, $bodyStartIndex);
    }
    if ($decimalPoint === null) {
        $decimalPoint = ($delimiter === ',') ? '.' : ',';
    }

    // Pass 2: Parse header/column definitions and data rows dynamically (no fixed line skip)
    for ($i = $bodyStartIndex; $i < $lineCount; $i++) {
        $line = $lines[$i];
        $lineNo = $i + 1;

        if (isSunnyExplorerCommentLine($line)) {
            $skippedLines++;
            continue;
        }

        $cols = str_getcsv($line, $delimiter, '"', '');
        // Trim trailing empty cells caused by trailing delimiters
        while (count($cols) > 0 && trim((string) end($cols)) === '') {
            array_pop($cols);
        }

        if (count($cols) === 0) {
            $skippedLines++;
            continue;
        }

        $col0 = trim((string) $cols[0]);

        // Empty first column indicates inverter metadata rows (e.g. ;SN: ..., ;Metering.TotWhOut;..., ;Counter;Analog)
        if ($col0 === '') {
            $skippedLines++;
            continue;
        }

        // Detect format & unit definition row before data starts (e.g. dd.MM.yyyy HH:mm;kWh;kW)
        if (!$dataStarted) {
            $headerDateFormat = convertSunnyExplorerDatePatternToPhpFormat($col0);
            $isUnitRow = isSunnyExplorerUnitRow($cols);

            if ($headerDateFormat !== null || $isUnitRow) {
                if (!$isExplicitDateFormat && $headerDateFormat !== null) {
                    $activeDateFormat = $headerDateFormat;
                    $dateFormatSource = 'header';
                    addDebugInfo("sunny_explorer_parser: parsed date format from CSV header: '$col0' -> '$activeDateFormat'");
                } elseif ($isExplicitDateFormat && $headerDateFormat !== null) {
                    addDebugInfo("sunny_explorer_parser: using explicit importDateFormat '$activeDateFormat' (ignoring CSV header '$col0')");
                }

                $pairCount = intdiv(count($cols) - 1, 2);
                if ($pairCount > 0) {
                    $converterCount = $pairCount;
                    $unitScales = array();
                    for ($inv = 0; $inv < $pairCount; $inv++) {
                        $energyUnit = trim((string) ($cols[($inv * 2) + 1] ?? ''));
                        $powerUnit = trim((string) ($cols[($inv * 2) + 2] ?? ''));
                        $energyScale = parseSunnyExplorerUnitScale($energyUnit, 'energy');
                        $powerScale = parseSunnyExplorerUnitScale($powerUnit, 'power');

                        $unitScales[$inv] = array(
                            'energy'     => $energyScale ?? 1.0,
                            'power'      => $powerScale ?? 1000.0,
                            'energyUnit' => $energyUnit,
                            'powerUnit'  => $powerUnit,
                        );
                    }
                }

                $skippedLines++;
                continue;
            }
        }

        // No active date format yet: skip pre-header descriptive lines (e.g. unprefixed "Gesamtertrag;Leistung")
        if ($activeDateFormat === null || $activeDateFormat === '') {
            $skippedLines++;
            continue;
        }

        $parsedDate = parseSunnyExplorerDateTime($col0, $activeDateFormat, $convertToUtc, $timeZone);
        if ($parsedDate === null) {
            if ($dataStarted) {
                addDebugInfo("sunny_explorer_parser: skip line $lineNo, invalid date '$col0' for format '$activeDateFormat'");
            }
            $skippedLines++;
            continue;
        }

        $dataStarted = true;
        $rowPairCount = intdiv(count($cols) - 1, 2);
        if ($converterCount === 0 && $rowPairCount > 0) {
            $converterCount = $rowPairCount;
        }

        $pairsToRead = max($converterCount, $rowPairCount);
        $inverters = array();
        for ($inv = 0; $inv < $pairsToRead; $inv++) {
            $rawEnergy = isset($cols[($inv * 2) + 1]) ? (string) $cols[($inv * 2) + 1] : '';
            $rawPower = isset($cols[($inv * 2) + 2]) ? (string) $cols[($inv * 2) + 2] : '';

            $energyNum = parseSunnyExplorerNumber($rawEnergy, $decimalPoint);
            $powerNum = parseSunnyExplorerNumber($rawPower, $decimalPoint);

            $energyScale = $unitScales[$inv]['energy'] ?? 1.0;
            $powerScale = $unitScales[$inv]['power'] ?? 1000.0;

            $inverters[$inv] = array(
                'kwh'  => ($energyNum !== null) ? ($energyNum * $energyScale) : null,
                'watt' => ($powerNum !== null) ? ($powerNum * $powerScale) : null,
            );
        }

        $rows[] = array(
            'timestamp'     => $parsedDate['timestamp'],
            'unixTimestamp' => $parsedDate['unixTimestamp'],
            'inverters'     => $inverters,
        );
    }

    if ($activeDateFormat === null || $activeDateFormat === '') {
        addDebugInfo("sunny_explorer_parser: no date format header found in CSV and no explicit importDateFormat set; configure [plant][importDateFormat] in parameters.php");
    }

    $delimLabel = ($delimiter === "\t") ? 'TAB' : $delimiter;
    addDebugInfo(
        "sunny_explorer_parser: delim='$delimLabel' dec='$decimalPoint' prec=$precision "
        . "dateFmt='" . ($activeDateFormat ?? 'none') . "' ($dateFormatSource) "
        . "converters=$converterCount rows=" . count($rows) . " skipped=$skippedLines"
    );

    return array(
        'meta' => array(
            'delimiter'        => $delimiter,
            'decimalPoint'     => $decimalPoint,
            'precision'        => $precision,
            'linebreaks'       => $linebreaks,
            'tool'             => $tool,
            'dateFormat'       => $activeDateFormat,
            'dateFormatSource' => $dateFormatSource,
            'converterCount'   => $converterCount,
            'units'            => $unitScales,
            'skippedLines'     => $skippedLines,
        ),
        'rows' => $rows,
    );
}
