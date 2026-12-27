<?php /** @noinspection PhpUnused */

function loadParams($htmlpath): array
{
    global $params;
    $iniString = readParameterFile();
    $params = parse_ini_string($iniString, true);
    if ($params) {
        $weewxIniString = readWeewxFile();
        if (strlen($weewxIniString) > 0) {
            $weewxIni = parse_ini_string($weewxIniString, true);
            $params['weewx'] = $weewxIni['weewx'];
        }
    }

    vadidateParams($params);
    $_SESSION['params'] = $params;
    if ($params['check']['failed'] && PHP_SAPI !== 'cli' && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'validate.php') {
        header('Location: ' . $htmlpath . 'validate.php');
        exit;
    }
    return $params;
}

function vadidateParams(&$params): void
{
    $params['check']['ERROR'] = array();
    $params['check']['WARN'] = array();
    $params['check']['INFO'] = array();
    $params['check']['failed'] = false;

    vadidateParamsGeneral($params);
    vadidateLayout($params);
    vadidateDatabse($params);
    vadidateImages($params);
    vadidateWeewx($params);
    validateLegal($params);
    $params['farm']['importer'] = $params['importer'];

    $plantNames = preg_split('/\s*,\s*/', trim($params['plantNames']));
    $params['PLANT_NAMES'] = $plantNames;
    $_SESSION['PLANT_NAMES'] = $plantNames;

    vadidatePlants($params);

    $totalExpectedYield = 0.0;
    $expectedYield = array();
    $totalExpectedMonth = array();
    $totalcapacity = 0;
    foreach ($plantNames as $plantName) {

        vadidatePlant($plantName, $params[$plantName]);
        $params['farm']['plants'][$plantName] = $params[$plantName];
        $params['PLANTS'][$plantName] = $params[$plantName];
        $params['PLANTS_KWP'][] = intval($params[$plantName]['capacity']);
        $totalcapacity += intval($params[$plantName]['capacity']);
        $totalExpectedMonth[0][$plantName] = 0;
        $values = json_decode('[' . $params[$plantName]['expectedYield'] . ']', true);
        $validatedValues = vadidateExpectedYield($plantName, $values);
        $params[$plantName]['expectedYield'] = $validatedValues;
        $totalSum = array_sum($validatedValues);
        foreach ($validatedValues as $id => $value) {
            $totalExpectedMonth[$id + 1][$plantName] = $value;
        }
        $params[$plantName]['totalExpectedYield'] = $totalSum;
        $totalExpectedYield += $totalSum;
        $expectedYield[] = $totalSum;
        $params['PLANTS'][$plantName]['totalExpectedYield'] = $totalSum;
        $params[$plantName]['totalExpectedYield'] = $totalSum;
    }
    $params['totalExpectedMonth'] = $totalExpectedMonth;
    $params['totalExpectedYield'] = $totalExpectedYield;
    $params['expectedYield'] = $expectedYield;
    $params['totalCapacity'] = $totalcapacity;

    vadidateFarm($params);

    $cards = preg_split('/\s*,\s*/', trim($params['cards']));
    $_SESSION['CARDS'] = $cards;

    $params['userTheme'] = strtolower($params['userTheme']);
    $params['defaultLanguage'] = strtolower($params['defaultLanguage']);
    if (!isValidLanguage($params['defaultLanguage'])) {
        $params['defaultLanguage'] = "en";
    }
}


