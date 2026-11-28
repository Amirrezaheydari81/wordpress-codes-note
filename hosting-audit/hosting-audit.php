<?php

/**
 * Hosting Audit Dashboard
 * Read-only hosting scanner
 */
// https://siteexample.com/hosting-audit.php?key=amirrezaheydari81
// ========== CONFIG ==========
$TOKEN = 'amirrezaheydari81';
$ROOT = getenv('HOME') ?: dirname(__DIR__);

$MAX_FILES = 500000;
$OLD_DAYS = 365;

// Security
if (!isset($_GET['key']) || !hash_equals($TOKEN, $_GET['key'])) {
    http_response_code(403);
    exit('Access denied');
}

set_time_limit(0);
ini_set('memory_limit', '512M');

if (!is_dir($ROOT) || !is_readable($ROOT)) {
    exit('Cannot access hosting root');
}

$started = microtime(true);

$totalBytes = 0;
$totalFiles = 0;
$oldFiles = 0;
$extensions = [];
$directories = [];
$largest = [];
$errors = 0;

$now = time();
$cutoff = $now - ($OLD_DAYS * 86400);

try {
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(
            $ROOT,
            FilesystemIterator::SKIP_DOTS
        ),
        RecursiveIteratorIterator::LEAVES_ONLY
    );

    foreach ($iterator as $file) {

        if ($totalFiles >= $MAX_FILES) {
            break;
        }

        try {
            if ($file->isLink() || !$file->isFile()) {
                continue;
            }

            $path = $file->getPathname();
            $size = $file->getSize();

            $totalBytes += $size;
            $totalFiles++;

            // Extension statistics
            $ext = strtolower($file->getExtension());
            $ext = $ext ?: '[بدون پسوند]';

            $extensions[$ext] = ($extensions[$ext] ?? 0) + $size;

            // Top-level directory statistics
            $relative = ltrim(substr($path, strlen($ROOT)), DIRECTORY_SEPARATOR);
            $parts = explode(DIRECTORY_SEPARATOR, $relative);
            $folder = $parts[0] ?: '[Root]';

            $directories[$folder] =
                ($directories[$folder] ?? 0) + $size;

            // Old files
            if ($file->getMTime() < $cutoff) {
                $oldFiles++;
            }

            // Largest files
            $largest[] = [
                'name' => $relative,
                'size' => $size,
                'date' => date('Y-m-d', $file->getMTime())
            ];

            if (count($largest) > 30) {
                usort($largest, fn($a, $b) => $b['size'] <=> $a['size']);
                array_pop($largest);
            }
        } catch (Throwable $e) {
            $errors++;
        }
    }
} catch (Throwable $e) {
    exit('Scan error: ' . htmlspecialchars($e->getMessage()));
}

arsort($directories);
arsort($extensions);

usort($largest, fn($a, $b) => $b['size'] <=> $a['size']);

$gb = $totalBytes / 1073741824;

// Estimation assumptions
$hoursPerGB = 0.20; // 5 GB per hour
$hoursPer10000Files = 1;
$workHoursPerDay = 4;

$estimatedHours = max(
    $gb * $hoursPerGB,
    ($totalFiles / 10000) * $hoursPer10000Files
);

$estimatedDays = ceil($estimatedHours / $workHoursPerDay);

$format = fn($bytes) => round($bytes / 1073741824, 2) . ' GB';

$data = [
    'directories' => $directories,
    'extensions' => $extensions,
    'largest' => $largest,
    'totalFiles' => $totalFiles,
    'oldFiles' => $oldFiles,
    'errors' => $errors,
    'totalBytes' => $totalBytes,
    'gb' => round($gb, 2),
    'hours' => round($estimatedHours, 1),
    'days' => $estimatedDays,
    'scanSeconds' => round(microtime(true) - $started, 2)
];

?>
<!DOCTYPE html>
<html lang="fa" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hosting Audit Dashboard</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * {
            box-sizing: border-box
        }

        body {
            margin: 0;
            background: #101522;
            color: #e8edf7;
            font-family: Tahoma, Arial, sans-serif;
            padding: 25px
        }

        .container {
            max-width: 1200px;
            margin: auto
        }

        h1 {
            font-size: 25px
        }

        .muted {
            color: #94a3b8;
            font-size: 13px
        }

        .cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 15px;
            margin: 25px 0
        }

        .card,
        .panel {
            background: #1b2435;
            border: 1px solid #2c3850;
            padding: 20px;
            border-radius: 14px
        }

        .card strong {
            display: block;
            font-size: 26px;
            margin-top: 12px
        }

        .panel {
            margin-bottom: 20px
        }

        .grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px
        }

        canvas {
            max-height: 320px
        }

        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px
        }

        td,
        th {
            text-align: right;
            padding: 12px;
            border-bottom: 1px solid #303b50
        }

        th {
            color: #94a3b8
        }

        input {
            background: #101522;
            border: 1px solid #45536c;
            color: white;
            padding: 12px;
            border-radius: 8px;
            width: 100%;
            margin-top: 10px
        }

        button {
            background: #4f8cff;
            border: 0;
            color: white;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer
        }

        .bar {
            background: #303b50;
            border-radius: 8px;
            height: 9px;
            overflow: hidden
        }

        .bar span {
            display: block;
            background: #4f8cff;
            height: 100%
        }

        @media(max-width:750px) {
            .grid {
                grid-template-columns: 1fr
            }

            body {
                padding: 12px
            }
        }
    </style>
