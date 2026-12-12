<?php
function createTempCookiesFile($originalCookiesFile, $tempDir, $uniqId) {
    $cookiesFile = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '_cookies.txt';
    if (!@copy($originalCookiesFile, $cookiesFile)) {
        return null;
    }

    // Extend cookie expiration by 10 years
    $cookieLines = file($cookiesFile);
    foreach ($cookieLines as &$line) {
        if (strpos($line, '#') === 0 || trim($line) === '') {
            continue;
        }
        $parts = explode("\t", trim($line));
        if (isset($parts[4]) && is_numeric($parts[4]) && $parts[4] > 0) {
            $parts[4] += 315360000; // Add 10 years (in seconds)
        }
        $line = implode("\t", $parts) . "\n";
    }
    file_put_contents($cookiesFile, $cookieLines);

    return $cookiesFile;
}

function runYtDlpCommand($command, $tempDir, $uniqId) {
    $logFile = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '.log';
    $pidFile = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '.pid';

    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $logFile, 'w'],
        2 => ['file', $logFile, 'w']
    ];

    $process = proc_open($command, $descriptors, $pipes);
    $returnVar = 1;
    $output = ["Failed to start process"];

    if (is_resource($process)) {
        $status = proc_get_status($process);
        file_put_contents($pidFile, $status['pid']);
        $cancelled = false;

        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }

            if (!file_exists($pidFile)) {
                // PID file removed by stop action
                proc_terminate($process);
                $cancelled = true;
                break;
            }
            usleep(200000);
        }

        if (file_exists($pidFile)) {
            @unlink($pidFile);
        }
        $returnVar = $cancelled ? -1 : $status['exitcode'];

        proc_close($process);
        $output = file_exists($logFile) ? file($logFile, FILE_IGNORE_NEW_LINES) : [];
        @unlink($logFile);
    }

    return [$returnVar, $output];
}

function buildYtDlpBaseArgs($videoUrl, $downloadType, $outputTemplate) {
    $ytBin = 'yt-dlp';
    $ffmpegDir = is_executable('/usr/local/bin/ffmpeg') ? '/usr/local/bin' : '/bin';

    $baseArgs = [];
    $baseArgs[] = escapeshellcmd($ytBin);
    // Explicitly use nodejs if available to avoid "No supported JavaScript runtime" warning/error
    $baseArgs[] = '--js-runtimes node';
    $baseArgs[] = '--newline';
    $baseArgs[] = '--output ' . escapeshellarg($outputTemplate);
    $baseArgs[] = '--no-playlist';
    $baseArgs[] = '--ffmpeg-location ' . escapeshellarg($ffmpegDir);

    if ($downloadType === 'audio') {
        // Convert to MP3 (requires ffmpeg)
        $baseArgs[] = '-f ' . escapeshellarg('bestaudio/best');
        $baseArgs[] = '-x';
        $baseArgs[] = '--audio-format mp3';
        $baseArgs[] = '--audio-quality 0';
    } else {
        // Video - ensure MP4
        $format = "bestvideo[ext=mp4]+bestaudio[ext=m4a]/best[ext=mp4]/best";
        $baseArgs[] = '-f ' . escapeshellarg($format);
        $baseArgs[] = '--merge-output-format mp4';
    }

    $baseArgs[] = escapeshellarg($videoUrl);
    return $baseArgs;
}

