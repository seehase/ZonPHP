<?php
global $params, $debugmode, $version, $github_version, $new_version_label;
/********************************************************************
 * connect to database, refresh cache and import data
 *********************************************************************/
ob_start();
mysqli_report(MYSQLI_REPORT_OFF);

$con = mysqli_connect($params['database']['host'], $params['database']['username'], $params['database']['password'], $params['database']['database']);

if (!$con) {
    addCheckMessage("ERROR", "Cannot connect to database, check database section in parameter.php", true);
    header('location:' . HTML_PATH . 'validate.php');
    die();
} else {
    checkOrCreateTables($con);
}

if ($params['useWeewx']) {
    $con_weewx = mysqli_connect($params['weewx']['host'], $params['weewx']['username'], $params['weewx']['password'], $params['weewx']['database']);

    if (!$con_weewx) {
        addCheckMessage("ERROR", "Cannot connect to WEEWX database, check weewx section in parameter.php disabled weewx for now");
        // continue without weewx
        $params['useWeewx'] = false;
        $_SESSION['params'] = $params;
    } else {
        checkWeewxTables($con_weewx);
    }
}
ob_end_flush();

/********************************************************************
 * internal caching (currently only for version check)
 *********************************************************************/
$reconcileDoneFile = ROOT_DIR . DIRECTORY_SEPARATOR . 'reconcile.done.php';
if (isset($_SESSION['lastupdate']) && is_file($reconcileDoneFile) && @filemtime($reconcileDoneFile) > (int)$_SESSION['lastupdate']) {
    unset($_SESSION['lastupdate']);
}

if (isset($_SESSION['lastupdate']) && ($_SESSION['lastupdate'] + CACHE_TIMEOUT) > (time())) {
    // cache still valid --> do not reload cache but initialize some parameters from session
    if ($debugmode) error_log("cache hit --> ");
} else {
    // reload cache
    if ($debugmode) error_log("cache failed --> need to reload data");

    // get latest Version from github can cause error on some provider e.g.bplaced do not allow file_get_content
    if ($params['checkVersion']) {
        $ctx = stream_context_create(array(
            'http' => array(
                'timeout' => 3,
                'user_agent' => 'ZonPHP/' . $version,
            ),
        ));
        $homepage = @file_get_contents('https://raw.githubusercontent.com/seehase/ZonPHP/master/ZonPHP/inc/version_info.php', false, $ctx);
        if ($homepage !== false) {
            $pos_start = strpos($homepage, '"v');
            if ($pos_start !== false) {
                $pos_end = strpos($homepage, '";', $pos_start + 2);
                if ($pos_end !== false) {
                    $github_version = substr($homepage, $pos_start + 1, $pos_end - $pos_start - 1);
                }
            }
        }
    }
    $_SESSION['github_version'] = $github_version;

    if ($github_version !== 'unknown' && version_compare(ltrim($github_version, 'vV'), ltrim($version, 'vV'), '>')) {
        $new_version_label = " - new version " . $github_version;
    }
    $_SESSION['new_version_label'] = $new_version_label;
    $_SESSION['lastupdate'] = time();

    $startDate = getStartDate($con);
    $_SESSION['STARTDATE'] = getStartDate($con);
    $_SESSION['date_minimum'] = strtotime($startDate . " 00:00:00");
    $_SESSION['date_maximum'] = strtotime('today midnight');
    prepareFarm($params, $con);
    dbValidationCheck($con, "dag");
    dbValidationCheck($con, "maand");
    addDBInfo("------------------------------ Check unused tables:  ------------------------------");
    dbUnusedTables($con, "euro");
    dbUnusedTables($con, "parameters");
    dbUnusedTables($con, "refer");
    dbUnusedTables($con, "verbruik");
    addDBInfo("------------------------------ table statistics:  ------------------------------");
    dbRowCount($con, "dag");
    dbRowCount($con, "maand");
    addDBInfo("------------------------------ table index:  ------------------------------");
    dbCheckIndex($con, "dag");
    dbCheckIndex($con, "maand");
}

// clear password, not to be exposed by accident
// $params['database']['password'] = "undefined";

if (!defined("STARTDATE")) {
    define('STARTDATE', $_SESSION['STARTDATE']);
}

