<?php
global $locale, $params, $chartdate, $datum, $colors, $nice_max_date;
include_once "../inc/init.php";
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    // Allow embedding this dedicated iframe endpoint from self and WeeWX while
    // keeping X-Frame-Options: SAMEORIGIN from inc/init.php on all regular pages.
    header_remove('X-Frame-Options');
    header("Content-Security-Policy: frame-ancestors 'self' https://weewx.seehausen.org http://192.168.111.10");
}
include_once ROOT_DIR . "/inc/connect.php";
include_once ROOT_DIR . "/inc/header.php";
$isIframe = true;
include_once "../charts/day_chart.php";
?>

<?php
$padding = '- 0px';
$corners = 'border-bottom-left-radius: 0px !important; border-bottom-right-radius: 0px;';
?>

<canvas id="day_chart_canvas"></canvas>

</body>
</html>
