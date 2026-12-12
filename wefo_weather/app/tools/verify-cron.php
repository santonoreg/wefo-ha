<?php
// Model-reliability job (command line only):   php tools/verify-cron.php
//
// Does the heavy computation of api/verify_lib.php for the home place — for Greece the pool of every METAR airport station, all models,
// and every lead time from the Previous Runs API — and stores it in the cache, so that api/verify.php never makes the page wait.
// This only SCORES the models that are already in the comparison against observations; it does not train or build any model.
// run.sh starts it a couple of minutes after the app starts and then once every 24 hours (turn it off with the app option "reliability_job").
// Exit code: 0 = ok, 1 = failed (the reason is written to the app's Log).
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../api/verify_lib.php';
set_time_limit(0);
$home = home_location();
$lat = round($home['lat'], 2);
$lon = round($home['lon'], 2);
$t0 = microtime(true);
$pdo = db();
$key = verify_cache_key($lat, $lon);
try {
    $r = verify_compute($pdo, $lat, $lon, true);
} catch (Throwable $e) {
    app_log('error', 'Reliability job failed: ' . $e->getMessage());
    exit(1);
}
verify_store($pdo, $key, $r);
app_log('job', sprintf('Reliability job ok (%s): %d models, %d hours, %.0f s', $key, count($r['models']), $r['hours'], microtime(true) - $t0));
