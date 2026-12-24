<?php
// Renders the page from the cache only. All fetching happens in bin/refresh.php.
require __DIR__ . '/../src/lib.php';

$now = time();
[$towns, $placeNames] = loadKlangValley();

$forecast = readCache('forecast');
$warnings = readCache('warnings');
$current  = readCache('current');
$advisory = readCache('advisory');

// Group forecasts by town and date, from today onwards
$forecastsByTown = [];
foreach ($forecast['data'] ?? [] as $row) {
    $town = $towns[$row['location']['location_id'] ?? ''] ?? null;
    if ($town === null || $row['date'] < date('Y-m-d', $now)) continue;
    $forecastsByTown[$town][$row['date']] = $row;
}
foreach (array_keys($forecastsByTown) as $town) {
    ksort($forecastsByTown[$town]);
}

// Selected town from the URL. Anything unknown means all towns.
$townNames = array_values($towns);
sort($townNames);
$selected = $_GET['location'] ?? '';
if (!in_array($selected, $townNames, true)) $selected = '';

$shownForecasts = $selected === ''
    ? $forecastsByTown
    : array_intersect_key($forecastsByTown, [$selected => true]);

$activeWarnings = klangValleyWarnings($warnings['data'] ?? [], $placeNames, $now);

$currentTown = $selected ?: DEFAULT_TOWN;
$conditions  = $current['data'][$currentTown] ?? null;

// Old advisory text is not shown, only the link to the original image
$advisoryText = $advisory['status'] === 'ok' ? ($advisory['data']['text'] ?? '') : '';

function staleNotice(array $cache, string $what): void {
    if ($cache['status'] !== 'stale') return;
    echo '<div class="stale-notice">&#9888; DATA LAMA: ', e($what), ' kali terakhir dikemas kini pada ',
         e(formatTime($cache['updated'])), '. Maklumat ini mungkin sudah tidak tepat.</div>';
}

function statusLine(string $label, array $cache): void {
    [$class, $text] = [
        'ok'      => ['status-online',  '✓ Terkini'],
        'stale'   => ['status-stale',   '⚠ Data lama'],
        'missing' => ['status-offline', '✗ Tiada data'],
    ][$cache['status']];
    echo '<li>', e($label), ': <span class="', $class, '">', $text, '</span>';
    if ($cache['updated'] !== null) echo '<br><small>', e(formatTime($cache['updated'])), '</small>';
    echo '</li>';
}
?>
<!DOCTYPE html>
<html lang="ms">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cuaca Lembah Klang</title>
    <meta name="description" content="Ramalan 7 hari, amaran cuaca, keadaan semasa dan radar untuk Lembah Klang.">
    <link rel="icon" href="img/logo.svg" type="image/svg+xml">
    <link rel="stylesheet" href="style.css?v=<?= filemtime(__DIR__ . '/style.css') ?>">
