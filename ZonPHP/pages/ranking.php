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
            <h2><?= h(getTxt("ranking")); ?></h2>
            <div class="block2">
                <button type="button" onclick="toggleText()" class="p-1 btn btn-zonphp" id="toggle"><?= h(getTxt($sort)); ?></button>
                <button type="button" onclick="myPrompt()" class="p-1 btn btn-zonphp" id="myPrompt"><?= h(getTxt("filter")); ?></button>
            </div>
            <script>
                $(document).ready(function () {
                    updateCheckedYears();
                    updateCheckedMonths();
                });

                let sort = <?= json_encode($sort, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                const visibleInvertersParam = <?= json_encode($visibleInvertersJS, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

                function myOK() {
                    window.location.href = "?sort=" + encodeURIComponent(sort) +
                        "&inverters=" + encodeURIComponent(visibleInvertersParam) +
                        "&months=" + encodeURIComponent(getSelectedMonths()) +
                        "&years=" + encodeURIComponent(getSelectedYears());
                }

                function toggleText() {
                    let x = document.getElementById("toggle");
                    if (sort === "desc") {
                        x.textContent = <?= json_encode(getTxt("asc"), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                        sort = "asc";
                    } else {
                        x.textContent = <?= json_encode(getTxt("desc"), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
                        sort = "desc";
                    }

                    window.location.href = "?sort=" + encodeURIComponent(sort) +
                        "&inverters=" + encodeURIComponent(visibleInvertersParam) +
                        "&months=" + encodeURIComponent(getSelectedMonths()) +
                        "&years=" + encodeURIComponent(getSelectedYears());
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
                            $mLabel = h($month_local[$k]['MMMM']);
                            echo "<input type='checkbox' id='$k' name='months' value='$k'" . getIsCheckedString($k, $selectedMonths) . " onclick='updateCheckedMonths()'> ";
                            echo "<label for='$k'>" . $mLabel . "</label><br>";
                        }
                        ?>
                    </td>
                    <td>
                        <?php
                        foreach ($years as $item) {
                            $safeYear = h($item);
                            echo "<input type='checkbox' id='$safeYear' name='years' value='$safeYear' " . getIsCheckedString($item, $selectedYears) . "  onclick='updateCheckedYears()'> ";
                            echo "<label for='$safeYear'> " . $safeYear . "</label><br>";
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
