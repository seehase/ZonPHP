<?php
global $con, $params;

// change coefficient if needed
$coefficient = 1;

$plantName = (string)($_SESSION['plant'] ?? '');
$sql = "SELECT Datum_Dag
	FROM " . TABLE_PREFIX . "_dag
	WHERE Naam = ?
	ORDER BY Datum_Dag DESC LIMIT 1";
$dateTime = STARTDATE;
$stmtLast = mysqli_prepare($con, $sql);
if ($stmtLast !== false) {
    mysqli_stmt_bind_param($stmtLast, "s", $plantName);
    if (mysqli_stmt_execute($stmtLast)) {
        $result = mysqli_stmt_get_result($stmtLast);
        if ($result && mysqli_num_rows($result) > 0) {
            $row = mysqli_fetch_array($result);
            $dateTime = $row['Datum_Dag'];
        }
    }
    mysqli_stmt_close($stmtLast);
}

$directory = ROOT_DIR . "/" . basename($plantName) . "/";
$adag = array();
for ($tel = 0; $tel <= 60; $tel++) {
    $num = (date("ymd", strtotime("+" . $tel . " day", strtotime($dateTime))));
    $HVL_suo = 0;
    $stHVL_suo = "0" . $HVL_suo;
    while (file_exists($directory . $num . $stHVL_suo . '.suo')) {
        $adag[] = $directory . $num . $stHVL_suo . '.suo';
        $HVL_suo++;
        if ($HVL_suo < 10)
            $stHVL_suo = "0" . $HVL_suo;
        else
            $stHVL_suo = $HVL_suo;
    }
}

$ieffectiefkwpiek = $params[$plantName]['capacity'] ?? 0;
foreach ($adag as $v) {
    $teller = 1;
    $dagRows = array();
    $maandDate = null;
    $maandKwh = 0.0;
    $file = fopen($v, "r");
    if ($file === false) {
        error_log("suo.php: cannot open $v");
        continue;
    }
    while (!feof($file)) {
        $geg_suo = fgets($file, 1024);
        if ($geg_suo === false) {
            break;
        }
        $geg_suo = trim($geg_suo);
        if ($teller > 5 && !empty($geg_suo)) {
            $parts = explode(";", $geg_suo);
            if (count($parts) >= 3) {
                $TimeStamp = $parts[0];
                $GridMsTotW = (float)$parts[1];
                $MeteringDykWh = (float)$parts[2] * $coefficient;
                $oTimeStamp = omzetdatum($TimeStamp);
                if ((strtotime($oTimeStamp) > strtotime($dateTime)) && ($oTimeStamp != "geen datumtijd")) {
                    $odatum = explode(" ", $oTimeStamp);
                    if ($GridMsTotW < 2 * $ieffectiefkwpiek) {
                        $dagRows[] = array(
                            'id'  => $oTimeStamp . $plantName,
                            'ts'  => $oTimeStamp,
                            'pac' => $GridMsTotW,
                            'kwh' => $MeteringDykWh,
                        );
                        $maandDate = $odatum[0];
                        $maandKwh = $MeteringDykWh;
                    }
                }
            }
        }
        $teller++;
    }
    fclose($file);

    if (count($dagRows) > 0 && $maandDate !== null) {
        $stmtDag = mysqli_prepare($con, "INSERT IGNORE INTO " . TABLE_PREFIX . "_dag (IndexDag, Datum_Dag, Geg_Dag, kWh_Dag, Naam) VALUES (?, ?, ?, ?, ?)");
        if ($stmtDag !== false) {
            foreach ($dagRows as $dr) {
                mysqli_stmt_bind_param($stmtDag, "ssdds", $dr['id'], $dr['ts'], $dr['pac'], $dr['kwh'], $plantName);
                if (!mysqli_stmt_execute($stmtDag)) {
                    error_log("suo.php dag insert failed: " . mysqli_stmt_error($stmtDag));
                }
            }
            mysqli_stmt_close($stmtDag);
        }

        $maandId = $maandDate . $plantName;
        $stmtMaand = mysqli_prepare(
            $con,
            "INSERT INTO " . TABLE_PREFIX . "_maand (IndexMaand, Datum_Maand, Geg_Maand, Naam) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE Geg_Maand = ?"
        );
        if ($stmtMaand !== false) {
            mysqli_stmt_bind_param($stmtMaand, "ssdsd", $maandId, $maandDate, $maandKwh, $plantName, $maandKwh);
            if (!mysqli_stmt_execute($stmtMaand)) {
                error_log("suo.php maand insert failed: " . mysqli_stmt_error($stmtMaand));
            }
            mysqli_stmt_close($stmtMaand);
        }
    }
}


