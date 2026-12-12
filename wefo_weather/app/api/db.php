<?php
// Shared SQLite connection, configuration and JSON helpers.
// Home Assistant edition: one place (the HA home zone), no users, no login. The app only listens to the Supervisor's ingress
// (see router.php), so the Home Assistant login is the only gate.
declare(strict_types=1);

if (!function_exists('str_contains')) { function str_contains(string $h, string $n): bool { return $n === '' || strpos($h, $n) !== false; } }
if (!function_exists('str_starts_with')) { function str_starts_with(string $h, string $n): bool { return strncmp($h, $n, strlen($n)) === 0; } }
ini_set('display_errors', '0');
set_exception_handler(function (Throwable $e) {
    app_log('error', 'Exception: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    if (PHP_SAPI === 'cli') { fwrite(STDERR, 'Server error: ' . $e->getMessage() . "\n"); exit(1); }
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Server error: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
});
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        app_log('error', 'PHP error: ' . $e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')');
        if (headers_sent()) return;
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'PHP error: ' . $e['message']], JSON_UNESCAPED_UNICODE);
    }
});

/* Log line for the add-on's Log tab (stderr). kind: error | job. Never throws. */
function app_log(string $kind, string $message, ?string $user = null): void
{
    @file_put_contents('php://stderr', '[' . gmdate('Y-m-d H:i:s') . '] ' . $kind . ': ' . $message . "\n");
}

/* Read one row / one value and CLOSE the statement. A SELECT whose cursor is left open keeps a read snapshot
   alive; with WAL, a later write on the same connection then fails at once with "database is locked". */
function fetch_one(PDOStatement $st): ?array
{
    $rows = $st->fetchAll();
    $st->closeCursor();
    return $rows[0] ?? null;
}

function fetch_col(PDOStatement $st)
{
    $rows = $st->fetchAll(PDO::FETCH_COLUMN);
    $st->closeCursor();
    return $rows ? $rows[0] : false;
}

function data_dir(): string
{
    $d = getenv('WEFO_DATA_DIR');
    return ($d !== false && $d !== '') ? $d : __DIR__ . '/../data';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = data_dir();
    if (!extension_loaded('pdo_sqlite')) json_out(['error' => 'The PHP extension pdo_sqlite is missing'], 500);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) json_out(['error' => 'Cannot create the data directory ' . $dir], 500);
    if (!is_writable($dir)) json_out(['error' => 'The data directory ' . $dir . ' is not writable'], 500);
    try {
        $pdo = new PDO('sqlite:' . $dir . '/wefo.sqlite');
    } catch (PDOException $e) {
        json_out(['error' => 'Database error: ' . $e->getMessage()], 500);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // wait for a competing writer instead of failing with "database is locked"; WAL so readers never block the writer
    $pdo->exec('PRAGMA busy_timeout = 15000');
    try { $pdo->exec('PRAGMA journal_mode = WAL'); $pdo->exec('PRAGMA synchronous = NORMAL'); } catch (PDOException $e) { /* keep the default mode */ }
    $pdo->exec('CREATE TABLE IF NOT EXISTS cache (
        k TEXT PRIMARY KEY,
        body TEXT NOT NULL,
        fetched_at INTEGER NOT NULL
    )');
    // Long-term daily history of the home place (loc_id is always 1; downloaded once, then cached here)
    $pdo->exec('CREATE TABLE IF NOT EXISTS history_daily (
        loc_id INTEGER NOT NULL,
        d TEXT NOT NULL,
        tmax REAL, tmin REAL, tmean REAL, prcp REAL, wmax REAL, gust REAL, snow REAL,
        PRIMARY KEY (loc_id, d)
    ) WITHOUT ROWID');
    $pdo->exec('CREATE TABLE IF NOT EXISTS history_meta (
        loc_id INTEGER PRIMARY KEY,
        grid_lat REAL, grid_lon REAL, elevation REAL, timezone TEXT,
        first_date TEXT, last_date TEXT, fetched_at INTEGER NOT NULL
    )');
    return $pdo;
}

/* Settings: the app options (/data/options.json, written by the Supervisor from the add-on's Configuration tab) and, for
   development, WEFO_* environment variables, which win. A missing key just leaves its feature at the default. */
function app_config(): array
{
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $cfg = [];
    $f = getenv('WEFO_OPTIONS_FILE') ?: '/data/options.json';
    if (is_file($f)) {
        $j = json_decode((string)@file_get_contents($f), true);
        if (is_array($j)) $cfg = $j;
    }
    if (array_key_exists('poseidon', $cfg)) $cfg['poseidon_enabled'] = $cfg['poseidon'];
    foreach (['google_weather_api_key' => 'WEFO_GOOGLE_WEATHER_API_KEY', 'ssl_verify' => 'WEFO_SSL_VERIFY', 'poseidon_enabled' => 'WEFO_POSEIDON_ENABLED',
              'latitude' => 'WEFO_LATITUDE', 'longitude' => 'WEFO_LONGITUDE', 'elevation' => 'WEFO_ELEVATION', 'location_name' => 'WEFO_LOCATION_NAME',
              'language' => 'WEFO_LANGUAGE'] as $key => $env) {
        $v = getenv($env);
        if ($v !== false && $v !== '') $cfg[$key] = $v;
    }
    return $cfg;
}