/********************************************************************
 * import data
 *********************************************************************/
// import new data
include_once ROOT_DIR . "/inc/import_data.php";

/********************************************************************
 * helper --> could be moved
 *********************************************************************/
function checkOrCreateTables($con): void
{
    /****************************************************************************
     * Create table _dag to store day values per inverter
     ****************************************************************************/
    $tablename_dag = TABLE_PREFIX . "_dag";
    $sql_createDayTable = "CREATE TABLE IF NOT EXISTS $tablename_dag (
				  IndexDag varchar(40) NOT NULL,
				  Datum_Dag datetime NOT NULL,
				  Geg_Dag float NOT NULL,
				  kWh_Dag float NOT NULL,
				  Naam varchar(21) NOT NULL,
				  UNIQUE KEY IndexDag (IndexDag),
                  INDEX IndexDay_2 (Datum_Dag, Naam)
				) ENGINE=InnoDB DEFAULT CHARSET=latin1";

    $sql_createIndexDayTable = "ALTER TABLE $tablename_dag ADD UNIQUE IndexDay_2 (Datum_Dag, Naam)";

    /****************************************************************************
     * Create table _maand to store aggregated monthly values per inverter
     ****************************************************************************/
    $tablename_maand = TABLE_PREFIX . "_maand";
    $sql_createMonthTable = "CREATE TABLE IF NOT EXISTS $tablename_maand (
				  IndexMaand varchar(40) NOT NULL,
				  Datum_Maand datetime NOT NULL,
				  Geg_Maand float NOT NULL,
				  Naam varchar(21) NOT NULL,
				  UNIQUE KEY IndexMaand (IndexMaand),
                  INDEX IndexMonth_2 (Datum_Maand, Geg_Maand, Naam)
				) ENGINE=InnoDB DEFAULT CHARSET=latin1";

    $sql_createIndexMonthTable = "ALTER TABLE $tablename_maand ADD UNIQUE IndexMonth_2 (Datum_Maand, Geg_Maand, Naam)";

    // Search for day table
    $result = mysqli_query($con, "SHOW TABLES LIKE '$tablename_dag'");
    if ($result === false || $result->num_rows != 1) {
        if (!mysqli_query($con, $sql_createDayTable)) {
            error_log("Unable to create table $tablename_dag: " . mysqli_error($con));
            addCheckMessage("ERROR", "Unable to create table '$tablename_dag'", true);
            header('Location: ' . HTML_PATH . 'validate.php');
            die();
        }
    }

    // Search for month table
    $result = mysqli_query($con, "SHOW TABLES LIKE '$tablename_maand'");
    if ($result === false || $result->num_rows != 1) {
        if (!mysqli_query($con, $sql_createMonthTable)) {
            error_log("Unable to create table $tablename_maand: " . mysqli_error($con));
            addCheckMessage("ERROR", "Unable to create table '$tablename_maand'", true);
            header('Location: ' . HTML_PATH . 'validate.php');
            die();
        }
    }

    // Check index day table
    $result = mysqli_query($con, "SHOW INDEX FROM $tablename_dag WHERE Key_name = 'IndexDay_2'");
    if ($result === false || $result->num_rows != 2) {
        if (!mysqli_query($con, $sql_createIndexDayTable)) {
            error_log("Unable to create index IndexDay_2 on $tablename_dag: " . mysqli_error($con));
            addCheckMessage("ERROR", "Unable to create index 'IndexDay_2' on table '$tablename_dag'", true);
            header('Location: ' . HTML_PATH . 'validate.php');
            die();
        }
    }

    // Check index month table
    $result = mysqli_query($con, "SHOW INDEX FROM $tablename_maand WHERE Key_name = 'IndexMonth_2'");
    if ($result === false || $result->num_rows != 3) {
        if (!mysqli_query($con, $sql_createIndexMonthTable)) {
            error_log("Unable to create index IndexMonth_2 on $tablename_maand: " . mysqli_error($con));
            addCheckMessage("ERROR", "Unable to create index 'IndexMonth_2' on table '$tablename_maand'", true);
            header('Location: ' . HTML_PATH . 'validate.php');
            die();
        }
    }

}

