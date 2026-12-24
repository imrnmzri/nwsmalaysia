<?php
// Shared helpers for bin/refresh.php (writes the cache) and public/index.php (reads it).

date_default_timezone_set('Asia/Kuala_Lumpur');

const FORECAST_URL = 'https://api.data.gov.my/weather/forecast/';
const WARNING_URL  = 'https://api.data.gov.my/weather/warning/';
const ADVISORY_URL = 'https://www.met.gov.my/data/pocgn/ramalancuacasignifikan.jpg';
const RADAR_URL    = 'https://www.met.gov.my/data/radar_malaysia.gif';

// Data older than this is shown with an "outdated" notice.
const STALE_AFTER = 3600;

const KLANG_VALLEY_STATES = ['Selangor', 'WP Kuala Lumpur', 'WP Putrajaya'];

const DEFAULT_TOWN = 'Kuala Lumpur';

// Coordinates for current conditions, keyed by the exact town name in locations.csv.
const TOWN_COORDS = [
    'Ampang'           => [3.1478, 101.7544],
    'Bangi'            => [2.9000, 101.7833],
    'Bangsar'          => [3.1294, 101.6700],
    'Banting'          => [2.8136, 101.5019],
    'Batu Caves'       => [3.2380, 101.6820],
    'Bukit Bintang'    => [3.1466, 101.7102],
    'Cheras'           => [3.0804, 101.7493],
    'Cyberjaya'        => [2.9213, 101.6559],
    'Damansara'        => [3.1505, 101.6548],
    'Jalan Duta'       => [3.1700, 101.6690],
    'Kajang'           => [2.9932, 101.7877],
    'Kepong'           => [3.2140, 101.6402],
    'Kuala Kubu Bharu' => [3.5638, 101.6581],
    'Kuala Lumpur'     => [3.1390, 101.6869],
    'Kuala Selangor'   => [3.3500, 101.2500],
    'Pelabuhan Klang'  => [2.9996, 101.3929],
    'Petaling Jaya'    => [3.1073, 101.6067],
    'Putrajaya'        => [2.9264, 101.6964],
    'Rawang'           => [3.3197, 101.5742],
    'Sabak Bernam'     => [3.7698, 100.9879],
    'Selayang'         => [3.2115, 101.6390],
    'Semenyih'         => [2.9516, 101.8430],
    'Sentul'           => [3.1833, 101.6833],
    'Sepang'           => [2.7360, 101.7013],
    'Seri Kembangan'   => [3.0333, 101.7167],
    'Setapak'          => [3.1889, 101.7279],
    'Shah Alam'        => [3.0738, 101.5183],
    'Subang Jaya'      => [3.0565, 101.5851],
    'Sungai Besi'      => [3.0500, 101.7000],
];

// ── Locations ────────────────────────────────────────────────────────────────

// Returns [town id => town name, all Klang Valley place names]
function loadKlangValley(): array {
    $towns = [];
    $names = [];
    $fh = fopen(__DIR__ . '/../locations.csv', 'r');
    if ($fh === false) return [$towns, $names];
    fgetcsv($fh, null, ',', '"', ''); // header: type, id, name, state
    while (($row = fgetcsv($fh, null, ',', '"', '')) !== false) {
        if (count($row) < 4) continue;
        [$type, $id, $name, $state] = $row;
        if (!in_array($state, KLANG_VALLEY_STATES, true)) continue;
        $names[] = $name;
        if ($type === 'Town') $towns[$id] = $name;
    }
    fclose($fh);
    return [$towns, $names];
}

// ── Cache ────────────────────────────────────────────────────────────────────
// A file's modified time is the time of the last successful update.

function cachePath(string $name): string {
    return (getenv('CACHE_DIR') ?: __DIR__ . '/../cache') . "/$name.json";
}

// Write to a temp file and rename it, so readers never see a half-written file.
function writeCache(string $name, array $data): bool {
    $path = cachePath($name);
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) return false;
    $tmp = $path . '.tmp';
    return file_put_contents($tmp, $json) === strlen($json) && rename($tmp, $path);
}

// Returns ['data' => array|null, 'updated' => int|null, 'status' => 'ok'|'stale'|'missing']
function readCache(string $name): array {
    $path = cachePath($name);
    $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    if (!is_array($data)) return ['data' => null, 'updated' => null, 'status' => 'missing'];
    $updated = filemtime($path);
    return [
        'data'    => $data,
        'updated' => $updated,
        'status'  => (time() - $updated) > STALE_AFTER ? 'stale' : 'ok',
    ];
}

// ── Fetching (refresh.php only) ──────────────────────────────────────────────

function fetchRaw(string $url): ?string {
    $context = stream_context_create(['http' => ['timeout' => 20, 'user_agent' => 'WeatherApp/1.0']]);
    $body = @file_get_contents($url, false, $context);
    return $body === false ? null : $body;
}

// Returns the decoded list, or null if the response isn't a JSON list.
function fetchData(string $url): ?array {
    $body = fetchRaw($url);
    $data = $body === null ? null : json_decode($body, true);
    return is_array($data) && array_is_list($data) ? $data : null;
}