function vadidateParamsGeneral(&$params): void
{
    if (!isset($params['plantNames'])) {
        addCheckMessage("ERROR", "No plants set in parameter.php, please set plantNames, default set to 'Plant1'");
        $params['plantNames'] = "Plant1";
    }
    if (!isset($params['defaultLanguage']) || !isValidLanguage($params['defaultLanguage'])) {
        addCheckMessage("INFO", "No default language, or invalid laguage set in parameter.php, set default to 'en' valid values are 'en', 'de', 'fr', 'nl' ");
        $params['defaultLanguage'] = "en";
    }
    if (!isset($params['timeZone']) || !isValidTimezoneId($params['timeZone'])) {
        addCheckMessage("INFO", "No timezone, or invalid timezone set in parameter.php, set default to 'UTC'");
        $params['timeZone'] = "UTC";
    }
    if (!isset($params['userTheme']) || !file_exists(ROOT_DIR . "/themes/" . strtolower($params['userTheme']) . ".theme")) {
        addCheckMessage("INFO", "No userTheme set in parameter.php, or theme not found: set default to 'zonphp'");
        $params['userTheme'] = "zonphp";
    }
    if (!isset($params['importer']) || ($params['importer'] != "" && !file_exists(ROOT_DIR . "/importer/" . $params['importer'] . ".php"))) {
        addCheckMessage("INFO", "Importer not found or not set in parameter.php set default to 'none'");
        $params['importer'] = "none";
    }
    if (!isset($params['autoReload']) || intval($params['autoReload']) < 0) {
        addCheckMessage("INFO", "No autoReload set in parameter.php set default to '300'");
        $params['autoReload'] = "300";
    }
    if (!isset($params['checkVersion'])) {
        addCheckMessage("INFO", "No checkVersion set in parameter.php set default to 'false'");
        $params['checkVersion'] = false;
    }
    if (!isset($params['googleTrackingId'])) {
        addCheckMessage("INFO", "No googleTrackingId set in parameter.php set default to ''");
        $params['googleTrackingId'] = "";
    }
    if (isset($params['overwrite_HTML_PATH']) && strlen($params['overwrite_HTML_PATH']) > 0) {
        // overwrite HTML_PATH
        addCheckMessage("INFO", "HTML_PATH overwritten and set to '" . $params['overwrite_HTML_PATH'] . "'");
        define('HTML_PATH', $params['overwrite_HTML_PATH']);
    }
    if (!isset($params['importLocalDateAsUTC'])) {
        addCheckMessage("INFO", "'importLocalDateAsUTC' not set in parameter.php, set to default = false");
        $params['importLocalDateAsUTC'] = false;
    }
    if (!isset($params['importLookbackDays']) || !is_numeric($params['importLookbackDays']) || intval($params['importLookbackDays']) < 0) {
        $params['importLookbackDays'] = 14;
    } else {
        $params['importLookbackDays'] = min(365, intval($params['importLookbackDays']));
    }
    if (!isset($params['website'])) {
        addCheckMessage("INFO", "'website' not set in parameter.php, set to default = ''");
        $params['website'] = "";
    }
    if (!isset($params['showDebugMenu'])) {
        addCheckMessage("INFO", "'showDebugMenu' not set in parameter.php, set to default = true");
        $params['debugMenu'] = "always";
    } else {
        $debugMenu = strtolower($params['showDebugMenu']);
        if ($debugMenu == "always" || $debugMenu == "onerror" || $debugMenu == "never") {
            $params['debugMenu'] = $debugMenu;
        } else {
            addCheckMessage("INFO", "'showDebugMenu' unknown value: '$debugMenu', set to default: 'always'");
            $params['debugMenu'] = "always";
        }
    }
    if (!isset($params['debugEnabled'])) {
        $params['debugEnabled'] = false;
    }
}

function vadidateLayout(&$params): void
{
    if (!isset($params['cards'])) {
        addCheckMessage("INFO", "No card layout defined in parameter.php set default to 'false'. Set to default values, to configure, set parameter accordingly");
        $params['cards'] = "day, month, year, allYears, cumulative, yearPerMonth, top, farm, plants, images";
    } else {
        $cards = preg_split('/\s*,\s*/', strtolower(trim($params['cards'])));
        foreach ($cards as $card) {
            switch ($card) {
                case "day":
                case "month":
                case "year":
                case "allyears":
                case "cumulative":
                case "yearpermonth":
                case "farm":
                case "images":
                case "top":
                case "plants":
                    break;
                default:
                    addCheckMessage("INFO", "unknown card: '" . $card . "' found, will be ignored");
            }
        }
    }

    if (!isset($params['cardMinWidth']) || !is_numeric($params['cardMinWidth'])) {
        $params['cardMinWidth'] = 500;
    } else {
        $params['cardMinWidth'] = max(280, min(1200, intval($params['cardMinWidth'])));
    }

    if (!isset($params['cardHeight']) || !is_numeric($params['cardHeight'])) {
        $params['cardHeight'] = 400;
    } else {
        $params['cardHeight'] = max(240, min(800, intval($params['cardHeight'])));
    }

    if (!isset($params['cardMaxColumns']) || !is_numeric($params['cardMaxColumns'])) {
        $params['cardMaxColumns'] = 0;
    } else {
        $params['cardMaxColumns'] = max(0, min(8, intval($params['cardMaxColumns'])));
    }
}