function checkWeewxTables($con_weewx): void
{
    global $params;
    $tablename = $params['weewx']['tableName'];
    $result = mysqli_query($con_weewx, "SHOW TABLES LIKE '$tablename'");
    if ($result->num_rows != 1) {
        addCheckMessage("WARN", "Weewx table '$tablename' not found, disabled weewx for now", true);
        $params['useWeewx'] = false;
        $_SESSION['params'] = $params;
    }
}

function dbValidationCheck($con, $tablename): void
{
    global $params;
    addDBInfo("------------------------------ Check table: $tablename ------------------------------");
    $orderField = "Datum_Dag";
    if ($tablename == "maand") {
        $orderField = "Datum_Maand";
    }
    $tablename = TABLE_PREFIX . "_" . $tablename;
    $result = mysqli_query($con, "select naam from $tablename group by naam");
    if (mysqli_num_rows($result) == 0) {
        addDBInfo("No data found in " . TABLE_PREFIX . "_dag");
    } else {
        while ($row = mysqli_fetch_array($result)) {
            $inverter_name = $row['naam'];
            if (!in_array($inverter_name, PLANT_NAMES)) {
                addDBInfo("Inverter $inverter_name found in $tablename but not configured in parameter plantNames=" . $params['plantNames']);
            }
            getFirstLastRow($con, $tablename, $orderField, $inverter_name, "asc", 2);
            getFirstLastRow($con, $tablename, $orderField, $inverter_name, "desc", 2);
        }
    }
}

function getFirstLastRow($con, $tablename, $orderField, $inverter_name, $sortOrder, $limit): void
{
    $allowedOrderFields = array('Datum_Dag', 'Datum_Maand');
    $safeOrderField = in_array($orderField, $allowedOrderFields, true) ? $orderField : 'Datum_Dag';
    $safeSort = strtolower((string)$sortOrder) === 'desc' ? 'DESC' : 'ASC';
    $safeLimit = max(1, (int)$limit);

    $sql = "SELECT * FROM $tablename WHERE naam = ? ORDER BY $safeOrderField $safeSort LIMIT $safeLimit";
    $label = ($safeSort === 'DESC') ? "last : " : "first: ";
    $stmt = mysqli_prepare($con, $sql);
    if ($stmt === false) {
        error_log("getFirstLastRow prepare failed: " . mysqli_error($con));
        return;
    }
    mysqli_stmt_bind_param($stmt, "s", $inverter_name);
    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            $cnt = mysqli_field_count($con);
            $out = "";
            while ($row = mysqli_fetch_array($result)) {
                for ($i = 0; $i < $cnt; ++$i) {
                    $out .= $row[$i] . " - ";
                }
                addDBInfo("$tablename $label $out");
            }
        }
    }
    mysqli_stmt_close($stmt);
}

function dbUnusedTables($con, $tablename): void
{
    $tablename = TABLE_PREFIX . "_" . $tablename;
    $sql = "SHOW TABLES LIKE '$tablename'";
    $result = mysqli_query($con, $sql);
    if ($result->num_rows == 1) {
        addDBInfo("Table '$tablename' exists but is not longer used, table can be dropped");
    }
}

function dbCheckIndex($con, $tablename): void
{
    $tablename = TABLE_PREFIX . "_" . $tablename;
    $sql = "SHOW INDEX FROM $tablename";
    if ($result = mysqli_query($con, $sql)) {
        while ($row = mysqli_fetch_array($result)) {
            $key_name = $row[2] ?? "";
            $column_name = $row[4] ?? "";
            addDBInfo("Table $tablename: Index: $key_name: -> column: $column_name");
        }
    }
}

function dbRowCount($con, $tablename): void
{
    $tablename = TABLE_PREFIX . "_" . $tablename;
    $sql = "select naam,  count(naam) from $tablename group by naam";
    if ($result = mysqli_query($con, $sql)) {
        while ($row = mysqli_fetch_array($result)) {
            $inverter_name = $row[0] ?? "";
            $cnt = $row[1] ?? 0;
            addDBInfo("Table $tablename: Inverter: $inverter_name: -> rowCount: $cnt");
        }
    }
}
