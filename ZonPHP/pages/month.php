<?php
global $locale, $params, $chartdate, $datum, $colors;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
include_once ROOT_DIR . "/charts/month_chart.php";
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
            startView: "months",
            minViewMode: "months",
            autoclose: true,
        })
            .datepicker().on('changeMonth', function (e) {
            const d = new Date(e.date.valueOf());
            const zonP = (d.getFullYear() + '-' + (d.getMonth() + 1));
            const url = "month.php?date=" + zonP;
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
                        onclick="window.location.href='?date=<?= date('Y-m', strtotime("-1 months", $chartdate)) ?>'"
                    <?php if (date('Y-m', $_SESSION['date_minimum']) >= date('Y-m', $chartdate)) echo " hidden"; ?> >
                    <i class="fa fa-angle-left fa-lg"></i>
                </button>
                <span><?= h($datum) ?></span>
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m', strtotime("+1 months", $chartdate)) ?>'"
                    <?php if (date('Y-m', $_SESSION['date_maximum']) <= date('Y-m', $chartdate)) echo " hidden"; ?> >
                    <i class="fa fa-angle-right fa-lg"></i>
                </button>
            </h2>

            <div class="block2">
                <button class="btn btn-zonphp"
                        onclick="window.location.href='?date=<?= date('Y-m', time()) ?>'"><?= getTxt("back_to_today") ?>
                </button>
                <div class="input-group date" id="datepicker" data-date-format="yyyy-mm-dd">
                    <input type='hidden' id='untilDate' class="form-control">
                    <button class="btn btn-zonphp"><i class="fa fa-calendar"></i></button>
                </div>
            </div>
        </div>
        <div id="month_chart" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="month_chart_canvas"></canvas>
        </div>
    </div>

    <div id="footer_index">
        <?php include_once ROOT_DIR . "/inc/footer.php"; ?>
    </div>
    <br>
</div><!-- closing ".page-content" -->

</body>
</html>
