<?php
// The one place this app shows: the Home Assistant home zone (or the latitude / longitude set in the app options).
//   GET api/home.php  ->  {"id": 1, "name": "Σπίτι", "lat": 38.29, "lon": 21.77, "elevation": 12.0, "language": "el"}
declare(strict_types=1);
require __DIR__ . '/db.php';

$h = home_location();
$lang = (string)(app_config()['language'] ?? '');
json_out([
    'id' => 1, 'name' => $h['name'], 'lat' => $h['lat'], 'lon' => $h['lon'], 'elevation' => $h['elevation'],
    'language' => in_array($lang, ['el', 'en'], true) ? $lang : null,
]);