</head>
<body>
    <div class="header">
        <div class="container">
            <a href="/" class="header-link">
                <img src="img/logo.svg" width="48" height="48" alt="">
                <div>
                    <div class="header-title">CUACA LEMBAH KLANG</div>
                    <div class="header-subtitle">Ramalan, amaran dan radar</div>
                </div>
            </a>
        </div>
    </div>

    <!-- NAV -->
    <div class="nav">
        <div class="container">
            <div class="nav-inner">
                <form method="get" action="/" class="nav-form">
                    <label for="loc-select" class="nav-label">BANDAR:</label>
                    <select id="loc-select" name="location" onchange="this.form.submit();" class="nav-select">
                        <option value="">— Semua Bandar —</option>
                        <?php foreach ($townNames as $name): ?>
                        <option value="<?= e($name) ?>"<?= $name === $selected ? ' selected' : '' ?>><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </form>
                <a href="#current-conditions">KEADAAN SEMASA</a>
                <a href="#warnings">AMARAN</a>
                <a href="#forecast">RAMALAN</a>
                <a href="https://www.met.gov.my/pencerapan/nowcasting/" target="_blank" rel="noopener">NOWCASTING</a>
                <div id="google_translate_element" class="nav-translate"></div>
            </div>
        </div>
    </div>

    <div class="container">
        <div class="content">
            <div class="layout">
                <div class="main-content">
                    <!-- RAMALAN CUACA SIGNIFIKAN -->
                    <div class="advisory-topbar">
                        <div class="advisory-topbar-icon">
                            <img src="img/important.jpg" alt="!">
                        </div>
                        <div class="advisory-topbar-content">
                            <div class="advisory-topbar-title">Ramalan Cuaca Signifikan</div>
                            <div class="advisory-topbar-body">
                                <?php if ($advisoryText !== ''): ?>
                                <?= e($advisoryText) ?>
                                <span class="advisory-topbar-issued"><?= e($advisory['data']['issued']) ?></span>
                                <?php else: ?>
                                Teks tidak dapat dipaparkan buat masa ini.
                                <?php endif; ?>
                                <a class="advisory-topbar-link" href="<?= e(ADVISORY_URL) ?>" target="_blank" rel="noopener">Lihat imej asal &rsaquo;</a>
                            </div>
                        </div>
                    </div>

                    <!-- KEADAAN SEMASA -->
                    <div id="current-conditions">
                    <?php staleNotice($current, 'Keadaan semasa'); ?>
                    <?php if ($conditions === null): ?>
                        <div class="error">RALAT: Tidak dapat memuatkan keadaan semasa</div>
                    <?php else: ?>
                        <?php $weather = wmoText($conditions['weathercode'] ?? null); ?>
                        <div class="current-conditions">
                            <!-- Kiri: ikon + bandar/suhu/keadaan -->
                            <div class="conditions-left">
                                <div class="conditions-label">Keadaan Semasa</div>
                                <div class="conditions-temp-row">
                                    <img src="<?= e(wmoToNwsIcon($conditions['weathercode'] ?? null, (bool) ($conditions['is_day'] ?? true))) ?>"
                                         alt="<?= e($weather) ?>" title="<?= e($weather) ?>" class="conditions-wx-icon">
                                    <div class="conditions-main-info">
                                        <div class="conditions-location"><?= e($currentTown) ?></div>
                                        <div class="conditions-temp"><?= e(reading($conditions['temperature_2m'] ?? null, '°C', 0)) ?></div>
                                        <div class="conditions-weather"><?= e($weather) ?></div>
                                    </div>
                                </div>
                            </div>

                            <!-- Kanan: jadual butiran -->
                            <div class="conditions-right">
                                <table class="conditions-table">
                                    <tr>
                                        <td class="lbl">Kelembapan</td>
                                        <td><?= e(reading($conditions['relative_humidity_2m'] ?? null, '%')) ?></td>
                                        <td class="lbl2">Titik Embun</td>
                                        <td><?= e(reading($conditions['dewpoint_2m'] ?? null, '°C', 0)) ?></td>
                                    </tr>
                                    <tr>
                                        <td class="lbl">Angin</td>
                                        <td><?= e(trim(reading($conditions['windspeed_10m'] ?? null, ' km/j') . ' ' . windDirCompass($conditions['winddirection_10m'] ?? null))) ?></td>
                                        <td class="lbl2">Rasa Seperti</td>
                                        <td><?= e(reading($conditions['apparent_temperature'] ?? null, '°C', 0)) ?></td>
                                    </tr>
                                    <tr>
                                        <td class="lbl">Tekanan</td>
                                        <td><?= e(reading($conditions['surface_pressure'] ?? null, ' hPa', 0)) ?></td>
                                        <td class="lbl2">Jarak Pandang</td>
                                        <td><?= e(isset($conditions['visibility']) ? reading($conditions['visibility'] / 1000, ' km', 1) : 'T/A') ?></td>
                                    </tr>
                                    <tr>
                                        <td class="lbl">Hujan</td>
                                        <td><?= e(reading($conditions['precipitation'] ?? null, ' mm')) ?></td>
                                        <td class="lbl2">Liputan Awan</td>
                                        <td><?= e(reading($conditions['cloudcover'] ?? null, '%')) ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                    </div>

                    <!-- RADAR -->
                    <div id="radar" class="section">
                        <div class="section-title">RADAR MALAYSIA</div>
                        <div class="radar-wrap">
                            <img src="<?= e(RADAR_URL) ?>?<?= intdiv($now, 600) ?>" alt="Radar Cuaca Malaysia" class="radar-img">
                            <div class="radar-caption">Komposit radar cuaca &bull; Dikemas kini setiap ~10 minit</div>
                        </div>
                    </div>

                    <!-- AMARAN -->
                    <div id="warnings" class="warning-section">
                        <div class="section-title">AMARAN, WASPADA &amp; NASIHAT &mdash; LEMBAH KLANG</div>
                        <?php staleNotice($warnings, 'Data amaran'); ?>
                        <?php if ($warnings['status'] === 'missing'): ?>
                            <div class="error">RALAT: Tidak dapat memuatkan data amaran</div>
                        <?php elseif (!$activeWarnings && $warnings['status'] === 'ok'): ?>
                            <div class="no-warnings">&#10003; TIADA AMARAN AKTIF UNTUK LEMBAH KLANG PADA MASA INI</div>
                        <?php endif; ?>
                        <?php foreach ($activeWarnings as $i => $warning): ?>
                            <?php $issue = $warning['warning_issue'] ?? []; ?>
                            <div class="warning-box">
                                <div class="warning-header" onclick="toggleWarning(<?= $i ?>)">
                                    <span><?= e(($issue['title_bm'] ?? '') ?: (($issue['title_en'] ?? '') ?: 'Amaran')) ?></span>
                                    <span class="warning-toggle" id="warning-icon-<?= $i ?>">▼</span>
                                </div>
                                <div class="warning-body" id="warning-body-<?= $i ?>">
                                    <div class="warning-meta">
                                        <strong>DIKELUARKAN:</strong> <?= empty($issue['issued']) ? 'T/A' : e(formatTime(strtotime($issue['issued']))) ?><br>
                                        <strong>SAH DARI:</strong> <?= e(formatTime(strtotime($warning['valid_from']))) ?><br>
                                        <strong>SAH SEHINGGA:</strong> <?= e(formatTime(strtotime($warning['valid_to']))) ?>
                                    </div>
                                    <?php if (!empty($warning['heading_bm'])): ?>
                                    <div class="warning-heading"><?= e($warning['heading_bm']) ?></div>
                                    <?php endif; ?>
                                    <div class="warning-text"><?= nl2br(e(($warning['text_bm'] ?? '') ?: (($warning['text_en'] ?? '') ?: 'T/A'))) ?></div>
                                    <?php $instruction = ($warning['instruction_bm'] ?? '') ?: ($warning['instruction_en'] ?? ''); ?>
                                    <?php if ($instruction): ?>
                                    <div class="warning-text"><strong>ARAHAN:</strong><br><?= nl2br(e($instruction)) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- RAMALAN -->
                    <div id="forecast" class="section">
                        <div class="section-title">RAMALAN 7 HARI<?= $selected !== '' ? ' &mdash; ' . e(strtoupper($selected)) : '' ?></div>
                        <?php staleNotice($forecast, 'Data ramalan'); ?>
                        <?php if (!$shownForecasts): ?>
                            <div class="error">RALAT: Tiada data ramalan buat masa ini</div>
                        <?php endif; ?>
                        <?php foreach ($shownForecasts as $town => $days): ?>
                            <div class="location-header"><?= e($town) ?></div>
                            <div class="table-scroll">
                                <table>
                                    <thead>
                                        <tr>
                                            <th>TARIKH</th>
                                            <th>PAGI</th>
                                            <th>PETANG</th>
                                            <th>MALAM</th>
                                            <th>RINGKASAN</th>
                                            <th>SUHU (°C)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($days as $date => $day): ?>
                                        <tr>
                                            <td><strong><?= date('D, M j', strtotime($date)) ?></strong></td>
                                            <td><?= forecastCell($day['morning_forecast'] ?? null) ?></td>
                                            <td><?= forecastCell($day['afternoon_forecast'] ?? null) ?></td>
                                            <td><?= forecastCell($day['night_forecast'] ?? null) ?></td>
                                            <td>
                                                <strong><?= forecastCell($day['summary_forecast'] ?? null) ?></strong><br>
                                                <small>(<?= e($day['summary_when'] ?? 'T/A') ?>)</small>
                                            </td>
                                            <td class="temp-data">
                                                Maks: <span class="temp-high"><?= e($day['max_temp'] ?? 'T/A') ?>°</span> /
                                                Min: <span class="temp-low"><?= e($day['min_temp'] ?? 'T/A') ?>°</span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="sidebar">
                    <div class="sidebar-box">
                        <div class="sidebar-box-title">STATUS DATA</div>
                        <ul class="sidebar-list">
                            <?php
                            statusLine('Ramalan', $forecast);
                            statusLine('Amaran', $warnings);
                            statusLine('Keadaan semasa', $current);
                            ?>
                        </ul>
                    </div>

                    <div class="sidebar-box">
                        <div class="sidebar-box-title">PETA AMARAN</div>
                        <ul class="sidebar-list">
                            <li><a href="https://www.met.gov.my/data/AmaranHujanLebat.jpg" target="_blank" rel="noopener">Hujan Lebat &rsaquo;</a></li>
                            <li><a href="https://www.met.gov.my/data/AmaranRibutPetir.jpg" target="_blank" rel="noopener">Ribut Petir &rsaquo;</a></li>
                            <li><a href="https://www.met.gov.my/data/AmaranAnginKencangLaut.jpg" target="_blank" rel="noopener">Angin Kencang Laut &rsaquo;</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="footer-wrap">
            <div>
                <strong>Pautan Pantas</strong><br>
                <a href="https://www.met.gov.my/pencerapan/nowcasting/" target="_blank" rel="noopener">Nowcasting</a><br>
                <a href="https://www.met.gov.my/iklim/status-cuaca-panas/" target="_blank" rel="noopener">Status Cuaca Panas</a><br>
                <a href="https://www.met.gov.my/data/pocgn/ramalancuacakhas_bm.pdf" target="_blank" rel="noopener">Ramalan Cuaca Khas</a>
            </div>
            <div>
                <strong>Tentang Laman Ini</strong><br>
                Bukan laman rasmi kerajaan. Sahkan amaran di <a href="https://www.met.gov.my" target="_blank" rel="noopener">met.gov.my</a>.<br>
                Sumber data:
                <a href="https://data.gov.my" target="_blank" rel="noopener">data.gov.my</a>,
                <a href="https://www.met.gov.my" target="_blank" rel="noopener">MetMalaysia</a>,
                <a href="https://open-meteo.com" target="_blank" rel="noopener">Open-Meteo</a><br>
                <span class="footer-time"><?= e(formatTime($now)) ?></span>
            </div>
        </div>
    </footer>

    <script>
        function googleTranslateElementInit() {
            new google.translate.TranslateElement({
                pageLanguage: 'ms',
                layout: google.translate.TranslateElement.InlineLayout.SIMPLE,
                autoDisplay: false
            }, 'google_translate_element');
        }

        function toggleWarning(i) {
            document.getElementById('warning-body-' + i).classList.toggle('open');
            document.getElementById('warning-icon-' + i).classList.toggle('open');
        }
    </script>
    <script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit"></script>
</body>
</html>
