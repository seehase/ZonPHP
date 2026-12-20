<?php
global $con, $colors, $params, $chart_options, $locale;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/charts/chart_support.php";

$isIndexPage = false;

if (isset($_POST['action']) && ($_POST['action'] == "indexpage")) {
    $isIndexPage = true;
}
$month_local = array();
$types = ['MMM', 'MMMM'];
foreach ($types as $tk => $tv) {
    $df = new IntlDateFormatter($locale, IntlDateFormatter::NONE, IntlDateFormatter::NONE, NULL, NULL, $tv);
    for ($i = 1; $i <= 12; $i++) {
        $val = $df->format(mktime(0, 0, 0, $i));
        $val = str_replace('.', '', $val);
        $month_local[$i][$tv] = $val;
    }
}
$years = array();
$sql2 = "SELECT DISTINCT YEAR(Datum_Maand) AS years FROM " . TABLE_PREFIX . "_maand ORDER BY years ASC";
$result = $con->query($sql2);
if ($result) {
    while ($row = $result->fetch_row()) {
        $years[] = (string)(int)$row[0];
    }
}

$sort = (isset($_GET['sort']) && strtolower((string)$_GET['sort']) === 'asc') ? 'asc' : 'desc';
$sortSql = ($sort === 'asc') ? 'ASC' : 'DESC';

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

$allMonths = range(1, 12);
$selectedMonths = array();
if (isset($_GET['months']) && $_GET['months'] !== "undefined" && $_GET['months'] !== "") {
    foreach (explode(',', (string)$_GET['months']) as $m) {
        $mInt = (int)trim($m);
        if ($mInt >= 1 && $mInt <= 12) {
            $selectedMonths[] = $mInt;
        }
    }
}
if (count($selectedMonths) === 0) {
    $selectedMonths = $allMonths;
}
$selectedMonths = array_values(array_unique($selectedMonths));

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
$selectedYears = array_values(array_unique($selectedYears));

$datum = "Geen data";
$adatum = array();
$all_valarray = array();

if (count($visibleInvertersArray) > 0 && count($selectedMonths) > 0 && count($selectedYears) > 0) {
    $invPlaceholders = implode(',', array_fill(0, count($visibleInvertersArray), '?'));
    $monthPlaceholders = implode(',', array_fill(0, count($selectedMonths), '?'));
    $yearPlaceholders = implode(',', array_fill(0, count($selectedYears), '?'));

    $sql = "SELECT db1.*
        FROM " . TABLE_PREFIX . "_maand AS db1
        JOIN (
            SELECT Datum_Maand, SUM(Geg_Maand) AS mysum
            FROM " . TABLE_PREFIX . "_maand
            WHERE Naam IN ($invPlaceholders)
              AND MONTH(Datum_Maand) IN ($monthPlaceholders)
              AND YEAR(Datum_Maand) IN ($yearPlaceholders)
            GROUP BY Datum_Maand
            ORDER BY mysum $sortSql
            LIMIT 0, 31
        ) AS db2
        ON db1.Datum_Maand = db2.Datum_Maand
        WHERE db1.Naam IN ($invPlaceholders)
        ORDER BY db2.mysum $sortSql";

    $stmt = mysqli_prepare($con, $sql);
    if ($stmt === false) {
        error_log("ranking_chart.php prepare failed: " . mysqli_error($con));
        die("Query failed.");
    }
    $types = str_repeat('s', count($visibleInvertersArray))
        . str_repeat('i', count($selectedMonths))
        . str_repeat('i', count($selectedYears))
        . str_repeat('s', count($visibleInvertersArray));
    $bindArgs = array_merge(
        $visibleInvertersArray,
        $selectedMonths,
        array_map('intval', $selectedYears),
        $visibleInvertersArray
    );
    mysqli_stmt_bind_param($stmt, $types, ...$bindArgs);
    if (!mysqli_stmt_execute($stmt)) {
        error_log("ranking_chart.php execute failed: " . mysqli_stmt_error($stmt));
        mysqli_stmt_close($stmt);
        die("Query failed.");
    }
    $result = mysqli_stmt_get_result($stmt);
    if ($result && mysqli_num_rows($result) > 0) {
        while ($row = mysqli_fetch_array($result)) {
            $inverter_name = $row['Naam'];
            $adatum[] = date("Y-m-d", strtotime($row['Datum_Maand']));
            $all_valarray[date("Y-m-d", strtotime($row['Datum_Maand']))][$inverter_name] = $row['Geg_Maand'];
        }
        $datum = date("M-Y", time());
    }
    mysqli_stmt_close($stmt);
}
//clean-up category array
$adatum = array_values(array_unique($adatum));
?>

<?php
// -----------------------------  build data for chart -----------------------------------------------------------------
$myurl = HTML_PATH . "pages/day.php?date=";
$myMetadata = array();
$myColors = colorsPerInverter();
$plantNames = "";
$plantNamesJS = "";
$strdataseries = "";
$strdata = "";
$maxval_yaxis = 0;
$labels = convertValueArrayToDataString($adatum);