/******************************************************************************
 * maak months.js bestand aan
 * ****************************************************************************
 */
$sql = "SELECT MAX(Datum_Maand) AS maxi, SUM(Geg_Maand) AS som
	FROM " . TABLE_PREFIX . "_maand
	WHERE Naam = ?
	GROUP BY DATE_FORMAT(Datum_Maand, '%y-%m')
	ORDER BY 1 DESC";
$stmtMonths = mysqli_prepare($con, $sql);
if ($stmtMonths !== false) {
    mysqli_stmt_bind_param($stmtMonths, "s", $plantName);
    if (mysqli_stmt_execute($stmtMonths)) {
        $result = mysqli_stmt_get_result($stmtMonths);
        if ($result && mysqli_num_rows($result) > 0) {
            $fp = @fopen($directory . 'months.js', "w+");
            if ($fp !== false) {
                while ($row = mysqli_fetch_array($result)) {
                    $datfile = date("d.m.y", strtotime($row['maxi']));
                    $dateTime = 'mo[mx++]="' . $datfile . "|" . floor($row['som'] * 1000) . '"';
                    fwrite($fp, $dateTime . "\r\n");
                }
                fclose($fp);
            }
        }
    }
    mysqli_stmt_close($stmtMonths);
}

/******************************************************************************
 * maak days_hist.js bestand aan
 * ****************************************************************************
 */
$sql = "SELECT Datum_Maand, Geg_Maand
	FROM " . TABLE_PREFIX . "_maand
	WHERE Naam = ?
	ORDER BY Datum_Maand DESC";
$stmtDays = mysqli_prepare($con, $sql);
if ($stmtDays !== false) {
    mysqli_stmt_bind_param($stmtDays, "s", $plantName);
    if (mysqli_stmt_execute($stmtDays)) {
        $result = mysqli_stmt_get_result($stmtDays);
        if ($result && mysqli_num_rows($result) > 0) {
            $fp = @fopen($directory . 'days_hist.js', "w+");
            if ($fp !== false) {
                while ($row = mysqli_fetch_array($result)) {
                    $datfile = date("d.m.y", strtotime($row['Datum_Maand']));
                    $dateTime = 'da[dx++]="' . $datfile . "|" . floor($row['Geg_Maand'] * 1000) . ';1000"';
                    fwrite($fp, $dateTime . "\r\n");
                }
                fclose($fp);
            }
        }
    }
    mysqli_stmt_close($stmtDays);
}


function omzetdatum($date): string
{
    //echo $date.'b<br />';
    $date = str_replace(array('/', ' ', ':', ','), '/', $date);
    //19/05/2009 08:56:24
    //echo $date.'rep<br />';
    $d_m_j_t = explode("/", $date);
    if (!isset($d_m_j_t[0])) return "geen datumtijd";
    if (!isset($d_m_j_t[1])) return "geen datumtijd";
    if (!isset($d_m_j_t[2])) return "geen datumtijd";
    if (!isset($d_m_j_t[3])) return "geen datumtijd";
    if (!isset($d_m_j_t[4])) return "geen datumtijd";
    if (!isset($d_m_j_t[5])) return "geen datumtijd";
    if (!is_numeric($d_m_j_t[0])) return "geen datumtijd";
    if (!is_numeric($d_m_j_t[1])) return "geen datumtijd";
    if (!is_numeric($d_m_j_t[2])) return "geen datumtijd";
    if (!is_numeric($d_m_j_t[3])) return "geen datumtijd";
    if (!is_numeric($d_m_j_t[4])) return "geen datumtijd";
    if (!is_numeric($d_m_j_t[5])) return "geen datumtijd";
    if (controledatum($d_m_j_t[0], $d_m_j_t[1], $d_m_j_t[2]))
        if (checktime($d_m_j_t[3], $d_m_j_t[4], $d_m_j_t[5]))
            return $d_m_j_t[2] . "-" . $d_m_j_t[1] . "-" . $d_m_j_t[0] . " " . $d_m_j_t[3] . ":" . $d_m_j_t[4] . ":" . $d_m_j_t[5];
        else
            return "geen datumtijd";
    else
        return "geen datumtijd";
}
