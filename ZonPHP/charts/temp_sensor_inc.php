<?php

// ---Temperature SENSOR -----------------------------------------------------------------------------------------------------------

global $params, $chartdatestring, $con, $con_weewx, $max_first_val, $max_last_val, $colors;
$sensor_available = ($params['useWeewx'] == true);

$sensorid = 197190;
$sensortype = 1;
$temp_vals = array();

$weewx_table_name = $params['weewx']['tableName'];
$weewx_temp_column = $params['weewx']['tempColumn'];
$weewx_timestamp_column = $params['weewx']['timestampColumn'];
$weewx_temp_is_farenheit = $params['weewx']['tempInFahrenheit'];

$sensor_success = false;
$temp_unit = "°C";

if ($sensor_available) {
    $val_avg = 0;
    $result_sensor = 0;

    // get start and end of chartDateString in UnixTimeStamp
    $startUnixTimestamp = getMinUnixTimestamp($chartdatestring);
    $endUnixTimestamp = getMaxUnixTimestamp($chartdatestring);

    // init array for the hole day
    for ($i = $startUnixTimestamp; $i <= $endUnixTimestamp; $i += 300) {
        $temp_vals[$i] = "NaN";
    }

    $result_sensor = false;
    $stmt_sensor = false;
    if ($params['useWeewx']) {
        $validIdentifier = '/^[A-Za-z0-9_]+$/';
        if (preg_match($validIdentifier, (string)$weewx_table_name)
            && preg_match($validIdentifier, (string)$weewx_temp_column)
            && preg_match($validIdentifier, (string)$weewx_timestamp_column)
        ) {
            $sql_sensor =
                "SELECT dateTime, `$weewx_temp_column` AS val, FROM_UNIXTIME(dateTime) AS nicedate
                 FROM `$weewx_table_name`
                 WHERE `$weewx_timestamp_column` > ? AND `$weewx_timestamp_column` < ?
                 ORDER BY dateTime ASC";
            $stmt_sensor = mysqli_prepare($con_weewx, $sql_sensor);
            if ($stmt_sensor !== false) {
                mysqli_stmt_bind_param($stmt_sensor, "ii", $startUnixTimestamp, $endUnixTimestamp);
                if (mysqli_stmt_execute($stmt_sensor)) {
                    $result_sensor = mysqli_stmt_get_result($stmt_sensor);
                    $sensor_success = ($result_sensor !== false);
                } else {
                    error_log("temp_sensor_inc.php execute failed: " . mysqli_stmt_error($stmt_sensor));
                }
            } else {
                error_log("temp_sensor_inc.php prepare failed: " . mysqli_error($con_weewx));
            }
        } else {
            error_log("temp_sensor_inc.php: invalid weewx table or column identifier");
        }
    }

    if ($sensor_success && $result_sensor && mysqli_num_rows($result_sensor) != 0) {
        while ($row = mysqli_fetch_array($result_sensor)) {
            if (isset($row['val']) && $row['val'] != 0) {
                // array time = value only if != null
                if ($weewx_temp_is_farenheit) {
                    $val = number_format(($row['val'] - 32) * 5 / 9, 1); // F --> °C
                    $temp_unit = "°C";
                } else {
                    $val = number_format($row['val'], 1); // temp is already in °C
                    $temp_unit = "°F";
                }
                $temp_vals[$row['dateTime']] = $val;
            }
        }
    } else {
        // no data found
        $sensor_success = false;
    }
    if ($stmt_sensor !== false) {
        mysqli_stmt_close($stmt_sensor);
    }
}
// ---SENSOR -----------------------------------------------------------------------------------------------------------
// Temperature line --------------------------------------------------------------
$str_temp_vals = "";
$temp_serie = "";
if ($sensor_success) {
    foreach ($temp_vals as $time => $val) {
        if (($time >= $max_first_val) && ($time <= $max_last_val)) {
            $formatedVal = "NaN";
            if (is_numeric($val)) {
                $formatedVal = number_format($val, 1, '.', '');
                if($val < $minTemperature ){
                    $minTemperature = $val;
                }
                if($val > $maxTemperature){
                    $maxTemperature = $val;
                }
            }
            $str_temp_vals .= "{x:" . $time * 1000 . ", y: " . $formatedVal . " },";
        }
    }
    if ($maxTemperature-$minTemperature < 6 ) {
        $minTemperature = $minTemperature - 3;
        $maxTemperature = $maxTemperature + 3;
    }
}
