<?php
global $params, $title, $colors, $years, $visibleInvertersArray, $selectedYears;
include_once "../inc/init.php";
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
include_once ROOT_DIR . "/charts/chart_support.php";
include_once ROOT_DIR . "/charts/years_cumulative_chart.php";
?>

<div id="page-content">
    <div id="menu_header_index">
        <?php include_once ROOT_DIR . "/inc/topmenu.php"; ?>
    </div>

    <div id="resize" class="bigCharts">
        <div id="chart_header" class="<?= HEADER_CLASS ?> has-controls">
            <h2><?= getTxt("chart_years_cumulative_view") ?></h2>
            <div class="block2">
                <button type="button" onclick="myPrompt()" class="p-1 btn btn-zonphp" id="myPrompt"><?= getTxt("filter"); ?></button>
            </div>
        </div>
        <script>
            function myOK() {
                window.location.href =
                    "?inverters=" + getSelectedInverters() +
                    "&years=" + getSelectedYears();
            }
        </script>
        <div id="universal" class="detail-chart-container"
             style="background-color: <?= $colors['color_chartbackground'] ?>;">
            <canvas id="cumulative_chart_canvas"></canvas>
        </div>
    </div>

    <dialog id="prompt" role="alertdialog" aria-labelledby="prompt-dialog-heading">
        <script>
            $(document).ready(function () {
                updateCheckedYears();
                updateCheckedInverters();
            });
        </script>

        <h2 id="prompt-dialog-heading"><?= getTxt("filter"); ?></h2>
        <div class="table_component">
            <table>
                <thead>
                <tr>
                    <th><?= getTxt("inverter"); ?></th>
                    <th><?= getTxt("year"); ?></th>
                </tr>
                </thead>
                <tbody>
                <tr>
                    <td>
                        <input type='checkbox' id='all_inverter' name='all_inverters' value='all_inverter'
                               onclick="checkInverters()">
                        <label for='all_inverter'> <?= getTxt("all") ?></label><br>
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
                        foreach (PLANT_NAMES as $inverter) {
                            $safeInv = h($inverter);
                            echo "<input type='checkbox' id='$safeInv' name='inverters' value='$safeInv'" . getIsCheckedString($inverter, $visibleInvertersArray) . " onclick='updateCheckedInverters()' >";
                            echo "<label for='$safeInv'>" . $safeInv . "</label><br>";
                        }
                        ?>
                    </td>
                    <td>
                        <?php
                        foreach ($years as $year) {
                            $safeYear = h($year);
                            echo "<input type='checkbox' id='$safeYear' name='years' value='$safeYear'" . getIsCheckedString($year, $selectedYears) . " onclick='updateCheckedYears()' >";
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