function executeDownloadJob($uniqId, $downloadType, $videoUrl) {
    $tempDir = sys_get_temp_dir();
    $statusFile = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '.status.json';
    $originalCookiesFile = __DIR__ . '/youtube.cookies';
    $outputTemplate = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '_%(title)s.%(ext)s';

    $baseArgs = buildYtDlpBaseArgs($videoUrl, $downloadType, $outputTemplate);

    // Try without cookies first so stale/rotated cookies do not break normal downloads
    list($returnVar, $output) = runYtDlpCommand(implode(' ', $baseArgs), $tempDir, $uniqId);

    // Fall back to cookies only if the initial attempt failed (and was not cancelled)
    if ($returnVar !== 0 && $returnVar !== -1 && file_exists($originalCookiesFile)) {
        $cookiesFile = createTempCookiesFile($originalCookiesFile, $tempDir, $uniqId);
        if ($cookiesFile !== null) {
            $cookieArgs = $baseArgs;
            array_splice($cookieArgs, 1, 0, ['--cookies ' . escapeshellarg($cookiesFile)]);
            list($cookieReturnVar, $cookieOutput) = runYtDlpCommand(implode(' ', $cookieArgs), $tempDir, $uniqId);
            @unlink($cookiesFile);

            if ($cookieReturnVar === 0) {
                $returnVar = 0;
                $output = $cookieOutput;
            } elseif (strpos(implode("\n", $cookieOutput), 'cookies are no longer valid') === false) {
                $returnVar = $cookieReturnVar;
                $output = $cookieOutput;
            }
        }
    }

    if ($returnVar === -1) {
        file_put_contents($statusFile, json_encode(['status' => 'cancelled']));
        return;
    }

    if ($returnVar === 0) {
        $files = glob($tempDir . DIRECTORY_SEPARATOR . $uniqId . '_*');
        $files = array_values(array_filter($files ?: [], function ($f) {
            return substr($f, -12) !== '_cookies.txt' && is_file($f);
        }));

        if (!empty($files)) {
            $filePath = $files[0];
            $userFileName = substr(basename($filePath), strlen($uniqId) + 1);
            file_put_contents($statusFile, json_encode([
                'status' => 'done',
                'file' => $filePath,
                'filename' => $userFileName,
            ]));
            return;
        }

        file_put_contents($statusFile, json_encode([
            'status' => 'error',
            'error' => 'Error: Downloaded file could not be located.',
        ]));
        return;
    }

    file_put_contents($statusFile, json_encode([
        'status' => 'error',
        'error' => 'Error executing yt-dlp: ' . implode("\n", $output),
    ]));
}

// Background CLI worker entrypoint
if (PHP_SAPI === 'cli' && isset($argv[1]) && $argv[1] === '--worker') {
    set_time_limit(0);
    $uniqId = preg_replace('/[^a-zA-Z0-9_-]/', '', $argv[2] ?? '');
    $downloadType = ($argv[3] ?? 'video') === 'audio' ? 'audio' : 'video';
    $videoUrl = trim($argv[4] ?? '');

    if ($uniqId !== '' && filter_var($videoUrl, FILTER_VALIDATE_URL)) {
        $tempDir = sys_get_temp_dir();
        $workerPidFile = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '.worker.pid';
        file_put_contents($workerPidFile, getmypid());
        executeDownloadJob($uniqId, $downloadType, $videoUrl);
        @unlink($workerPidFile);
    }
    exit(0);
}

// Handle Stop request
if (isset($_POST['action']) && $_POST['action'] === 'cancel' && isset($_POST['download_id'])) {
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['download_id']);
    $tempDir = sys_get_temp_dir();
    $pidFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.pid';
    $workerPidFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.worker.pid';
    $statusFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.status.json';
    $logFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.log';

    foreach ([$pidFile, $workerPidFile] as $pf) {
        if (file_exists($pf)) {
            $pid = trim(file_get_contents($pf));
            if (is_numeric($pid)) {
                exec("pkill -9 -P " . intval($pid) . " 2>/dev/null; kill -9 " . intval($pid) . " 2>/dev/null");
            }
            @unlink($pf);
        }
    }

    @unlink($statusFile);
    @unlink($logFile);

    $files = glob($tempDir . DIRECTORY_SEPARATOR . $id . '_*');
    foreach ($files as $file) {
        @unlink($file);
    }

    exit('Stopped');
}

