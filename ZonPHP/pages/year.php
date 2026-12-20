<?php
global $locale, $params, $datum, $colors, $chartdate;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
include_once "../charts/year_chart.php";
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
            startView: "years",
            minViewMode: "years",

            autoclose: true,
        })
            .datepicker().on('changeYear', function (e) {
            const d = new Date(e.date.valueOf());
            const dates = new Date();
            const today = new Date(dates.getFullYear(), dates.getMonth(), dates.getDate());
            const day = today.getDate();
            const zonP = (d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + day);
            const url = "year.php?date=" + zonP;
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
                        onclick="window.location.href='?date=<?= date('Y-m-d', strtotime("-1 year", $chartdate)) ?>'"
                    <?php if ($_SESSION['date_minimum'] >= $chartdate) echo " hidden"; ?> >
                    <i class="fa fa-angle-left fa-lg"></i>
                </button>
                <span><?= h($datum) ?></span>
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m-d', strtotime("+1 year", $chartdate)) ?>'"
                    <?php if ($_SESSION['date_maximum'] <= $chartdate) echo " hidden"; ?> >
                    <i class="fa fa-angle-right fa-lg"></i>
                </button>
            </h2>
            <div class="block2">
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m-d', time()); ?>'"><?= getTxt("back_to_today") ?>
                </button>
                <div class="input-group date" id="datepicker" data-date-format="yyyy-mm-dd">
                    <input type='hidden' id='untilDate' class="form-control">
                    <button class="btn btn-zonphp"><i class="fa fa-calendar"></i></button>
                </div>
            </div>
        </div>
        <div id="year_chart" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="year_chart_canvas"></canvas>
        </div>
    </div>

    <div id="footer_index">
        <?php include_once ROOT_DIR . "/inc/footer.php"; ?>
    </div>
    <br>
</div><!-- closing ".page-content" -->


</body>
</html>
