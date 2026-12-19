<?php
// Release number and the version of the data format (content/, data/). admin/upgrade.php compares
// ENW_SCHEMA with data/version.json and runs the migrations when the code is newer than the data.
define('ENW_VERSION', '3.0.0');
define('ENW_SCHEMA', 3);

/** The data version recorded by the last upgrade (data/version.json), or 0 when never upgraded. */
function enw_data_schema() {
    $f = dirname(__DIR__) . '/data/version.json';
    $d = is_file($f) ? json_decode((string) @file_get_contents($f), true) : null;
    return is_array($d) ? (int) ($d['schema'] ?? 0) : 0;
}

function enw_upgrade_needed() {
    return enw_data_schema() < ENW_SCHEMA;
}
