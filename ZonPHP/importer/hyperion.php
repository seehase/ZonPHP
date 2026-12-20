<?php
global $con, $params;
$Uhrzeit = 0;
$FehlerUhrzeit = 0;
$DC1 = 0;
$TagesErtragPrufung = 0;
$TagesErtrag = 0;
// change coefficient if needed
$coefficient = 1;
$dat = "";
$teller2 = 0;
$odatum = array();
$string1 = "";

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

$Jahr = (date("Y", strtotime($dateTime)));
$Tag = (date("d", strtotime($dateTime)));
$Monat = (date("n", strtotime($dateTime)));
if ($Tag == 31 && $Monat == 12) {
    $Jahr++;
}

$directory = ROOT_DIR . "/" . basename($plantName) . '/';
$directoryImport = $directory . $Jahr . '/';
$adag = array();

for ($tel = 0; $tel <= 160; $tel++) {
    $num = (date("Ymd", strtotime("+" . $tel . " day", strtotime($dateTime))));
    if (file_exists($directoryImport . $num . '.csv')) {
        $adag[] = $directoryImport . $num . '.csv';
    }
}

if (!empty($adag)) {
    foreach ($adag as $v) {
        $teller = 1;
        $begindagEtotaal = 0;
        $dagRows = array();
        $maandDate = null;
        $maandKwh = 0.0;

        $file = fopen($v, "r");
        if ($file === false) {
            error_log("hyperion.php: cannot open $v");
            continue;
        }
        while (!feof($file)) {
            $geg_solar = fgets($file, 1024);
            if ($geg_solar === false) {
                break;
            }
            $geg_solar = trim($geg_solar);
            if ($teller < 2) {
                $line = explode(" ", $geg_solar);
                if (isset($line[1])) {
                    $dat = date("Y-m-d", strtotime($line[1]));
                }
            }

            if ($teller > 7 && !empty($geg_solar)) {
                $alist = explode(";", $geg_solar);
                if (count($alist) > 25) {
                    $AC1 = (float)str_replace(',', '.', $alist[13]);
                    $AC2 = (float)str_replace(',', '.', $alist[16]);
                    $AC3 = (float)str_replace(',', '.', $alist[19]);
                    $Pac = $AC1 + $AC2 + $AC3;
                    $DC1 = str_replace(',', '.', $alist[2]);
                    $DaySum = (float)str_replace(',', '.', $alist[25]);

                    if ($teller == 8) {
                        $begindagEtotaal = $DaySum;
                    }
                    $UhrPrufung = $Uhrzeit;
                    $Uhrzeit = $alist[0];
                    if ($Pac != 0) {
                        $TagesErtrag = (float)str_replace(',', '.', $alist[24]);
                        if ($Uhrzeit == $UhrPrufung) {
                            $FehlerUhrzeit = 1;
                        } else {
                            $oDatumTijd = $dat . " " . $Uhrzeit;
                            $odatum = explode(" ", $oDatumTijd);
                            if ((strtotime($oDatumTijd) > strtotime($dateTime)) && ($oDatumTijd != "geen datumtijd")) {
                                $DaySum = ($DaySum - $begindagEtotaal) * $coefficient;
                                $TagesErtrag = $TagesErtrag * $coefficient;

                                $dagRows[] = array(
                                    'id'  => $oDatumTijd . $plantName,
                                    'ts'  => $oDatumTijd,
                                    'pac' => $Pac,
                                    'kwh' => $TagesErtrag,
                                );
                                $maandDate = $odatum[0];
                                $maandKwh = $TagesErtrag;
                            }
                        }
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
                    error_log("hyperion.php maand delete failed: " . mysqli_stmt_error($stmtDel));
                }
                mysqli_stmt_close($stmtDel);
            }

            $stmtDag = mysqli_prepare($con, "INSERT IGNORE INTO " . TABLE_PREFIX . "_dag (IndexDag, Datum_Dag, Geg_Dag, kWh_Dag, Naam) VALUES (?, ?, ?, ?, ?)");
            if ($stmtDag !== false) {
                foreach ($dagRows as $dr) {
                    mysqli_stmt_bind_param($stmtDag, "ssdds", $dr['id'], $dr['ts'], $dr['pac'], $dr['kwh'], $plantName);
                    if (!mysqli_stmt_execute($stmtDag)) {
                        error_log("hyperion.php dag insert failed: " . mysqli_stmt_error($stmtDag));
                    }
                }
                mysqli_stmt_close($stmtDag);
            }

            $maandId = $maandDate . $plantName;
            $stmtMaand = mysqli_prepare($con, "INSERT INTO " . TABLE_PREFIX . "_maand (IndexMaand, Datum_Maand, Geg_Maand, Naam) VALUES (?, ?, ?, ?)");
            if ($stmtMaand !== false) {
                mysqli_stmt_bind_param($stmtMaand, "ssds", $maandId, $maandDate, $maandKwh, $plantName);
                if (!mysqli_stmt_execute($stmtMaand)) {
                    error_log("hyperion.php maand insert failed: " . mysqli_stmt_error($stmtMaand));
                }
                mysqli_stmt_close($stmtMaand);
            }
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
    //$date = str_replace(array('.', ' ', ':'), '/', $date);
    $date = str_replace(array('.', ' ', ':', '-'), '/', $date);
    //echo $date.'b<br />';
    $m_d_j_t = explode("/", $date);
    if (!isset($m_d_j_t[0])) return "geen datumtijd";
    if (!isset($m_d_j_t[1])) return "geen datumtijd";
    if (!isset($m_d_j_t[2])) return "geen datumtijd";
    if (!isset($m_d_j_t[3])) return "geen datumtijd";
    if (!isset($m_d_j_t[4])) return "geen datumtijd";
    //if(!isset($m_d_j_t[5]))	return "geen datumtijd";
    if (!is_numeric($m_d_j_t[0])) return "geen datumtijd";
    if (!is_numeric($m_d_j_t[1])) return "geen datumtijd";
    if (!is_numeric($m_d_j_t[2])) return "geen datumtijd";
    if (!is_numeric($m_d_j_t[3])) return "geen datumtijd";
    if (!is_numeric($m_d_j_t[4])) return "geen datumtijd";
    //if(!is_numeric($m_d_j_t[5]))	return "geen datumtijd";
    if (controledatum($m_d_j_t[1], $m_d_j_t[0], $m_d_j_t[2]))
        if (checktime($m_d_j_t[3], $m_d_j_t[4], 0))
            return $m_d_j_t[2] . "-" . $m_d_j_t[0] . "-" . $m_d_j_t[1] . " " . $m_d_j_t[3] . ":" . $m_d_j_t[4] . ":" . "00";
        else
            return "geen datumtijd";
    else
        return "geen datumtijd";
}