foreach (PLANT_NAMES as $key => $inverter_name) {
    $plantNames .= "'$inverter_name',";
    $plantNamesJS .= "$inverter_name,";
    $strdata = "";
    $local_max = 0;
    $myColor1 = $myColors[$inverter_name]['min'];
    $myColor2 = $myColors[$inverter_name]['max'];

    for ($i = 0; $i < count($adatum); $i++) {
        $val = 0.0;
        if (isset($adatum[$i])) {
            if (isset($all_valarray[$adatum[$i]][$inverter_name])) {
                $val = round($all_valarray[$adatum[$i]][$inverter_name], 2);
            }
            $formattedHref = sprintf("%s%s", $myurl, $adatum[$i]);
            $strdata .= " { x: $adatum[$i], y: $val, url: '$formattedHref'},";
        }
    }

    $maxval_yaxis += $local_max;
    $strdataseries .= " {
                    datasetId: '" . $inverter_name . "', 
                    label: '" . $inverter_name . "', 
                    inverter: '" . $inverter_name . "',
                    type: 'bar',                               
                    stack: 'Stack 0',
                    borderWidth: 1,
                    myColor: " . $myColor2 . ",
                    data: [" . $strdata . "],                    
                    dataCUM: [],
                    dataMAX: [], 
                    dataREF: [],
                    averageValue: 0,
                    expectedValue: 0,
                    maxIndex: 0,
                    fill: true,
                    backgroundColor: customGradientBackground,
                    yAxisID: 'y',
                    xAxisID: 'x',
                    isData: true,
                },
    ";
    $strdata = "";
}

$legendMonth = "";
foreach ($selectedMonths as $key) {
    $legendMonth .= $month_local[$key]["MMM"] . ", ";
}
$legendMonth = strip($legendMonth);

$show_legende = "true";
if ($isIndexPage) {
    echo '<div class = "index_chart" id="ranking">
            <canvas id="day_ranking_chart_canvas"></canvas>
         </div>';
    $show_legende = "false";
    $subtitleJson = json_encode(strip($plantNamesJS), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
} else {
    $subtitleJson = json_encode(array(implode(", ", $selectedYears), $legendMonth), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
}

?>

<?php if (!$isIndexPage): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4/dist/chart.umd.min.js"></script>
<script src="<?= HTML_PATH ?>inc/js/chart_support.js"></script>
<?php endif; ?>
<script>
    const rankingLegendClickHandler = function (e, legendItem, legend) {
        let chart = legend.chart;
        // no default click handler here
        // Chart.defaults.plugins.legend.onClick(e, legendItem, legend);

        let data = chart.data;
        let visibleInverters = "";

        for (let inverter of data.inverters) {
            let idx = findDatasetById(data.datasets, inverter);
            if (idx >= 0) {
                if (inverter === legendItem.text) {
                    if (legendItem.hidden) {
                        visibleInverters += inverter + ",";
                    }
                } else {
                    let meta = chart.getDatasetMeta(idx);
                    let isHidden = meta.hidden === null ? false : meta.hidden;
                    if (!isHidden) {
                        visibleInverters += inverter + ",";
                    }
                }
            }
        }

        let sort = <?= json_encode($sort, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.location.href = "?sort=" + sort +
            "&inverters=" + stripLastChar(visibleInverters) +
            "&months=" + getSelectedMonths() +
            "&years=" + getSelectedYears();
        chart.update();
    }

    $(function () {
            const ctx = document.getElementById('day_ranking_chart_canvas').getContext("2d");
            Chart.defaults.color = '<?= $colors['color_chart_text_title'] ?>';
            new Chart(ctx, {
                data: {
                    labels: [<?= $labels ?>],
                    inverters: [<?= $plantNames ?>],
                    datasets: [<?= $strdataseries  ?>],
                    myColors: <?= json_encode(colorsPerInverterJS()) ?>,
                    maxIndex: 99,
                },
                options: {
                    maintainAspectRatio: false,
                    scales: {
                        x: {
                            stacked: true,
                        },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            title: {
                                display: true,
                                text: '<?= getTxt("total") ?> (kWh)'
                            },
                            ticks: {
                                callback: function (value) {
                                    return (value).toFixed(0)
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
                            labels: {
                                filter: item => !item.text.includes('line'),
                                generateLabels: function (chart) {
                                    const visibleInverters = <?= json_encode($visibleInvertersArray, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                                    return chart.data.inverters.map(function (inverter) {
                                        const vis = !visibleInverters.includes(inverter);
                                        let idx = findDatasetById(chart.data.datasets, inverter);
                                        return (
                                            {
                                                datasetIndex: idx,
                                                text: inverter,
                                                hidden: vis,
                                                fillStyle: chart.data.datasets[idx].myColor,
                                                strokeStyle: chart.data.datasets[idx].myColor,
                                            })
                                    })
                                }
                            },
                            onClick: rankingLegendClickHandler,
                        },
                        subtitle: {
                            display: true,
                            text: <?= $subtitleJson ?>,
                            padding: {top: 5, left: 0, right: 0, bottom: 3},
                        },
                    },
                    onClick: (event, elements, chart) => {
                        if (elements[0]) {
                            const i = elements[0].index;
                            const url = chart.data.datasets[0].data[i].url;
                            if (url.length > 0) {
                                location.href = url;
                            }
                        }
                    }
                },
                plugins: [getPlugin()],
            });
        }
    )

</script>