function vadidateDatabse(&$params): void
{
    if (!isset($params['database'])) {
        addCheckMessage("ERROR", "No database section found in parameters.php, please check settings", true);
    }
    if (!isset($params['database']['host'])) {
        addCheckMessage("ERROR", "['database']['host'] not set in parameter.php, please check settings", true);
    }
    if (!isset($params['database']['username'])) {
        addCheckMessage("ERROR", "['database']['username'] not set in parameter.php, please check settings", true);
    }
    if (!isset($params['database']['password'])) {
        addCheckMessage("ERROR", "['database']['password'] not set in parameter.php, please check settings", true);
    }
    if (!isset($params['database']['database'])) {
        addCheckMessage("ERROR", "['database']['database'] not set in parameter.php, please check settings", true);
    }
    if (!isset($params['database']['tablePrefix'])) {
        addCheckMessage("WARN", "['database']['tablePrefix'] not set in parameter.php, default set to 'tgeg'");
        $params['database']['tablePrefix'] = "tgeg";
    }
    if (!isset($params['database']['UTC_is_used'])) {
        addCheckMessage("WARN", "['database']['UTC_is_used'] not set in parameter.php, default set to 'false'");
        $params['database']['UTC_is_used'] = false;
    }
}

function validateLegal(&$params): void
{
    $legal = isset($params['legal']) && is_array($params['legal']) ? $params['legal'] : array();

    $parseBool = function ($value, bool $default): bool {
        if (is_bool($value)) {
            return $value;
        }
        $normalized = strtolower(trim((string)$value));
        if ($normalized === '' || $normalized === '0' || $normalized === 'false' || $normalized === 'no' || $normalized === 'off') {
            return false;
        }
        if ($normalized === '1' || $normalized === 'true' || $normalized === 'yes' || $normalized === 'on') {
            return true;
        }
        return $default;
    };

    $params['legal'] = array(
        'showImpressum' => array_key_exists('showImpressum', $legal) ? $parseBool($legal['showImpressum'], true) : true,
        'showPrivacy'   => array_key_exists('showPrivacy', $legal) ? $parseBool($legal['showPrivacy'], true) : true,
        'name'          => trim((string)($legal['name'] ?? '')),
        'street'        => trim((string)($legal['street'] ?? '')),
        'city'          => trim((string)($legal['city'] ?? '')),
        'country'       => trim((string)($legal['country'] ?? '')),
        'email'         => trim((string)($legal['email'] ?? '')),
        'phone'         => trim((string)($legal['phone'] ?? '')),
    );
}

function vadidateWeewx(&$params): void
{
    if (isset($params['weewx']['enabled'])) {
        $params['useWeewx'] = $params['weewx']['enabled'];
    } else {
        $params['useWeewx'] = false;
    }

    if ($params['useWeewx']) {
        if (!isset($params['weewx']['host'])) {
            addCheckMessage("ERROR", "['weewx']['host'] not set in parameter.php, please check settings", true);
        }
        if (!isset($params['weewx']['username'])) {
            addCheckMessage("ERROR", "['weewx']['username'] not set in parameter.php, please check settings", true);
        }
        if (!isset($params['weewx']['password'])) {
            addCheckMessage("ERROR", "['weewx']['password'] not set in parameter.php, please check settings", true);
        }
        if (!isset($params['weewx']['database'])) {
            addCheckMessage("ERROR", "['weewx']['database'] not set in parameter.php, please check settings", true);
        }
        if (!isset($params['weewx']['tableName'])) {
            addCheckMessage("INFO", "['weewx']['tableName'] not set in parameter.php, default set to 'archive'");
            $params['weewx']['tableName'] = "archive";
        }
        if (!isset($params['weewx']['tempColumn'])) {
            addCheckMessage("INFO", "['weewx']['tempColumn'] not set in parameter.php, default set to 'outTemp'");
            $params['weewx']['tempColumn'] = "outTemp";
        }
        if (!isset($params['weewx']['timestampColumn'])) {
            addCheckMessage("INFO", "['database']['timestampColumn'] not set in parameter.php, default set to 'dateTime'");
            $params['weewx']['timestampColumn'] = "dateTime";
        }
        if (!isset($params['weewx']['tempInFahrenheit'])) {
            addCheckMessage("INFO", "['database']['tempInFahrenheit'] not set in parameter.php, default set to 'true'");
            $params['weewx']['tempInFahrenheit'] = true;
        }
    }
}

function vadidateFarm(&$params): void
{
    $params['farm']['name'] = $params['name'];
    $params['farm']['website'] = $params['website'];
    $params['farm']['location'] = $params['location'];
    $params['farm']['totalCapacity'] = $params['totalCapacity'];
}

function vadidatePlants(&$params): void
{
    foreach ($params['PLANT_NAMES'] as $plant) {
        if (!isset($params[$plant])) {
            addCheckMessage("ERROR", "['" . $plant . "'] section not set in parameter.php, setting default values");
            $params[$plant] = array();
        }
    }
}

