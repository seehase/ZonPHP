<?php
global $params, $colors, $month_local, $visibleInvertersJS, $years, $sort, $selectedMonths, $selectedYears;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";

unset($agegevens);
unset($adatum);
unset($fgemiddelde);
unset($amaxref);

include_once ROOT_DIR . "/inc/header.php";
include_once "../charts/ranking_chart.php";
?>

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . "/inc/topmenu.php"; ?>
    </div>

    <div id="resize" class="bigCharts">
        <div id="chart_header" class="<?= HEADER_CLASS ?> has-controls">
            <h2><?= getTxt("ranking"); ?></h2>
            <div class="block2">
                <button type="button" onclick="toggleText()" class="p-1 btn btn-zonphp" id="toggle"><?= getTxt($sort); ?></button>
                <button type="button" onclick="myPrompt()" class="p-1 btn btn-zonphp" id="myPrompt"><?= getTxt("filter"); ?></button>
            </div>
            <script>
                $(document).ready(function () {
                    updateCheckedYears();
                    updateCheckedMonths();
                });

                let sort = "<?= $sort ?>";

                function myOK() {
                    window.location.href = "?sort=" + sort +
                        "&inverters=" + "<?= $visibleInvertersJS ?>" +
                        "&months=" + getSelectedMonths() +
                        "&years=" + getSelectedYears();
                }

                function toggleText() {
                    let x = document.getElementById("toggle");
                    if (sort === "desc") {
                        x.textContent = "<?= getTxt("asc"); ?>";
                        sort = "asc";
                    } else {
                        x.textContent = "<?= getTxt("desc"); ?>";
                        sort = "desc";
                    }

                    window.location.href = "?sort=" + sort +
                        "&inverters=" + "<?= $visibleInvertersJS ?>" +
                        "&months=" + getSelectedMonths() +
                        "&years=" + getSelectedYears();
                }
            </script>
        </div><!--.chart_header-->

        <div id="top31_chart" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="day_ranking_chart_canvas"></canvas>
        </div>
    </div>

    <dialog id="prompt" role="alertdialog" aria-labelledby="prompt-dialog-heading">
        <h2 id="prompt-dialog-heading"><?= getTxt("filter"); ?></h2>
        <div class="table_component">
            <table>
                <thead>
                <tr>
                    <th><?= getTxt("month"); ?></th>
                    <th><?= getTxt("year"); ?></th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>
                        <input type='checkbox' id='all_months' name='all_months' value='all_months'
                               onclick="checkMonths()">
                        <label for='all_months'> <?= getTxt("all") ?></label><br>
                    </td>
                    <td>
                        <input type='checkbox' id='all_year' name='all_years' value='all_year'
                               onclick="checkYears()">
                        <label for='all_year'> <?= getTxt("all") ?></label><br>
                    </td>
                </tr>
                <tr>
                    <td>
                        <?php
                        for ($k = 1; $k <= count($month_local); $k++) {
                            echo "<input type='checkbox' id='$k' name='months' value='$k'" . getIsCheckedString($k, $selectedMonths) . " onclick='updateCheckedMonths()'> ";
                            echo "<label for='$k'>" . $month_local[$k]['MMMM'] . "</label><br>";
                        }
                        ?>
                    </td>
                    <td>
                        <?php
                        foreach ($years as $item) {
                            echo "<input type='checkbox' id='$item' name='years' value='$item' " . getIsCheckedString($item, $selectedYears) . "  onclick='updateCheckedYears()'> ";
                            echo "<label for='$item'> " . $item . "</label><br>";
                        }
                        ?>
                    </td>
                </tr>
                </tbody>
            </table>
        </div>
        <br>
        <p class="button-row">
            <button class="p-1 btn btn-zonphp" name="cancel" onclick="myCancel()"><?= getTxt("cancel"); ?></button>
            &nbsp; &nbsp;
            <button class="p-1 btn btn-zonphp" name="ok" onclick="myOK()"><?= getTxt("ok"); ?></button>
        </p>
    </dialog>

    <div id="footer_index">
        <?php include_once ROOT_DIR . "/inc/footer.php"; ?>
    </div>
    <br>
</div><!-- closing ".page-content" -->
</body>
</html>
