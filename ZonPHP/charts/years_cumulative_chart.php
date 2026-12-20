<?php
global $con, $shortmonthcategories, $chart_options, $colors, $chart_lang;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once "chart_support.php";

$isIndexPage = false;
$showAllInverters = true;
if (isset($_POST['action']) && ($_POST['action'] == "indexpage")) {
    $isIndexPage = true;
}

$currentdate = date("Y-m-d");
$currentYear = date("Y");
$visibleInvertersArray = array();
if (isset($_GET['inverters']) && $_GET['inverters'] !== "undefined" && $_GET['inverters'] !== "") {
    foreach (explode(',', (string)$_GET['inverters']) as $inv) {
        $inv = trim($inv);
        if (in_array($inv, PLANT_NAMES, true)) {
            $visibleInvertersArray[] = $inv;
        }
    }
}
if (count($visibleInvertersArray) === 0) {
    $visibleInvertersArray = array_values(PLANT_NAMES);
}
$visibleInvertersArray = array_values(array_unique($visibleInvertersArray));
$visibleInvertersJS = implode(",", $visibleInvertersArray);

$querydata = array();
$totaldata = array();
$names = array();
$years = array();
$dataZonPHP = array();

if (count($visibleInvertersArray) > 0) {
    $placeholders = implode(',', array_fill(0, count($visibleInvertersArray), '?'));
    $sql = "SELECT DATE(`Datum_Maand`) AS Date, `Geg_Maand` AS Yield, YEAR(`Datum_Maand`) AS Year, `Naam` AS Name
            FROM `" . TABLE_PREFIX . "_maand`
            WHERE naam IN ($placeholders)
            ORDER BY `Datum_Maand`, `Naam`";

    $stmt = mysqli_prepare($con, $sql);
    if ($stmt === false) {
        error_log("years_cumulative_chart.php prepare failed: " . mysqli_error($con));
        die("Query failed.");
    }
    $types = str_repeat('s', count($visibleInvertersArray));
    mysqli_stmt_bind_param($stmt, $types, ...$visibleInvertersArray);
    if (!mysqli_stmt_execute($stmt)) {
        error_log("years_cumulative_chart.php execute failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        die("Query failed.");
    }
    $result = mysqli_stmt_get_result($stmt);
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $querydata[$row['Date']][$row['Name']] = $row['Yield'];
            $names[] = $row["Name"];
            $years[] = date("Y", strtotime($row["Date"]));
        }
    }
    mysqli_stmt_close($stmt);
}

$names = array_values(array_unique($names));
$years = array_values(array_unique($years));
sort($years);

$selectedYears = array();
if (isset($_GET['years']) && $_GET['years'] !== "undefined" && $_GET['years'] !== "") {
    foreach (explode(",", (string)$_GET['years']) as $y) {
        $yStr = (string)(int)trim($y);
        if (in_array($yStr, $years, true)) {
            $selectedYears[] = $yStr;
        }
    }
}
if (count($selectedYears) === 0) {
    $selectedYears = $years;
}

// make array with all dates and sum of visible inverter from start to end
// this will fill the gaps when no data available
if (count($years) > 0 && count($names) > 0) {
    $startDate = $years[0] . '-01-01';
    $endDate = $years[count($years) - 1] . '-12-31';  // last year until 31.12
    $period = new DatePeriod(new DateTime($startDate), new DateInterval('P1D'), new DateTime($endDate));
    foreach ($period as $key => $value) {
        foreach ($names as $name) {
            $read = $value->format('Y-m-d');
            if (!isset($totaldata[$read])) {
                $totaldata[$read] = 0;
            }
            $yield = 0;
            if (isset($querydata[$read][$name])) {
                $yield = $querydata[$read][$name];
            }
            $totaldata[$read] += $yield;
        }
    }
}

//sort array on date
ksort($totaldata);

$valuesPerYear = array();
foreach ($years as $year) {
    // initialize Array values per year
    $valuesPerYear[$year] = array();
}

// split per year
foreach ($totaldata as $date => $value) {
    $yearkey = substr($date, 0, 4);
    $valuesPerYear[$yearkey][$date] = $value;
}

