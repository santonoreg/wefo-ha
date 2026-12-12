<?php
// The multi-model forecast as one function, shared by api/forecast.php (the app) and api/v1/ (the REST API for Home Assistant).
// forecast_build() returns ['body' => JSON string, 'cache' => 'HIT'|'MISS'] or ['error' => message, 'status' => HTTP status].
// The JSON is exactly what api/forecast.php has always sent (see that file for the shape).
declare(strict_types=1);
require_once __DIR__ . '/google_weather.php';
require_once __DIR__ . '/poseidon.php';

const CACHE_TTL = 1800; // 30 λεπτά

function yr_code(string $s): int
{
    $heavy = str_contains($s, 'heavy');
    if (str_contains($s, 'thunder')) return 95;
    if (str_contains($s, 'snow')) return $heavy ? 75 : (str_contains($s, 'showers') ? 85 : 73);
    if (str_contains($s, 'sleet')) return 68;
    if (str_contains($s, 'showers')) return $heavy ? 82 : 80;
    if (str_contains($s, 'rain')) return $heavy ? 65 : (str_contains($s, 'light') ? 61 : 63);
    if (str_contains($s, 'fog')) return 45;
    if (str_starts_with($s, 'cloudy')) return 3;
    if (str_starts_with($s, 'partlycloudy')) return 2;
    if (str_starts_with($s, 'fair')) return 1;
    return 0;
}

function forecast_build(float $lat, float $lon, ?float $elev = null, bool $refresh = false): array
{
    $CATALOG = require __DIR__ . '/models.php';   // id => name, resolution, area, family … (single source of truth)
    $POSEIDON_ON = poseidon_enabled();
    if (!$POSEIDON_ON) unset($CATALOG['poseidon_meteo']);
    $MODELS = array_map(fn($m) => $m['name'], $CATALOG);                                          // every model WeFO knows
    $OM_MODELS = array_filter($MODELS, fn($id) => empty($CATALOG[$id]['source']), ARRAY_FILTER_USE_KEY);   // the ones Open-Meteo serves
    $VARS = ['temperature_2m', 'apparent_temperature', 'precipitation', 'wind_speed_10m', 'wind_gusts_10m',
             'wind_direction_10m', 'cloud_cover', 'relative_humidity_2m', 'pressure_msl', 'weather_code', 'cape', 'lifted_index', 'convective_inhibition', 'is_day'];
    // lifted_index: GFS and CMA only; convective_inhibition: GFS, ICON, UKMO, CMA, KNMI, DMI, MET Nordic (checked for Greece); lightning_potential: no model returns it there


    $pdo = db();
    $key = "fc:" . substr(md5(implode(',', array_keys($CATALOG)) . ($POSEIDON_ON ? '+p' : '')), 0, 6) . ":$lat:$lon" . ($elev !== null ? ":e$elev" : '');   // the model list is part of the key
    if (!$refresh) {
        $st = $pdo->prepare('SELECT body, fetched_at FROM cache WHERE k = ?');
        $st->execute([$key]);
        if (($row = fetch_one($st)) && time() - (int)$row['fetched_at'] < CACHE_TTL) return ['body' => (string)$row['body'], 'cache' => 'HIT'];
    }

    $url = 'https://api.open-meteo.com/v1/forecast?' . http_build_query([
        'latitude' => $lat, 'longitude' => $lon,
        'hourly' => implode(',', $VARS),
        'models' => implode(',', array_keys($OM_MODELS)),
        'timezone' => 'auto', 'forecast_days' => 7,
    ] + ($elev !== null ? ['elevation' => $elev] : []));
    $body = http_get($url);
    $om = $body ? json_decode($body, true) : null;
    if (!$om || !isset($om['hourly']['time'])) return ['error' => 'Failed to fetch data from Open-Meteo', 'status' => 502];

    $time = $om['hourly']['time'];
    $offset = (int)($om['utc_offset_seconds'] ?? 0);
    $providers = [];

    foreach ($OM_MODELS as $id => $name) {
        $h = [];
        $has = false;
        foreach ($VARS as $v) {
            $arr = $om['hourly']["{$v}_{$id}"] ?? array_fill(0, count($time), null);
            $h[$v] = $arr;
            if ($v !== 'is_day' && array_filter($arr, fn($x) => $x !== null)) $has = true;
        }
        $c = $CATALOG[$id];
        if ($has) $providers[] = ['id' => $id, 'name' => $name, 'res' => $c['res'], 'area' => $c['area'], 'family' => $c['family'], 'hourly' => $h];
    }

    // POSEIDON (HCMR): a separate regional model for the Mediterranean (see api/poseidon.php for what it is and the terms of use). Optional: any failure = no such provider.
    if ($POSEIDON_ON) {
        $ps = fetch_poseidon($lat, $lon, $time, $offset, $VARS);
        if ($ps) {
            $c = $CATALOG['poseidon_meteo'];
            $providers[] = ['id' => 'poseidon_meteo', 'name' => $c['name'], 'res' => $c['res'], 'area' => $c['area'], 'family' => $c['family'], 'hourly' => $ps['hourly']];
        }
    }

    // Optional: Google WeatherNext 3 via the Google Maps Platform Weather API — only if a key is
    // configured (see api/config.example.php). Absent/failed key => silently no such provider.
    $googleKey = (string)(app_config()['google_weather_api_key'] ?? '');
    if ($googleKey !== '') {
        $g = fetch_google_weathernext($pdo, $lat, $lon, $googleKey, $time, $offset);
        if ($g) $providers[] = $g;
    }

    $out = json_encode([
        'lat' => $lat, 'lon' => $lon,
        'timezone' => $om['timezone'] ?? null,
        'utc_offset_seconds' => $offset,
        'elevation' => $om['elevation'] ?? null,
        'generated' => gmdate('c'),
        'time' => $time,
        'models_known' => $MODELS,   // every model WeFO knows (the UI lists those without data for this place as "no coverage")
        'providers' => $providers,
    ], JSON_UNESCAPED_UNICODE);

    $pdo->prepare('INSERT OR REPLACE INTO cache (k, body, fetched_at) VALUES (?, ?, ?)')->execute([$key, $out, time()]);
    return ['body' => $out, 'cache' => 'MISS'];
}