function vadidatePlant($name, &$plant): void
{
    if (!isset($plant['capacity'])) {
        addCheckMessage("INFO", "['" . $name . "']['capacity'] not set in parameter.php, setting default '1'");
        $plant['capacity'] = 1;
    }
    if (!isset($plant['importPrefix'])) {
        addCheckMessage("INFO", "['" . $name . "']['importPrefix'] not set in parameter.php, setting default ''");
        $plant['importPrefix'] = "";
    }
    if (!isset($plant['expectedYield'])) {
        addCheckMessage("INFO", "['" . $name . "']['expectedYield'] not set in parameter.php, setting default values ''");
        $plant['expectedYield'] = "170,200,300,500,550,600,600,550,500,300,200,170";
    }
    if (!isset($plant['description'])) {
        addCheckMessage("INFO", "['" . $name . "']['description'] not set in parameter.php, setting default ''");
        $plant['description'] = "";
    }
    if (!isset($plant['importDateFormat']) || trim((string) $plant['importDateFormat']) === "") {
        // optional: format is parsed from input file, but can be overwritten
        $plant['importDateFormat'] = "d-m-Y H:i:s";
        $plant['importDateFormatExplicit'] = false;
    } else {
        $plant['importDateFormat'] = trim((string) $plant['importDateFormat']);
        $plant['importDateFormatExplicit'] = true;
    }
}

function vadidateExpectedYield($name, $values)
{
    $default = array(170, 200, 300, 500, 550, 600, 600, 550, 500, 300, 200, 170);
    if (count($values) != 12) {
        addCheckMessage("WARN", "['" . $name . "']['expectedYield'] does not contain a value per month, setting default values");
        return $default;
    } else {
        $failed = false;
        foreach ($values as $value) {
            if (!is_int($value)) {
                addCheckMessage("WARN", "['" . $name . "']['expectedYield'] does not contain illegal value: $value, setting default values");
                $failed = true;
            }
        }
        if ($failed) {
            return $default;
        } else {
            return $values;
        }
    }
}

function vadidateImages(&$params): void
{
    if (isset($params['plantImages'])) {
        $plantImages = preg_split('/\s*,\s*/', trim($params['plantImages']));
        $images = array();
        foreach ($plantImages as $imageSection) {
            $image = array();
            if (!isset($params[$imageSection]['title'])) {
                addCheckMessage("INFO", "['" . $imageSection . "']['title'] not set in parameter.php, setting default ''");
                $image['title'] = "";
            } else {
                $image['title'] = $params[$imageSection]['title'];
            }
            if (!isset($params[$imageSection]['description'])) {
                addCheckMessage("INFO", "['" . $imageSection . "']['description'] not set in parameter.php, setting default ''");
                $image['description'] = "";
            } else {
                $image['description'] = $params[$imageSection]['description'];
            }
            if (!isset($params[$imageSection]['uri'])) {
                addCheckMessage("INFO", "['" . $imageSection . "']['uri'] not set in parameter.php, setting default ''");
                $image['uri'] = "";
            } else {
                $image['uri'] = $params[$imageSection]['uri'];
            }
            if (!isset($params[$imageSection]['link'])) {
                addCheckMessage("INFO", "['" . $imageSection . "']['link'] not set in parameter.php, setting default ''");
                $image['link'] = "";
            } else {
                $image['link'] = $params[$imageSection]['link'];
            }
            if (!isset($params[$imageSection]['newtab'])) {
                addCheckMessage("INFO", "['" . $imageSection . "']['newtab'] not set in parameter.php, setting default false");
                $image['newtab'] = false;
            } else {
                $image['newtab'] = $params[$imageSection]['newtab'];
            }
            if (!array_key_exists('scale', $params[$imageSection])) {
                $image['scale'] = 'ratio';
            } else {
                $rawScale = strtolower(trim((string)$params[$imageSection]['scale']));
                if ($rawScale === '' || $rawScale === '0' || $rawScale === 'false' || $rawScale === 'none' || $rawScale === 'off') {
                    $image['scale'] = 'none';
                } elseif ($rawScale === '1' || $rawScale === 'true' || $rawScale === 'ratio' || $rawScale === 'contain' || $rawScale === 'on') {
                    $image['scale'] = 'ratio';
                } elseif ($rawScale === 'full' || $rawScale === 'cover') {
                    $image['scale'] = 'full';
                } elseif ($rawScale === 'stretch' || $rawScale === 'fill') {
                    $image['scale'] = 'stretch';
                } else {
                    addCheckMessage("INFO", "['" . $imageSection . "']['scale'] unknown value '$rawScale', setting default 'ratio'");
                    $image['scale'] = 'ratio';
                }
            }
            $images[] = $image;
        }
        $params['images'] = $images;
    } else {
        $params['images'] = array();
    }
}