$strdataseries = "";
$totalCumSum = 0;
foreach ($valuesPerYear as $year => $allvalue) {
    $strdata = "";
    $cumVal = 0;
    foreach ($allvalue as $date => $value) {
        // normalize all dates to the current year
        $normalizedDate = updateDate($date);
        $cumVal += $value;
        $totalCumSum += $value;
        if ($normalizedDate != "$currentYear-02-29") {   // ignore leap year 29.2.
            if ($value > 0) {
                $strdata .= "{ x: '$normalizedDate', y: $cumVal },";
            } else {
                $strdata .= "{ x: '$normalizedDate', y: NaN },";
            }
        }
    }

    $isHidden = getIsHidden($year, $selectedYears);
    $strdataseries .= " {
                    datasetId: '" . $year . "', 
                    label: '" . $year . "',
                    hidden: " . getIsHidden($year, $selectedYears) . ",                     
                    type: 'line',                                                  
                    borderWidth: 1,
                    data: [" . strip($strdata) . "],                    
                    dataCUM: [],
                    dataMAX: [], 
                    dataREF: [],
                    averageValue: 0,
                    expectedValue: 0,
                    maxIndex: 0,
                    fill: false,
                    pointStyle: false,                         
                    yAxisID: 'y',
                    xAxisID: 'x',
                    isData: true,
                },
    ";
}
$yearCount = count($valuesPerYear);
$dataZonPHP['totalValue'] = $totalCumSum;
$dataZonPHP['avg'] = ($yearCount > 0) ? ($totalCumSum / $yearCount) : 0;
$dataZonPHP['inverter'] = strip($visibleInvertersJS);

$show_legende = "true";
if ($isIndexPage) {
    echo '<div class = "index_chart" id="universal">
            <canvas id="cumulative_chart_canvas"></canvas>
          </div>';
    $show_legende = "false";
}

$subtitle = strip($visibleInvertersJS);
$labels = "";
?>

<?php if (!$isIndexPage): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-crosshair@2"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-adapter-date-fns@3.0.0/dist/chartjs-adapter-date-fns.bundle.min.js"></script>
<script src="<?= HTML_PATH ?>inc/js/chart_support.js"></script>
<?php endif; ?>
<script>

    $(function () {

            function buildSubtitle(ctx) {
                let data = ctx.chart.data;
                let dataZonPHP = data.dataZonPHP;
                let txt = data.txt;
                let totalValue = parseFloat(dataZonPHP['totalValue']);
                let avg = parseFloat(dataZonPHP['avg']);
                let inverter = dataZonPHP['inverter'];
                return [
                    inverter + " - " + txt["total"] + ": " + (totalValue / 1000).toFixed(0) + "MWh",
                    txt["average"] + ":" + avg.toFixed(0) + "kWh"
                ];
            }

            const ctx = document.getElementById('cumulative_chart_canvas').getContext("2d");

            Chart.defaults.color = '<?= $colors['color_chart_text_title'] ?>';
            new Chart(ctx, {
                data: {
                    labels: [<?= $labels ?>],
                    datasets: [<?= $strdataseries  ?>],
                    dataZonPHP: <?= json_encode($dataZonPHP)  ?>,
                    txt: <?= json_encode($_SESSION['txt']); ?>
                },
                options: {
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            stacked: false,
                            display: true,
                            beginAtZero: true,
                            type: 'time',
                            time: {
                                unit: 'day',

                                displayFormats: {
                                    'day': 'MMM'
                                },
                            },
                            ticks: {
                                maxTicksLimit: 11,
                            },
                        },
                        y: {
                            stacked: false,
                            title: {
                                display: true,
                                text: '<?= getTxt("total") ?> (MWh)'
                            },
                            ticks: {
                                callback: function (value) {
                                    return (value / 1000).toFixed(0)
                                }
                            },
                        },
                    },
                    interaction: {
                        intersect: false,
                        mode: 'index',
                    },
                    plugins: {
                        customCanvasBackgroundColor: {
                            color: '<?= $colors['color_chartbackground'] ?>',
                        },
                        legend: {
                            display: <?= $show_legende ?>,
                            position: 'bottom',
                        },
                        subtitle: {
                            display: true,
                            text: function (ctx) {
                                return buildSubtitle(ctx)
                            },
                            padding: {top: 5, left: 0, right: 0, bottom: 3},
                        },
                        crosshair: {
                            line: {
                                color: '#F66',  // crosshair line color
                                width: 1        // crosshair line width
                            },
                            zoom: {
                                enabled: false, // disable zooming
                            },
                        },
                    },
                },
                plugins: [getPlugin()],
            });
        }
    )

</script>