// Handle async download start
if (isset($_POST['action']) && $_POST['action'] === 'start' && isset($_POST['video_url'])) {
    header('Content-Type: application/json');
    $videoUrl = trim($_POST['video_url']);
    if (!filter_var($videoUrl, FILTER_VALIDATE_URL)) {
        echo json_encode(['status' => 'error', 'error' => 'Invalid video URL.']);
        exit;
    }

    $downloadType = (isset($_POST['download_type']) && $_POST['download_type'] === 'audio') ? 'audio' : 'video';
    $tempDir = sys_get_temp_dir();
    $uniqId = isset($_POST['download_id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['download_id']) : '';
    if ($uniqId === '') {
        $uniqId = uniqid('dl_', true);
    }

    $statusFile = $tempDir . DIRECTORY_SEPARATOR . $uniqId . '.status.json';
    file_put_contents($statusFile, json_encode(['status' => 'running']));

    $phpBin = is_executable('/bin/php') ? '/bin/php' : PHP_BINARY;
    $cmd = sprintf(
        'nohup %s -f %s -- --worker %s %s %s >/dev/null 2>&1 &',
        escapeshellcmd($phpBin),
        escapeshellarg(__FILE__),
        escapeshellarg($uniqId),
        escapeshellarg($downloadType),
        escapeshellarg($videoUrl)
    );
    exec($cmd);

    echo json_encode(['status' => 'started', 'download_id' => $uniqId]);
    exit;
}

// Handle async status poll
if (isset($_GET['action']) && $_GET['action'] === 'status' && isset($_GET['download_id'])) {
    header('Content-Type: application/json');
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['download_id']);
    $tempDir = sys_get_temp_dir();
    $statusFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.status.json';
    $logFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.log';

    if (!file_exists($statusFile)) {
        echo json_encode(['status' => 'error', 'error' => 'Download job not found.']);
        exit;
    }

    $data = json_decode(file_get_contents($statusFile), true) ?: ['status' => 'running'];
    if ($data['status'] === 'running' && file_exists($logFile)) {
        $lines = @file($logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (!empty($lines)) {
            $lastLine = trim(end($lines));
            if ($lastLine !== '') {
                $data['progress'] = $lastLine;
            }
        }
    }

    echo json_encode($data);
    exit;
}

// Handle completed file download
if (isset($_GET['action']) && $_GET['action'] === 'download' && isset($_GET['download_id'])) {
    set_time_limit(0);
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['download_id']);
    $tempDir = sys_get_temp_dir();
    $statusFile = $tempDir . DIRECTORY_SEPARATOR . $id . '.status.json';

    if (!file_exists($statusFile)) {
        http_response_code(404);
        exit('Download not found.');
    }

    $data = json_decode(file_get_contents($statusFile), true);
    $filePath = $data['file'] ?? '';
    $userFileName = $data['filename'] ?? basename($filePath);

    if (empty($data) || ($data['status'] ?? '') !== 'done' || !file_exists($filePath) || strpos(basename($filePath), $id . '_') !== 0) {
        http_response_code(404);
        exit('Downloaded file could not be located.');
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $userFileName . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($filePath));

    if (ob_get_level()) {
        ob_end_clean();
    }
    readfile($filePath);

    @unlink($filePath);
    @unlink($statusFile);
    exit;
}

include __DIR__ . "/../php/site-functions.php";

// Handle POST request for search (non-URL queries)
$error = null;
$generatedCommand = null;
$searchResults = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['video_url'])) {
    set_time_limit(0);
    $videoUrl = trim($_POST['video_url']);

    if (!filter_var($videoUrl, FILTER_VALIDATE_URL)) {
        // Search Logic
        $ytBin = 'yt-dlp';
        $cmd = $ytBin . ' --js-runtimes node --flat-playlist --dump-single-json --no-warnings ' . escapeshellarg('ytsearch10:' . $videoUrl);
        exec($cmd, $output, $ret);
        if ($ret === 0 && !empty($output)) {
            $data = json_decode(implode("\n", $output), true);
            if (isset($data['entries'])) {
                $searchResults = $data['entries'];
            }
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>YouTube Downloader</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&family=Outfit:wght@500;700&family=Dancing+Script:wght@700&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="/css/style.css?v=2">
    <style>
        /* Specific Styles for YT Downloader */
        .yt-container {
            max-width: 800px;
            margin: 0 auto;
            background: var(--surface-color);
            padding: 2rem;
            border-radius: 16px;
            border: 1px solid var(--muted-color);
        }

        h1 {
            text-align: center;
            color: var(--google-red);
            font-family: 'Outfit', sans-serif;
            margin-bottom: 0.5rem;
        }

        div.subtitle {
            text-align: center;
            color: #aaa;
            margin-bottom: 2rem;
        }

        .input-wrapper {
            position: relative;
            margin-bottom: 1rem;
        }

        input[type="text"] {
            width: 100%;
            padding: 12px 38px 12px 12px;
            margin-bottom: 0;
            box-sizing: border-box;
            border-radius: 8px;
            border: 1px solid var(--muted-color);
            background: var(--input-bg);
            color: var(--text-color);
            font-size: 1rem;
        }

        input[type="text"]:focus {
            outline: none;
            border-color: var(--google-blue);
        }

        .clear-btn {
            display: none;
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            background: transparent;
            color: var(--muted-color);
            border: none;
            padding: 4px 8px;
            font-size: 1.25rem;
            line-height: 1;
            cursor: pointer;
            border-radius: 4px;
        }

        .clear-btn:hover {
            color: var(--text-color);
            opacity: 1;
        }

        .clear-btn.visible {
            display: block;
        }

        .buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
        }

        button {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.2s;
        }

        button:hover {
            opacity: 0.9;
        }

        button#download-video {
            background-color: var(--google-blue);
            color: white;
        }

        button#download-audio {
            background-color: var(--google-green);
            color: white;
        }

        .error {
            background-color: rgba(234, 67, 53, 0.2);
            border: 1px solid var(--google-red);
            color: #d93025;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1rem;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .search-results ul {
            list-style: none;
            padding: 0;
        }

        .search-item {
            background: var(--bg-color);
            margin: 10px 0;
            padding: 15px;
            border-radius: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid var(--muted-color);
        }

        .search-title {
            font-weight: 500;
            margin-right: 15px;
            color: var(--text-color);
        }

        .search-title a {
            color: var(--text-color);
            text-decoration: none;
        }

        .search-title a:hover {
            color: var(--google-blue);
            text-decoration: underline;
        }

        #processing {
            display: none;
            text-align: center;
            margin-top: 2rem;
        }

        .spinner {
            border: 4px solid rgba(255, 255, 255, 0.1);
            border-left-color: var(--google-blue);
            border-radius: 50%;
            width: 30px;
            height: 30px;
            animation: spin 1s linear infinite;
            display: inline-block;
            vertical-align: middle;
            margin-right: 10px;
        }

        @keyframes spin {
            0% {
                transform: rotate(0deg);
            }

            100% {
                transform: rotate(360deg);
            }
        }
    </style>
    <meta name="last-modified" content="<?php echo date("F d Y @ g:i a", filemtime($_SERVER['SCRIPT_FILENAME'])); ?>">
