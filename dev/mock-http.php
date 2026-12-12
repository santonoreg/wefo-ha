<?php
// Development aid: fake answers for the outside services (Open-Meteo, ensemble API, aviationweather.gov, MeteoAlarm), so the app can be
// run and looked at without internet access.   WEFO_MOCK_FILE=dev/mock-http.php WEFO_ALLOW_ANY=1 WEFO_LATITUDE=38.29 WEFO_LONGITUDE=21.77 \
//   WEFO_LOCATION_NAME=Σπίτι WEFO_DATA_DIR=/tmp/wefo-data php -S 127.0.0.1:8099 -t wefo_weather/app wefo_weather/app/router.php
// The numbers are invented; this file is not used in the add-on.
return function (string $url): string|false|null {
    $host = parse_url($url, PHP_URL_HOST);
    parse_str((string)parse_url($url, PHP_URL_QUERY), $q);
    $off = 7200;
    $day0 = gmmktime(0, 0, 0, (int)gmdate('n', time() + $off), (int)gmdate('j', time() + $off), (int)gmdate('Y', time() + $off));
    $time = []; for ($i = 0; $i < 168; $i++) $time[] = gmdate('Y-m-d\TH:i', $day0 + $i * 3600);
    $curve = function (int $i, int $seed, float $amp = 1.0) {
        $h = $i % 24;
        return 11 + 3 * sin(($h - 9) / 24 * 2 * M_PI) * $amp + 0.04 * $i - 1.2 * sin($i / 40) + (($seed * 7 + $i * 13) % 10) / 10 - 0.5;
    };
    if ($host === 'api.open-meteo.com') {
        $models = explode(',', $q['models']); $H = ['time' => $time];
        foreach ($models as $mi => $m) {
            $s = $mi + 1;
            for ($i = 0; $i < 168; $i++) {
                $wet = $i < 20 ? (($s + $i) % 5 !== 0) : (($i > 52 && $i < 60 && $s % 2) || ($i > 100 && $i < 104 && $s % 3 === 0));
                $rain = $wet ? round((0.4 + (($s * 3 + $i) % 7) / 7) * 1.2, 1) : 0.0;
                $H["temperature_2m_$m"][] = round($curve($i, $s), 1);
                $H["apparent_temperature_$m"][] = round($curve($i, $s) - 2, 1);
                $H["precipitation_$m"][] = $rain;
                $H["wind_speed_10m_$m"][] = round(7 + 5 * sin($i / 9 + $s) + ($i < 20 ? 6 : 0), 1);
                $H["wind_gusts_10m_$m"][] = round(14 + 9 * sin($i / 9 + $s) + ($i < 20 ? 8 : 0), 1);
                $H["wind_direction_10m_$m"][] = (200 + $s * 9 + $i * 2) % 360;
                $H["cloud_cover_$m"][] = (int)max(0, min(100, $wet ? 88 + $s : 45 + 35 * sin($i / 11 + $s)));
                $H["relative_humidity_2m_$m"][] = (int)($wet ? 92 : 70 - 12 * sin(($i % 24 - 9) / 24 * 2 * M_PI));
                $H["pressure_msl_$m"][] = round(1007 + $i / 24 * 2.2 + $s * 0.1, 1);
                $H["weather_code_$m"][] = $wet ? ($rain > 1 ? 63 : 61) : ($i % 24 > 6 ? 2 : 1);
                $H["cape_$m"][] = $wet ? 40 + $s * 5 : 0;
                $H["lifted_index_$m"][] = null; $H["convective_inhibition_$m"][] = null;
                $H["is_day_$m"][] = ($i % 24 >= 7 && $i % 24 <= 17) ? 1 : 0;
            }
        }
        return json_encode(['latitude' => (float)$q['latitude'], 'longitude' => (float)$q['longitude'], 'elevation' => 12.0, 'timezone' => 'Europe/Athens', 'utc_offset_seconds' => $off, 'hourly' => $H]);
    }
    if ($host === 'ensemble-api.open-meteo.com') {
        $H = ['time' => $time];
        foreach (['ecmwf_ifs025_ensemble', 'gfs025_ensemble', 'icon_seamless_eps'] as $si => $sys) {
            foreach (range(0, 6) as $mem) {
                $suffix = $mem === 0 ? $sys : sprintf('member%02d_%s', $mem, $sys);
                for ($i = 0; $i < 168; $i++) {
                    $H["temperature_2m_$suffix"][] = round($curve($i, $mem + $si * 7, 1.1) + (($mem - 3) * 0.35), 1);
                    $H["precipitation_$suffix"][] = ($i < 20 ? (($mem + $i) % 3 ? 1.1 : 0.2) : (($i > 52 && $i < 60 && $mem % 2) ? 0.6 : 0.0));
                    $H["wind_speed_10m_$suffix"][] = round(8 + $mem + ($i < 20 ? 7 : 0), 1);
                    $H["wind_gusts_10m_$suffix"][] = round(16 + $mem * 2 + ($i < 20 ? 8 : 0), 1);
                }
            }
        }
        return json_encode(['hourly' => $H]);
    }
    if ($host === 'aviationweather.gov') {
        return json_encode([['icaoId' => 'LGRX', 'name' => 'Araxos Arpt, J, GR', 'lat' => 38.15, 'lon' => 21.43, 'temp' => 13, 'dewp' => 12, 'wspd' => 0, 'obsTime' => time() - 600, 'wxString' => '']]);
    }
    if ($host === 'feeds.meteoalarm.org') {
        $mk = fn($type, $lvl, $ev, $evEl, $areas) => ['alert' => ['info' => [
            ['language' => 'en-GR', 'event' => $ev, 'onset' => gmdate('c', time() - 3600), 'expires' => gmdate('c', time() + 86400), 'parameter' => [['valueName' => 'awareness_type', 'value' => (string)$type], ['valueName' => 'awareness_level', 'value' => (string)$lvl]],
             'area' => array_map(fn($a) => ['areaDesc' => $a[0], 'geocode' => [['value' => $a[2]]]], $areas)],
            ['language' => 'el-GR', 'event' => $evEl, 'area' => array_map(fn($a) => ['areaDesc' => $a[1], 'geocode' => [['value' => $a[2]]]], $areas)]]]];
        return json_encode(['warnings' => [
            $mk(10, 2, 'Rain', 'Βροχή', [['North Aegean islands', 'Νησιά Βορειοανατολικού Αιγαίου', 'GR001'], ['Crete', 'Κρήτη', 'GR002']]),
            $mk(3, 2, 'Thunderstorm', 'Καταιγίδες', [['Dodecanese', 'Δωδεκάνησα', 'GR003']]),
        ]]);
    }
    if ($host === 'archive-api.open-meteo.com') {
        $a = strtotime($q['start_date'] . ' UTC'); $b = strtotime($q['end_date'] . ' UTC'); $D = ['time' => [], 'temperature_2m_max' => [], 'temperature_2m_min' => [], 'temperature_2m_mean' => [], 'precipitation_sum' => [], 'wind_speed_10m_max' => [], 'wind_gusts_10m_max' => [], 'snowfall_sum' => []];
        for ($t = $a; $t <= $b; $t += 86400) {
            $doy = (int)gmdate('z', $t); $yr = (int)gmdate('Y', $t); $m = 17.5 - 8 * cos(($doy - 15) / 365 * 2 * M_PI) + ($yr - 1940) * 0.012 + (crc32("$t") % 40) / 10 - 2;
            $D['time'][] = gmdate('Y-m-d', $t); $D['temperature_2m_mean'][] = round($m, 1); $D['temperature_2m_max'][] = round($m + 4, 1); $D['temperature_2m_min'][] = round($m - 4, 1);
            $D['precipitation_sum'][] = (crc32("p$t") % 100 < 22 + 12 * cos(($doy - 5) / 365 * 2 * M_PI)) ? round((crc32("q$t") % 120) / 5, 1) : 0.0;
            $D['wind_speed_10m_max'][] = round(15 + (crc32("w$t") % 20), 1); $D['wind_gusts_10m_max'][] = round(30 + (crc32("g$t") % 40), 1); $D['snowfall_sum'][] = 0.0;
        }
        return json_encode(['latitude' => 38.3, 'longitude' => 21.8, 'elevation' => 20.0, 'timezone' => 'Europe/Athens', 'daily' => $D]);
    }
    return null;   // everything else (Yr, POSEIDON, Previous Runs ...) "fails": the app keeps going without it
};