function json_out($data, int $code = 200): void
{
    if ($code >= 500) app_log('error', 'HTTP ' . $code . ': ' . (is_array($data) ? (string)($data['error'] ?? '') : '') . ' [' . basename((string)($_SERVER['SCRIPT_NAME'] ?? 'cli')) . ']');
    if (PHP_SAPI === 'cli' && $code >= 400) { fwrite(STDERR, 'error ' . $code . ': ' . (is_array($data) ? (string)($data['error'] ?? '') : '') . "\n"); exit(1); }   // command-line jobs must fail with a non-zero exit code
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Should outgoing HTTPS calls verify the server certificate? Yes, unless the options (or WEFO_SSL_VERIFY) say 0 / false.
function ssl_verify(): bool
{
    $v = app_config()['ssl_verify'] ?? true;
    if (is_string($v)) $v = !in_array(strtolower(trim($v)), ['0', 'false', 'off', 'no', ''], true);
    return (bool)$v;
}

function http_get(string $url, int $timeout = 20): ?string
{
    // Test hook (development only): WEFO_MOCK_FILE = a PHP file returning fn(string $url): ?string, consulted before the network.
    static $mock = false;
    if ($mock === false) { $mf = getenv('WEFO_MOCK_FILE'); $mock = ($mf && is_file($mf)) ? (require $mf) : null; }
    if (is_callable($mock)) { $r = $mock($url); if ($r !== false) return $r; }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'wefo-weather-compare/1.0 (personal project)',
        CURLOPT_ENCODING => '',
        CURLOPT_SSL_VERIFYPEER => ssl_verify(),
    ]);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ($body !== false && $status === 200) ? $body : null;
}

/* Home Assistant's own configuration (home zone: latitude, longitude, elevation, name) through the Supervisor proxy.
   Needs `homeassistant_api: true` in config.yaml; the Supervisor puts the token in SUPERVISOR_TOKEN. Cached for 10 minutes. */
function ha_core_config(): ?array
{
    $tok = getenv('SUPERVISOR_TOKEN');
    if (!$tok) return null;
    $pdo = db();
    $st = $pdo->prepare('SELECT body, fetched_at FROM cache WHERE k = ?');
    $st->execute(['ha:config']);
    $row = fetch_one($st);
    if ($row && time() - (int)$row['fetched_at'] < 600) { $j = json_decode($row['body'], true); if (is_array($j)) return $j; }
    $ch = curl_init('http://supervisor/core/api/config');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok]]);
    $body = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $j = ($body !== false && $status === 200) ? json_decode((string)$body, true) : null;
    if (!is_array($j) || !isset($j['latitude'], $j['longitude'])) return $row ? (json_decode($row['body'], true) ?: null) : null;   // HA unreachable: the last known answer
    $keep = ['latitude' => $j['latitude'], 'longitude' => $j['longitude'], 'elevation' => $j['elevation'] ?? null, 'location_name' => $j['location_name'] ?? null];
    $pdo->prepare('INSERT OR REPLACE INTO cache (k, body, fetched_at) VALUES (?, ?, ?)')->execute(['ha:config', json_encode($keep), time()]);
    return $keep;
}

/* The one place of this app: the options' latitude / longitude when filled in, otherwise Home Assistant's home zone.
   Returns ['name', 'lat', 'lon', 'elevation' (m or null)]. When the place moves by more than ~2 km the stored climate history of the
   old place is dropped (it is downloaded again for the new one). */
function home_location(): array
{
    $c = app_config();
    $lat = $c['latitude'] ?? null; $lon = $c['longitude'] ?? null; $el = $c['elevation'] ?? null; $name = trim((string)($c['location_name'] ?? ''));
    if (!is_numeric($lat) || !is_numeric($lon)) {
        $ha = ha_core_config();
        if ($ha) {
            $lat = $ha['latitude']; $lon = $ha['longitude'];
            // Home Assistant's default elevation of 0 m means "not set": then the weather model's own terrain height is used.
            if (!is_numeric($el) && is_numeric($ha['elevation'] ?? null) && (float)$ha['elevation'] > 0) $el = $ha['elevation'];
            if ($name === '') $name = trim((string)($ha['location_name'] ?? ''));
        }
    }
    if (!is_numeric($lat) || !is_numeric($lon) || abs((float)$lat) > 90 || abs((float)$lon) > 180) {
        json_out(['error' => 'The home location is not known. Set it in Home Assistant (Settings > System > General) or fill in latitude and longitude in the app options.'], 503);
    }
    $lat = round((float)$lat, 4); $lon = round((float)$lon, 4);
    $pdo = db();
    $st = $pdo->prepare('SELECT body FROM cache WHERE k = ?');
    $st->execute(['home:coords']);
    $prev = json_decode((string)fetch_col($st), true);
    if (!is_array($prev) || abs($prev[0] - $lat) > 0.02 || abs($prev[1] - $lon) > 0.02) {
        if (is_array($prev)) { $pdo->exec('DELETE FROM history_daily'); $pdo->exec('DELETE FROM history_meta'); }
        $pdo->prepare('INSERT OR REPLACE INTO cache (k, body, fetched_at) VALUES (?, ?, ?)')->execute(['home:coords', json_encode([$lat, $lon]), time()]);
    }
    return ['name' => $name !== '' ? $name : 'Home', 'lat' => $lat, 'lon' => $lon, 'elevation' => is_numeric($el) ? (float)$el : null];
}
