<?php
global $params, $sum_per_year, $colors, $big_chart_height;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
include_once "../charts/years_chart.php";

$myKeys = array_keys($sum_per_year);
?>

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . "/inc/topmenu.php"; ?>
    </div>

    <div id="resize" class="bigCharts">
        <div id="chart_header" class="<?= HEADER_CLASS ?>">
            <h2><?= getTxt("chart_years_view") . "&nbsp;" . min($myKeys) . " - " . max($myKeys); ?></h2>
        </div>
        <div id="total_chart" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="total_chart_canvas"></canvas>
        </div>
    </div>

    <div id="footer_index">
        <?php include_once ROOT_DIR . "/inc/footer.php"; ?>
    </div>
    <br>
</div><!-- closing ".page-content" -->
</body>
</html>
