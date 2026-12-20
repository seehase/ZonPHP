<?php
global $chartdate, $params, $colors;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
include_once "../charts/months_chart.php";

$inverter = $_SESSION['plant'];
if (isset($_POST['inverter']) && in_array($_POST['inverter'], PLANT_NAMES, true)) {
    $inverter = $_POST['inverter'];
}
$nextyear = date("Y-m-d", strtotime("+1 year", $chartdate));
$prevyear = date("Y-m-d", strtotime("-1 year", $chartdate));
?>

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . "/inc/topmenu.php"; ?>
    </div>

    <div id="resize" class="bigCharts">
        <div id="chart_header" class="<?= HEADER_CLASS ?>">
            <h2><?= getTxt("chart_months_view"); ?></h2>
        </div>
        <div id="years_chart_<?= h($inverter) ?>" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="last_year_chart_canvas"></canvas>
        </div>
    </div>

    <div id="footer_index">
        <?php include_once ROOT_DIR . "/inc/footer.php"; ?>
    </div>
    <br>
</div><!-- closing ".page-content" -->
</body>
</html>
