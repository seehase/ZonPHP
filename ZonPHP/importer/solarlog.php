<?php
global $con, $params;

// change coefficient if needed
$coefficient = 1;
$adag = array();
$stringdelete = "";
$string1 = "";
$plantName = (string)($_SESSION['plant'] ?? '');
$sql = "SELECT Datum_Dag FROM " . TABLE_PREFIX . "_dag WHERE Naam = ? ORDER BY Datum_Dag DESC LIMIT 1";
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

$directory = ROOT_DIR . "/" . basename($plantName) . '/';
for ($tel = 0; $tel <= 60; $tel++) {
    $num = (date("ymd", strtotime("+" . $tel . " day", strtotime($dateTime))));
    if (file_exists($directory . "min" . $num . '.csv')) {
        $adag[] = $directory . "min" . $num . '.csv';
    }
}

foreach ($adag as $v) {
    $teller = 1;
    $dagRows = array();
    $maandDate = null;
    $maandKwh = 0.0;
    $file = fopen($v, "r");
    if ($file === false) {
        error_log("solarlog.php: cannot open $v");
        continue;
    }
    while (!feof($file)) {
        $geg_solar = fgets($file, 1024);
        if ($geg_solar === false) {
            break;
        }
        $geg_solar = trim($geg_solar);
        if ($teller > 1 && !empty($geg_solar)) {
            $alist = explode(";", $geg_solar);
            if (count($alist) >= 5) {
                $Datum = $alist[0];
                $Uhrzeit = $alist[1];
                $oDatumTijd = omzetdatum($Datum . " " . $Uhrzeit);
                $odatum = explode(" ", $oDatumTijd);
                if ((strtotime($oDatumTijd) > strtotime($dateTime)) && ($oDatumTijd != "geen datumtijd")) {
                    $Pac = (float)$alist[3];
                    $DaySum = (float)$alist[4] * $coefficient;
                    $kwhVal = $DaySum / 1000.0;
                    if ($maandDate === null) {
                        $maandDate = $odatum[0];
                        $maandKwh = $kwhVal;
                    }
                    $dagRows[] = array(
                        'id'   => $oDatumTijd . $plantName,
                        'ts'   => $oDatumTijd,
                        'pac'  => $Pac,
                        'kwh'  => $kwhVal,
                    );
                }
            }
        }
        $teller++;
    }
    fclose($file);

    if (count($dagRows) > 0 && $maandDate !== null) {
        $stmtDel = mysqli_prepare($con, "DELETE FROM " . TABLE_PREFIX . "_maand WHERE Naam = ? AND Datum_Maand = ?");
        if ($stmtDel !== false) {
            mysqli_stmt_bind_param($stmtDel, "ss", $plantName, $maandDate);
            if (!mysqli_stmt_execute($stmtDel)) {
                error_log("solarlog.php maand delete failed: " . mysqli_stmt_error($stmtDel));
            }
            mysqli_stmt_close($stmtDel);
        }

        $stmtDag = mysqli_prepare($con, "INSERT IGNORE INTO " . TABLE_PREFIX . "_dag (IndexDag, Datum_Dag, Geg_Dag, kWh_Dag, Naam) VALUES (?, ?, ?, ?, ?)");
        if ($stmtDag !== false) {
            foreach ($dagRows as $dr) {
                mysqli_stmt_bind_param($stmtDag, "ssdds", $dr['id'], $dr['ts'], $dr['pac'], $dr['kwh'], $plantName);
                if (!mysqli_stmt_execute($stmtDag)) {
                    error_log("solarlog.php dag insert failed: " . mysqli_stmt_error($stmtDag));
                }
            }
            mysqli_stmt_close($stmtDag);
        }

        $maandId = $maandDate . $plantName;
        $stmtMaand = mysqli_prepare($con, "INSERT INTO " . TABLE_PREFIX . "_maand (IndexMaand, Datum_Maand, Geg_Maand, Naam) VALUES (?, ?, ?, ?)");
        if ($stmtMaand !== false) {
            mysqli_stmt_bind_param($stmtMaand, "ssds", $maandId, $maandDate, $maandKwh, $plantName);
            if (!mysqli_stmt_execute($stmtMaand)) {
                error_log("solarlog.php maand insert failed: " . mysqli_stmt_error($stmtMaand));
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
    $date = str_replace(array('.', ' ', ':'), '/', $date);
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
