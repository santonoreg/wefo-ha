<?php
// Single source of truth for the weather models WeFO knows about.
//
// Read by api/forecast.php (what to request + the metadata sent to the UI), api/verify.php (which models
// get a reliability score), api/astro.php / api/skypoints.php / api/tripweather.php (their small subsets,
// via the 'use' flags) and — through the forecast response — js/app.js (display names, resolution, family).
//
// Fields:
//   name     display name (the UI has its own translated names for some, in js/i18n.js "mn.<id>")
//   res      native grid resolution, for information only
//   area     where the model is genuinely good: 'global' or a short text for a regional model
//   region   [south, north, west, east] box of a regional model's own domain (null = global); outside of it a
//            "seamless" product silently returns another model's data (see 'fallback')
//   family   models of one family are not independent opinions (shared initial conditions / physics):
//            'ecmwf' = IFS, AIFS and everything that is ECMWF output underneath
//   fallback the family a regional "seamless" model turns into outside its domain (null = none)
//   verify   scored by api/verify.php (needs the model in the Open-Meteo Historical Forecast API)
//   source   where the data comes from when it is NOT the Open-Meteo forecast API (api/forecast.php fetches those itself; 'poseidon' = api/poseidon.php)
//   use      small subsets: astro (api/astro.php, api/skypoints.php), trip (api/tripweather.php)
//
// Only models that are good for Greece are listed. Left out on purpose: JMA, CMA GRAPES and BOM ACCESS (global but built for East Asia / Australia; lowest
// scores at the Greek METAR stations) and KNMI, DMI and MET Norway (north-European domains: over Greece they only return ECMWF again, i.e. a double count).
//
// Adding a model: confirm first with a real Open-Meteo call that it returns data for Greece.
return [
    'ecmwf_aifs025_single' => ['name' => 'ECMWF AIFS (AI)', 'res' => '0.25° (~25 km)', 'area' => 'global', 'region' => null, 'family' => 'ecmwf', 'fallback' => null, 'verify' => true, 'use' => ['trip']],
    'ecmwf_ifs025'         => ['name' => 'ECMWF IFS', 'res' => '0.25° (~25 km)', 'area' => 'global', 'region' => null, 'family' => 'ecmwf', 'fallback' => null, 'verify' => true, 'use' => ['astro', 'trip']],
    // 9 km HRES (the 0.25° line above is the open-data version of the same model). Confirmed to return data for Athens and Thessaloniki;
    // 'verify' stays false until the Historical Forecast / Previous Runs APIs have been confirmed to accept it (an unknown model name would fail the whole request).
    'ecmwf_ifs'            => ['name' => 'ECMWF IFS HRES (9 km)', 'res' => '9 km', 'area' => 'global', 'region' => null, 'family' => 'ecmwf', 'fallback' => null, 'verify' => false, 'use' => []],
    'gfs_seamless'         => ['name' => 'NOAA GFS', 'res' => '0.11–0.25° (11–25 km)', 'area' => 'global (HRRR over the USA)', 'region' => null, 'family' => 'gfs', 'fallback' => null, 'verify' => true, 'use' => ['astro', 'trip']],
    'icon_seamless'        => ['name' => 'DWD ICON', 'res' => '2 / 7 / 11 km', 'area' => 'global (ICON-D2 over Germany, ICON-EU over Europe)', 'region' => null, 'family' => 'icon', 'fallback' => null, 'verify' => true, 'use' => ['astro', 'trip']],
    'gem_seamless'         => ['name' => 'Environment Canada GEM', 'res' => '2.5–15 km', 'area' => 'global (finer over North America)', 'region' => null, 'family' => 'gem', 'fallback' => null, 'verify' => true, 'use' => ['trip']],
    'meteofrance_seamless' => ['name' => 'Météo-France', 'res' => '1.3–25 km', 'area' => 'global (AROME over France / W. Europe)', 'region' => null, 'family' => 'arpege', 'fallback' => null, 'verify' => true, 'use' => ['trip']],
    'ukmo_seamless'        => ['name' => 'UK Met Office', 'res' => '2–10 km', 'area' => 'global (UKV over the UK)', 'region' => null, 'family' => 'ukmo', 'fallback' => null, 'verify' => true, 'use' => ['trip']],
    // HCMR's POSEIDON weather system (SKIRON/Eta, 5 km, own assimilation; GFS boundaries). Not in Open-Meteo: api/poseidon.php reads the point endpoint of the website's map
    // (see the notes there: undocumented, personal-use terms). It is not scored by the verification (no archive of its forecasts), so it counts with weight 1.
    'poseidon_meteo'       => ['name' => 'POSEIDON (HCMR)', 'res' => '~5 km (1/20°), 3-hourly', 'area' => 'Mediterranean, Europe, N. Africa (HCMR SKIRON/Eta)', 'region' => [28.0, 48.0, -12.0, 42.0], 'family' => 'skiron', 'fallback' => null, 'verify' => false, 'use' => [], 'source' => 'poseidon'],
];