</head>

<body>
    <div class="container">

        <h1>Hosting Audit Dashboard</h1>
        <p class="muted">
            گزارش فضای هاست | زمان اسکن: <?= $data['scanSeconds'] ?> ثانیه
        </p>

        <div class="cards">
            <div class="card">حجم کل فایل‌ها
                <strong><?= $format($totalBytes) ?></strong>
            </div>
            <div class="card">تعداد فایل‌ها
                <strong><?= number_format($totalFiles) ?></strong>
            </div>
            <div class="card">فایل‌های قدیمی
                <strong><?= number_format($oldFiles) ?></strong>
                <small class="muted">قدیمی‌تر از <?= $OLD_DAYS ?> روز</small>
            </div>
            <div class="card">زمان تخمینی پاک‌سازی
                <strong><?= $estimatedDays ?> روز</strong>
                <small class="muted"><?= $estimatedHours ?> ساعت کاری</small>
            </div>
        </div>

        <div class="grid">
            <div class="panel">
                <h3>حجم پوشه‌ها</h3>
                <canvas id="foldersChart"></canvas>
            </div>
            <div class="panel">
                <h3>حجم بر اساس پسوند</h3>
                <canvas id="extensionsChart"></canvas>
            </div>
        </div>

        <div class="panel">
            <h3>برآورد هزینه پاک‌سازی</h3>
            <p class="muted">
                هزینه بر اساس ساعت کاری و دستمزد شما محاسبه می‌شود.
            </p>
            <label>دستمزد هر ساعت (تومان)</label>
            <input id="rate" type="number" value="300000">
            <div class="cards">
                <div class="card">زمان موردنیاز
                    <strong><?= $estimatedHours ?> ساعت</strong>
                </div>
                <div class="card">روز کاری
                    <strong><?= $estimatedDays ?> روز</strong>
                </div>
                <div class="card">هزینه تخمینی
                    <strong id="cost">-</strong>
                </div>
            </div>
        </div>

        <div class="panel">
            <h3>حجم پوشه‌های اصلی</h3>
            <table>
                <tr>
                    <th>پوشه</th>
                    <th>حجم</th>
                    <th>سهم از کل</th>
                </tr>
                <?php foreach ($directories as $name => $size): ?>
                    <tr>
                        <td><?= htmlspecialchars($name) ?></td>
                        <td><?= $format($size) ?></td>
                        <td>
                            <?= round($totalBytes ? $size / $totalBytes * 100 : 0, 1) ?>%
                            <div class="bar">
                                <span style="width:<?= $totalBytes ? min(100, $size / $totalBytes * 100) : 0 ?>%"></span>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="panel">
            <h3>۳۰ فایل حجیم هاست</h3>
            <table>
                <tr>
                    <th>مسیر فایل</th>
                    <th>حجم (MB)</th>
                    <th>آخرین تغییر</th>
                </tr>
                <?php foreach ($largest as $file): ?>
                    <tr>
                        <td><?= htmlspecialchars($file['name']) ?></td>
                        <td><?= round($file['size'] / 1048576, 2) ?></td>
                        <td><?= $file['date'] ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <p class="muted">
            خطاهای دسترسی: <?= $errors ?> |
            حداکثر فایل قابل بررسی: <?= number_format($MAX_FILES) ?>
            <br>
            این گزارش صرفاً فایل‌های قابل دسترسی را بررسی می‌کند.
        </p>

    </div>

    <script>
        const dirs = <?= json_encode(array_map(
                            fn($v) => round($v / 1073741824, 2),
                            array_slice($directories, 0, 12, true)
                        ), JSON_UNESCAPED_UNICODE) ?>;

        const exts = <?= json_encode(array_map(
                            fn($v) => round($v / 1073741824, 2),
                            array_slice($extensions, 0, 12, true)
                        ), JSON_UNESCAPED_UNICODE) ?>;

        const options = {
            responsive: true,
            plugins: {
                legend: {
                    labels: {
                        color: '#e8edf7'
                    }
                }
            }
        };

        new Chart(document.getElementById('foldersChart'), {
            type: 'doughnut',
            data: {
                labels: Object.keys(dirs),
                datasets: [{
                    data: Object.values(dirs)
                }]
            },
            options
        });

        new Chart(document.getElementById('extensionsChart'), {
            type: 'bar',
            data: {
                labels: Object.keys(exts),
                datasets: [{
                    label: 'حجم GB',
                    data: Object.values(exts)
                }]
            },
            options
        });

        const hours = <?= json_encode($estimatedHours) ?>;

        function calculate() {
            const rate = Math.max(0, Number(document.getElementById('rate').value) || 0);
            document.getElementById('cost').textContent =
                (hours * rate).toLocaleString('fa-IR') + ' تومان';
        }
        document.getElementById('rate').addEventListener('input', calculate);
        calculate();
    </script>
</body>

</html>