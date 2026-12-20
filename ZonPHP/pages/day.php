<?php
global $locale, $params, $chartdate, $datum, $colors, $nice_max_date;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
include_once "../charts/day_chart.php";
?>

<script>
    const start = '<?= date('Y-m-d', $_SESSION['date_minimum']) ?>';
    const language = '<?= substr($locale, 0, 2) ?>';
    $(document).ready(function () {
        $('#datepicker').datepicker({
            setDate: new Date(),
            startDate: start,
            endDate: '+0d',
            language: language,
            todayHighlight: true,
            autoclose: true,
        })
            .datepicker().on('changeDate', function (e) {
            const url = "day.php?date=" + e.format();
            window.open(url, "_self");

        });
    });
</script>

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . "/inc/topmenu.php"; ?>
    </div>

    <div id="resize" class="bigCharts">
        <div id="chart_header" class="<?= HEADER_CLASS ?> has-controls">
            <h2>
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m-d', strtotime("-1 day", $chartdate)) ?>'"
                    <?php if ($_SESSION['date_minimum'] >= $chartdate) echo " hidden"; ?> >
                    <i class="fa fa-angle-left fa-lg"></i>
                </button>
                <span><?= h($datum) ?></span>
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m-d', strtotime("+1 day", $chartdate)) ?>'"
                    <?php if ($_SESSION['date_maximum'] <= $chartdate) echo " hidden"; ?> >
                    <i class="fa fa-angle-right fa-lg"></i>
                </button>
            </h2>
            <div class="block2">
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m-d', time()) ?>'"><?= getTxt("back_to_today") ?>
                </button>
                <div class="input-group date" id="datepicker" data-date-format="yyyy-mm-dd">
                    <input type='hidden' id='untilDate' class="form-control">
                    <button class="btn btn-zonphp"><i class="fa fa-calendar"></i></button>
                </div>
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= $nice_max_date ?>'"><?= getTxt("max") ?>
                </button>
                <button class="btn btn-zonphp"
                        onclick="window.myChart.resetZoom()"><?= getTxt("reset_zoom") ?>
                </button>
            </div>
        </div>
        <div id="mycontainer" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="day_chart_canvas"></canvas>
        </div>
    </div>

    <div id="footer_index">
        <?php include_once ROOT_DIR . "/inc/footer.php"; ?>
    </div>
    <br>
</div>

</body>
</html>
