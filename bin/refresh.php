<?php
// Updates the cache. Run every minute: a source is only fetched once its cache is 10 minutes old,
// so one that failed is retried a minute later without fetching the others again.
// A failed source keeps its previous cache file, which the page then marks as outdated.

require __DIR__ . '/../src/lib.php';

const REFRESH_AFTER = 590;

[$towns] = loadKlangValley();

$jobs = [
    // Keep only Klang Valley towns, so the page doesn't parse the whole country
    'forecast' => function () use ($towns) {
        $rows = fetchData(FORECAST_URL);
        if ($rows === null) return null;
        $rows = array_values(array_filter($rows, fn($r) => isset($towns[$r['location']['location_id'] ?? ''])));
        return $rows ?: null;
    },

    // An empty list is valid here: it means there are no warnings
    'warnings' => fn() => fetchData(WARNING_URL),

    'current' => function () {
        $rows = fetchData('https://api.open-meteo.com/v1/forecast?' . http_build_query([
            'latitude'  => implode(',', array_column(TOWN_COORDS, 0)),
            'longitude' => implode(',', array_column(TOWN_COORDS, 1)),
            'current'   => 'temperature_2m,relative_humidity_2m,weathercode,windspeed_10m,winddirection_10m,'
                         . 'apparent_temperature,dewpoint_2m,precipitation,cloudcover,surface_pressure,visibility,is_day',
            'timezone'  => 'Asia/Kuala_Lumpur',
        ]));
        if ($rows === null || count($rows) !== count(TOWN_COORDS)) return null;
        return array_combine(array_keys(TOWN_COORDS), array_column($rows, 'current'));
    },

    'advisory' => function () {
        $lines = getAdvisoryOcrLines();
        if ($lines === null) return null;
        // Unreadable text is stored as empty, and the page links to the original image instead
        [$text, $issued] = parseAdvisoryOcr($lines) ?? ['', ''];
        return ['text' => $text, 'issued' => $issued];
    },
];

foreach ($jobs as $name => $job) {
    $cache = readCache($name);
    if ($cache['updated'] !== null && time() - $cache['updated'] < REFRESH_AFTER) continue;
    try {
        $data = $job();
        $ok   = $data !== null && writeCache($name, $data);
    } catch (Throwable $ex) {
        fwrite(STDERR, "$name: {$ex->getMessage()}\n");
        $ok = false;
    }
    echo date('c'), " $name: ", $ok ? 'ok' : 'FAILED', "\n";
}