</head>

<body class="iframe-body">

    <div class="content-container">
        <div class="yt-container">
            <h1>YouTube Downloader</h1>
            <div class="subtitle">Powered by PHP & yt-dlp</div>

            <div class="error" id="error-box" style="<?= empty($error) ? 'display:none;' : '' ?>"><?= htmlspecialchars($error ?? '') ?></div>

            <form action="index.php" method="post" id="download-form">
                <div class="input-wrapper">
                    <input type="text" name="video_url" id="video-url" placeholder="Enter search string or YouTube Video Link" required>
                    <button type="button" id="clear-input" class="clear-btn" aria-label="Clear search input" title="Clear">&times;</button>
                </div>
                <div class="buttons">
                    <button type="submit" name="download_type" value="video" id="download-video">Video</button>
                    <button type="submit" name="download_type" value="audio" id="download-audio">Audio</button>
                </div>
            </form>

            <div id="processing">
                <div class="spinner"></div> <span id="processing-text">Processing... Please wait.</span><br><br>
                <button type="button" id="stop-button"
                    style="background-color: var(--google-red); color: white; border: none; padding: 10px 20px; cursor: pointer; border-radius: 4px;">Stop
                    Download</button>
            </div>

            <?php if (!empty($generatedCommand)): ?>
                <div class="success">
                    <p><strong>Command Generated:</strong></p>
                    <textarea readonly class="command-output"
                        style="width: 100%; background: #222; color: #0f0; border: 1px solid #444; padding: 10px;"><?= htmlspecialchars($generatedCommand) ?></textarea>
                </div>
            <?php endif; ?>

            <?php if (!empty($searchResults)): ?>
                <div class="search-results">
                    <h3>Search Results</h3>
                    <ul>
                        <?php foreach ($searchResults as $result): ?>
                            <?php $videoHref = 'https://www.youtube.com/watch?v=' . urlencode($result['id']); ?>
                            <li class="search-item">
                                <span class="search-title">
                                    <a href="<?= htmlspecialchars($videoHref) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars($result['title']) ?></a>
                                </span>
                                <div class="buttons" style="flex-shrink: 0; margin: 0;">
                                    <button type="button" id="download-video"
                                        onclick="downloadFromSearch('<?= htmlspecialchars($videoHref) ?>', 'video')">Video</button>
                                    <button type="button" id="download-audio"
                                        onclick="downloadFromSearch('<?= htmlspecialchars($videoHref) ?>', 'audio')">Audio</button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <script>
        var activePollTimer = null;
        var pendingDownloadType = 'video';

        document.getElementById('download-video').addEventListener('click', function () {
            pendingDownloadType = 'video';
        });
        document.getElementById('download-audio').addEventListener('click', function () {
            pendingDownloadType = 'audio';
        });

        function showError(msg) {
            var errorBox = document.getElementById('error-box');
            errorBox.textContent = msg;
            errorBox.style.display = 'block';
        }

        function hideError() {
            var errorBox = document.getElementById('error-box');
            errorBox.textContent = '';
            errorBox.style.display = 'none';
        }

        document.getElementById('download-form').addEventListener('submit', function (e) {
            var videoUrl = this.querySelector('input[name="video_url"]').value.trim();
            var processingText = document.getElementById('processing-text');

            if (!/^(http|https):\/\//i.test(videoUrl)) {
                processingText.innerText = 'Searching... Please wait.';
                document.getElementById('processing').style.display = 'block';
                return;
            }

            e.preventDefault();
            hideError();

            if (activePollTimer) {
                window.clearInterval(activePollTimer);
                activePollTimer = null;
            }

            var downloadId = 'dl_' + new Date().getTime() + '_' + Math.floor(Math.random() * 10000);
            var downloadType = (e.submitter && e.submitter.value) ? e.submitter.value : pendingDownloadType;

            document.getElementById('stop-button').setAttribute('data-id', downloadId);
            processingText.innerText = 'Processing... Please wait.';
            document.getElementById('processing').style.display = 'block';

            var formData = new FormData();
            formData.append('action', 'start');
            formData.append('video_url', videoUrl);
            formData.append('download_type', downloadType);
            formData.append('download_id', downloadId);

            fetch('index.php', {
                method: 'POST',
                body: formData
            })
            .then(function (resp) { return resp.json(); })
            .then(function (data) {
                if (data.status !== 'started') {
                    document.getElementById('processing').style.display = 'none';
                    showError(data.error || 'Failed to start download.');
                    return;
                }

                activePollTimer = window.setInterval(function () {
                    fetch('index.php?action=status&download_id=' + encodeURIComponent(downloadId))
                        .then(function (r) { return r.json(); })
                        .then(function (statusData) {
                            if (statusData.status === 'running') {
                                if (statusData.progress) {
                                    processingText.innerText = statusData.progress;
                                }
                            } else if (statusData.status === 'done') {
                                window.clearInterval(activePollTimer);
                                activePollTimer = null;
                                document.getElementById('processing').style.display = 'none';
                                var searchResults = document.querySelector('.search-results');
                                if (searchResults) {
                                    searchResults.style.display = 'none';
                                }
                                window.location.href = 'index.php?action=download&download_id=' + encodeURIComponent(downloadId);
                            } else if (statusData.status === 'error') {
                                window.clearInterval(activePollTimer);
                                activePollTimer = null;
                                document.getElementById('processing').style.display = 'none';
                                showError(statusData.error || 'Download failed.');
                            } else if (statusData.status === 'cancelled') {
                                window.clearInterval(activePollTimer);
                                activePollTimer = null;
                                document.getElementById('processing').style.display = 'none';
                            }
                        })
                        .catch(function () {
                            // Ignore transient poll errors and retry on next tick
                        });
                }, 1500);
            })
            .catch(function (err) {
                document.getElementById('processing').style.display = 'none';
                showError('Request failed: ' + err.message);
            });
        });

        document.getElementById('stop-button').addEventListener('click', function () {
            var id = this.getAttribute('data-id');
            if (id && confirm('Stop the download?')) {
                if (activePollTimer) {
                    window.clearInterval(activePollTimer);
                    activePollTimer = null;
                }
                var xhr = new XMLHttpRequest();
                xhr.open('POST', 'index.php', true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.send('action=cancel&download_id=' + encodeURIComponent(id));
                document.getElementById('processing').style.display = 'none';
            }
        });

        var videoUrlInput = document.getElementById('video-url');
        var clearInputBtn = document.getElementById('clear-input');

        function updateClearButton() {
            if (videoUrlInput.value.length > 0) {
                clearInputBtn.classList.add('visible');
            } else {
                clearInputBtn.classList.remove('visible');
            }
        }

        videoUrlInput.addEventListener('input', updateClearButton);
        updateClearButton();

        clearInputBtn.addEventListener('click', function () {
            videoUrlInput.value = '';
            updateClearButton();
            videoUrlInput.focus();
        });

        function downloadFromSearch(url, type) {
            videoUrlInput.value = url;
            updateClearButton();
            pendingDownloadType = type;
            if (type === 'video') {
                document.getElementById('download-video').click();
            } else {
                document.getElementById('download-audio').click();
            }
        }
    </script>
</body>

</html>