// OCR the advisory image. Returns one ['text' => ..., 'conf' => 0-100] per line.
function getAdvisoryOcrLines(): ?array {
    $image = fetchRaw(ADVISORY_URL);
    if ($image === null || strlen($image) < 1000) return null;

    $tmp = tempnam(sys_get_temp_dir(), 'advisory_');
    file_put_contents($tmp, $image);
    exec('tesseract ' . escapeshellarg($tmp) . ' stdout -l msa+eng --psm 6 tsv 2>/dev/null', $rows, $code);
    unlink($tmp);
    if ($code !== 0) return null;

    $lines = [];
    foreach ($rows as $row) {
        // level page block par line word left top width height conf text
        $c = explode("\t", $row);
        if (count($c) < 12 || $c[0] !== '5' || trim($c[11]) === '') continue;
        $key = "$c[2]-$c[3]-$c[4]";
        $lines[$key]['words'][] = trim($c[11]);
        $lines[$key]['confs'][] = (float) $c[10];
    }
    return array_values(array_map(fn($l) => [
        'text' => implode(' ', $l['words']),
        'conf' => array_sum($l['confs']) / count($l['confs']),
    ], $lines));
}

// Extract [body, issued] from OCR lines, or null if the text can't be trusted.
function parseAdvisoryOcr(array $lines): ?array {
    $minConf = 70;
    $body    = [];
    $issued  = '';
    foreach ($lines as $line) {
        // Checked before confidence: the logos beside this line drag its score down.
        if (preg_match('/Dikeluarkan\s*:.*?\d{1,2}[.:]\d{2}\s*(?:pagi|tengah\s*hari|petang|malam)/i', $line['text'], $m)) {
            $issued = $m[0];
            break;
        }
        if ($line['conf'] < $minConf) {
            if (!$body) continue;   // junk above the text, from the title graphic
            return null;            // a garbled line inside the text could change its meaning
        }
        $body[] = $line['text'];
    }
    if ($issued === '') return null;
    $text = preg_replace('/\s*Orang awam.+$/is', '', implode(' ', $body)); // trailing boilerplate
    return $text === '' ? null : [$text, $issued];
}

// ── Warnings ─────────────────────────────────────────────────────────────────

// Unexpired warnings that mention any Klang Valley state, district or town.
function klangValleyWarnings(array $warnings, array $placeNames, int $now): array {
    $keywords = array_unique(array_merge(KLANG_VALLEY_STATES, $placeNames, ['Lembah Klang', 'Klang Valley']));
    $pattern  = '/\b(?:' . implode('|', array_map(fn($k) => preg_quote($k, '/'), $keywords)) . ')\b/iu';

    return array_values(array_filter($warnings, function ($w) use ($pattern, $now) {
        if (empty($w['valid_from']) || empty($w['valid_to'])) return false;
        if (strtotime($w['valid_to']) < $now) return false;
        return preg_match($pattern, implode(' ', [
            $w['warning_issue']['title_en'] ?? '', $w['warning_issue']['title_bm'] ?? '',
            $w['heading_en'] ?? '', $w['heading_bm'] ?? '',
            $w['text_en'] ?? '', $w['text_bm'] ?? '',
        ])) === 1;
    }));
}

// ── Display ──────────────────────────────────────────────────────────────────

function e($text): string {
    return htmlspecialchars((string) $text, ENT_QUOTES);
}

function formatTime(int $time): string {
    return date('D, M j, Y g:i A', $time);
}

// Map forecast text to emoji
function weatherEmoji(string $text): string {
    $t = strtolower($text);
    if (strpos($t, 'tiada hujan') !== false) return '☀️';
    if (strpos($t, 'hujan lebat') !== false) return '⛈️';
    if (strpos($t, 'ribut petir') !== false) return '⛈️';
    if (strpos($t, 'hujan')       !== false) return '🌧️';
    if (strpos($t, 'berjerebu')   !== false) return '🌫️';
    if (strpos($t, 'berawan')     !== false) return '☁️';
    if (strpos($t, 'berpanas')    !== false) return '🌤️';
    return '';
}

function forecastCell(?string $text): string {
    $text = $text ?? 'T/A';
    return trim(weatherEmoji($text) . ' ' . e($text));
}

function windDirCompass($deg): string {
    if ($deg === null) return '';
    $dirs = ['N','NNE','NE','ENE','E','ESE','SE','SSE','S','SSW','SW','WSW','W','WNW','NW','NNW'];
    return $dirs[(int) round($deg / 22.5) % 16];
}

// Format a reading, or T/A when the source didn't provide it.
function reading($value, string $unit, ?int $decimals = null): string {
    if ($value === null) return 'T/A';
    return ($decimals === null ? $value : round($value, $decimals)) . $unit;
}

function wmoText($code): string {
    return [
        0=>'Langit Cerah', 1=>'Kebanyakan Cerah', 2=>'Sebahagian Berawan', 3=>'Mendung',
        45=>'Berkabus', 48=>'Kabus Beku',
        51=>'Hujan Renyai Ringan', 53=>'Hujan Renyai', 55=>'Hujan Renyai Lebat',
        61=>'Hujan Ringan', 63=>'Hujan', 65=>'Hujan Lebat',
        80=>'Hujan Lebat Seketika', 81=>'Hujan Lebat', 82=>'Hujan Lebat Sangat',
        95=>'Ribut Petir', 96=>'Ribut Petir dengan Hujan Batu', 99=>'Ribut Petir Kuat',
    ][$code] ?? 'Tidak Diketahui';
}

// Map WMO weather code to a local icon. Night versions are prefixed with "n".
function wmoToNwsIcon($code, bool $isDay): string {
    $icon = [
        0=>'skc', 1=>'few', 2=>'sct', 3=>'ovc', 45=>'fg', 48=>'fg',
        51=>'ra', 53=>'ra', 55=>'ra', 61=>'ra', 63=>'ra', 65=>'ra',
        80=>'shra', 81=>'shra', 82=>'shra', 95=>'tsra', 96=>'tsra', 99=>'tsra',
    ][$code] ?? 'sct';
    return 'img/wx/' . ($isDay ? '' : 'n') . $icon . '.jpg';
}
