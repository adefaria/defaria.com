<?php
require_once realpath(__DIR__ . '/ip_mapping.php');
require_once realpath(__DIR__ . '/media_functions.php');

if (isset($_GET['audio'])) {
    $audio = $_GET['audio'];
} else {
    echo "No audio file provided.";
    exit;
}

$IPAddr = $_SERVER["REMOTE_ADDR"];
$ipMapping = loadIpMapping($ipMappingFile);
$displayIP = replaceIpWithText($IPAddr, $ipMapping);

$title = getMediaTitle($audio);
$fileName = basename($audio);
$nav = getMediaNavigation($audio);
$nextUrl = $nav['next'];
$prevUrl = $nav['prev'];
$nextFile = $nav['nextFile'] ?? '';
$prevFile = $nav['prevFile'] ?? '';
$description = getMediaDescription($audio);

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    echo json_encode([
        'audio' => $audio,
        'fileName' => $fileName,
        'mimeType' => getAudioMimeType($audio),
        'title' => $title,
        'nextUrl' => $nextUrl,
        'prevUrl' => $prevUrl,
        'nextFile' => $nextFile,
        'prevFile' => $prevFile,
        'description' => $description,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html>

<head>
    <script src="/JavaScript/media_controls.js?v=<?php echo time(); ?>"></script>
    <title><?php echo htmlspecialchars($title); ?></title>
    <style>
        body {
            margin: 0;
            display: flex;
            justify-content: flex-start;
            align-items: center;
            flex-direction: column;
            min-height: 100vh;
            background-color: white;
            color: black;
            font-family: sans-serif;
            transition: background-color 0.3s, color 0.3s;
        }

        body.dark-mode {
            background-color: black;
            color: white;
        }

        .player-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 80%;
            max-width: 600px;
        }

        audio {
            width: 100%;
        }

        .media-title {
            margin: 15px 20px 8px 20px;
            font-size: 2.5rem;
            text-align: center;
            word-break: break-word;
        }

        .autoplay-container {
            display: flex;
            justify-content: center;
            align-items: center;
            margin: 0 0 12px 0;
        }

        .nav-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            margin: 0 0 15px 0;
        }

        .nav-button {
            display: inline-block;
            padding: 8px 16px;
            background-color: #007bff;
            color: white;
            text-decoration: none;
            border: none;
            border-radius: 4px;
            font-weight: bold;
            font-size: 0.95rem;
            cursor: pointer;
            transition: background-color 0.2s;
            max-width: 280px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            vertical-align: middle;
        }

        .nav-button:hover:not(.disabled) {
            background-color: #0056b3;
        }

        .autoplay-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            font-size: 0.95rem;
            user-select: none;
        }

        .autoplay-label input[type="checkbox"] {
            cursor: pointer;
            width: 16px;
            height: 16px;
            margin: 0;
        }

        .nav-button.disabled {
            background-color: #ccc;
            color: #666;
            cursor: not-allowed;
            pointer-events: none;
        }

        body.dark-mode .nav-button.disabled {
            background-color: #444;
            color: #888;
        }

        .media-description {
            width: 100%;
            max-width: 700px;
            margin: 10px 20px 30px 20px;
            padding-top: 15px;
            border-top: 1px solid #ccc;
            text-align: left;
            word-break: break-word;
        }

        body.dark-mode .media-description {
            border-top-color: #444;
        }

        .loop-markers {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 15px;
            margin: 10px 0 5px 0;
            font-size: 0.95rem;
            color: #555;
        }

        body.dark-mode .loop-markers {
            color: #aaa;
        }

        .mark-label {
            font-weight: bold;
        }

        .mark-link {
            color: #007bff;
            text-decoration: underline;
            cursor: pointer;
            font-weight: bold;
        }

        .mark-link:hover {
            color: #0056b3;
            text-decoration: underline;
        }

        body.dark-mode .mark-link {
            color: #4da3ff;
        }

        body.dark-mode .mark-link:hover {
            color: #80bfff;
        }

        .clear-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 22px;
            padding: 0 8px;
            border-radius: 4px;
            border: 1px solid #ccc;
            background: #fff;
            color: #555;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .clear-btn:hover {
            background: #dc3545;
            color: white;
            border-color: #dc3545;
        }

        body.dark-mode .clear-btn {
            background: #2b2b2b;
            color: #aaa;
            border-color: #444;
        }

        body.dark-mode .clear-btn:hover {
            background: #dc3545;
            color: white;
            border-color: #dc3545;
        }

        .speed-select {
            height: 22px;
            padding: 0 6px;
            border-radius: 4px;
            border: 1px solid #ccc;
            background: #fff;
            color: #333;
            font-size: 0.8rem;
            cursor: pointer;
        }

        body.dark-mode .speed-select {
            background: #2b2b2b;
            color: #ddd;
            border-color: #444;
        }

        .mark-val {
            font-family: monospace;
            padding: 2px 6px;
            border-radius: 3px;
            background-color: #eee;
            color: #777;
            cursor: pointer;
            transition: background-color 0.2s, color 0.2s;
        }

        .mark-val:hover {
            outline: 1px dashed #999;
        }

        .mark-val.set {
            background-color: #28a745;
            color: white;
            font-weight: bold;
        }

        body.dark-mode .mark-val {
            background-color: #333;
            color: #aaa;
        }

        body.dark-mode .mark-val:hover {
            outline: 1px dashed #666;
        }

        body.dark-mode .mark-val.set {
            background-color: #28a745;
            color: white;
        }

        .mark-val-input {
            width: 55px;
            font-family: monospace;
            font-size: 0.9rem;
            padding: 1px 3px;
            border: 1px solid #007bff;
            border-radius: 3px;
            text-align: center;
            background: #fff;
            color: #222;
            outline: none;
            box-sizing: border-box;
            vertical-align: middle;
        }

        body.dark-mode .mark-val-input {
            background: #2b2b2b;
            color: #eee;
            border-color: #4da3ff;
        }

        .media-toast {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            background-color: rgba(0, 0, 0, 0.85);
            color: white;
            padding: 8px 18px;
            border-radius: 20px;
            font-size: 0.95rem;
            font-weight: 500;
            letter-spacing: 0.3px;
            z-index: 9999;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.25s ease-in-out, transform 0.25s ease-in-out;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
        }


        .media-help-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(2px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.2s ease;
        }

        .media-help-overlay.visible {
            opacity: 1;
            pointer-events: auto;
        }

        .media-help-card {
            background: #fff;
            color: #222;
            border-radius: 8px;
            padding: 20px 24px;
            max-width: 480px;
            width: 90%;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.4);
            transform: scale(0.95);
            transition: transform 0.2s ease;
        }

        .media-help-overlay.visible .media-help-card {
            transform: scale(1);
        }

        body.dark-mode .media-help-card {
            background: #1e1e1e;
            color: #e0e0e0;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.8);
            border: 1px solid #333;
        }

        .media-help-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            border-bottom: 1px solid #eee;
            padding-bottom: 8px;
        }

        body.dark-mode .media-help-header {
            border-bottom-color: #333;
        }

        .media-help-header h3 {
            margin: 0;
            font-size: 1.25rem;
        }

        .media-help-close {
            background: transparent;
            border: none;
            font-size: 1.5rem;
            line-height: 1;
            color: #888;
            cursor: pointer;
            padding: 0 4px;
        }

        .media-help-close:hover {
            color: #111;
        }

        body.dark-mode .media-help-close:hover {
            color: #fff;
        }

        .media-help-table {
            width: 100%;
            border-collapse: collapse;
        }

        .media-help-table td {
            padding: 6px 4px;
            font-size: 0.95rem;
        }

        .media-help-table td:first-child {
            width: 35%;
            white-space: nowrap;
        }

        .media-help-table kbd {
            display: inline-block;
            padding: 2px 7px;
            font-family: monospace;
            font-size: 0.85rem;
            font-weight: bold;
            border-radius: 4px;
            background-color: #f2f2f2;
            border: 1px solid #ccc;
            box-shadow: 0 1px 1px rgba(0, 0, 0, 0.1);
            color: #333;
        }

        body.dark-mode .media-help-table kbd {
            background-color: #2c2c2c;
            border-color: #444;
            color: #ddd;
            box-shadow: 0 1px 1px rgba(0, 0, 0, 0.4);
        }

        .help-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 50%;
            border: 1px solid #ccc;
            background: #f8f8f8;
            color: #666;
            font-size: 0.8rem;
            font-weight: bold;
            cursor: pointer;
            line-height: 1;
            padding: 0;
            margin-left: 6px;
            transition: all 0.2s;
        }

        .help-btn:hover {
            background: #007bff;
            color: white;
            border-color: #007bff;
        }

        body.dark-mode .help-btn {
            background: #2b2b2b;
            color: #aaa;
            border-color: #444;
        }

        body.dark-mode .help-btn:hover {
            background: #007bff;
            color: white;
            border-color: #007bff;
        }

        .media-toast.visible {
            opacity: 1;
            transform: translateX(-50%) translateY(5px);
        }
    </style>
    <script>
        function updateTheme() {
            try {
                const parentTheme = window.parent.document.documentElement.getAttribute('data-theme');
                if (parentTheme === 'dark') {
                    document.body.classList.add('dark-mode');
                } else {
                    document.body.classList.remove('dark-mode');
                }
            } catch (e) {
                if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.body.classList.add('dark-mode');
                }
            }
        }
        document.addEventListener('DOMContentLoaded', updateTheme);
        if (window !== window.top) {
            try {
                const observer = new MutationObserver(updateTheme);
                observer.observe(window.parent.document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
            } catch (e) { }
        }
    </script>
</head>

<body>
    <div class="player-container">
        <h2 class="media-title" id="media-title"><?php echo htmlspecialchars($title); ?></h2>

        <div class="autoplay-container">
            <label class="autoplay-label" for="autoplay_toggle">
                <input type="checkbox" id="autoplay_toggle" name="autoplay_toggle">
                Autoplay
            </label>
        </div>

        <div class="nav-controls">
            <a id="prev-button" href="<?php echo !empty($prevUrl) ? htmlspecialchars($prevUrl) : '#'; ?>" class="nav-button prev-button<?php echo empty($prevUrl) ? ' disabled' : ''; ?>" title="<?php echo !empty($prevFile) ? 'Previous: ' . htmlspecialchars($prevFile) : 'No previous track'; ?>">&laquo; <?php echo !empty($prevFile) ? htmlspecialchars($prevFile) : 'Previous'; ?></a>
            <a id="next-button" href="<?php echo !empty($nextUrl) ? htmlspecialchars($nextUrl) : '#'; ?>" class="nav-button next-button<?php echo empty($nextUrl) ? ' disabled' : ''; ?>" title="<?php echo !empty($nextFile) ? 'Next: ' . htmlspecialchars($nextFile) : 'No next track'; ?>"><?php echo !empty($nextFile) ? htmlspecialchars($nextFile) : 'Next'; ?> &raquo;</a>
        </div>

        <audio id="audio" controls autoplay>
            <source src="<?php echo htmlspecialchars($audio); ?>" type="<?php echo htmlspecialchars(getAudioMimeType($audio)); ?>">
            Your browser does not support the audio tag.
        </audio>
        <div class="loop-markers" id="loop-markers">
            <select id="playback-speed" class="speed-select" title="Playback Speed">
                <option value="1">1.0x</option>
                <option value="0.9">0.9x</option>
                <option value="0.8">0.8x</option>
                <option value="0.7">0.7x</option>
                <option value="0.6">0.6x</option>
                <option value="0.5">0.5x</option>
            </select>
            <span><a href="#" class="mark-link" id="btn-mark-a" title="Set Mark A (A)"><span class="mark-label">Mark A:</span></a> <span id="mark-a" class="mark-val">not set</span></span>
            <span><a href="#" class="mark-link" id="btn-mark-b" title="Set Mark B (B)"><span class="mark-label">Mark B:</span></a> <span id="mark-b" class="mark-val">not set</span></span>
            <button type="button" id="clear-loop-button" class="clear-btn" title="Clear A-B Loop (C)">Clear</button>
            <button type="button" id="help-button" class="help-btn" title="Keyboard Shortcuts (?)">?</button>
        </div>

        <div class="media-description" id="media-description" style="<?php echo empty($description) ? 'display:none;' : ''; ?>">
            <?php echo $description; ?>
        </div>
    </div>

    <script>
        function setCookie(name, value, days) {
            let expires = "";
            if (days) {
                const date = new Date();
                date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
                expires = "; expires=" + date.toUTCString();
            }
            document.cookie = name + "=" + (value || "") + expires + "; path=/";
        }

        function getCookie(name) {
            const nameEQ = name + "=";
            const ca = document.cookie.split(';');
            for (let i = 0; i < ca.length; i++) {
                let c = ca[i];
                while (c.charAt(0) === ' ') c = c.substring(1, c.length);
                if (c.indexOf(nameEQ) === 0) return c.substring(nameEQ.length, c.length);
            }
            return null;
        }

        const audioID = document.getElementById('audio');
        const speedSelect = document.getElementById('playback-speed');
        if (speedSelect && audioID) {
            const applyAudioSpeed = () => {
                const rate = parseFloat(speedSelect.value) || 1.0;
                audioID.playbackRate = rate;
                if ('preservesPitch' in audioID) audioID.preservesPitch = true;
            };
            speedSelect.addEventListener('change', applyAudioSpeed);
            audioID.addEventListener('loadedmetadata', applyAudioSpeed);
            applyAudioSpeed();
        }
        const titleEl = document.getElementById('media-title');
        const descEl = document.getElementById('media-description');
        const prevBtn = document.getElementById('prev-button');
        const nextBtn = document.getElementById('next-button');
        const autoplayToggle = document.getElementById('autoplay_toggle');
        let autoplayEnabled = getCookie('media_autoplay') !== 'false' && getCookie('media_autoadvance') !== 'false';

        if (autoplayToggle) {
            autoplayToggle.checked = autoplayEnabled;
            autoplayToggle.addEventListener('change', (e) => {
                autoplayEnabled = e.target.checked;
                setCookie('media_autoplay', autoplayEnabled ? 'true' : 'false', 365);
                setCookie('media_autoadvance', autoplayEnabled ? 'true' : 'false', 365);
            });
        }

        let audioFile = <?php echo json_encode($audio); ?>;
        let currentFileName = <?php echo json_encode($fileName); ?>;
        let nextUrl = <?php echo json_encode($nextUrl); ?>;
        let prevUrl = <?php echo json_encode($prevUrl); ?>;
        let nextFile = <?php echo json_encode($nextFile); ?>;
        let prevFile = <?php echo json_encode($prevFile); ?>;
        let mediaTitle = <?php echo json_encode($title); ?>;

        const supportedAudioExts = ['mp3', 'm4a', 'wav', 'ogg', 'flac', 'aac'];

        // Ensure playback starts from 0 without triggering a spurious seek event on metadata load
        if (audioID.currentTime !== 0) {
            audioID.currentTime = 0;
        }

        function formatTime(seconds) {
            const totalSeconds = Math.max(0, Math.round(seconds || 0));
            const mins = Math.floor(totalSeconds / 60);
            const secs = totalSeconds % 60;
            return String(mins).padStart(2, '0') + ':' + String(secs).padStart(2, '0');
        }

        // --- Screen Wake Lock API ---
        let wakeLock = null;
        async function requestWakeLock() {
            if ('wakeLock' in navigator && wakeLock === null) {
                try {
                    wakeLock = await navigator.wakeLock.request('screen');
                } catch (err) {}
            }
        }

        function releaseWakeLock() {
            if (wakeLock !== null) {
                wakeLock.release().then(() => { wakeLock = null; }).catch(() => {});
            }
        }

        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible' && isPlaying) {
                requestWakeLock();
            }
        });

        // --- Media Session API (Mobile Background Audio & Lock Screen Controls) ---
        function updateMediaSession() {
            if (!('mediaSession' in navigator)) return;
            navigator.mediaSession.metadata = new MediaMetadata({
                title: mediaTitle,
                artist: 'DeFaria.com',
                album: 'Audio Playback'
            });

            navigator.mediaSession.setActionHandler('play', () => { audioID.play(); });
            navigator.mediaSession.setActionHandler('pause', () => { audioID.pause(); });
            navigator.mediaSession.setActionHandler('previoustrack', prevUrl ? () => { navigateTrack(prevUrl, false); } : null);
            navigator.mediaSession.setActionHandler('nexttrack', nextUrl ? () => { navigateTrack(nextUrl, false); } : null);
        }

        updateMediaSession();

        let startTime = 0;
        let totalTimeListened = 0;
        let isPlaying = false;
        let audioStarted = false;
        let audioEnded = false;
        let isSeeking = false;
        let seekTimeout = null;
        let hasProgressed = false;
        let bailLogged = false;

        function resetTrackState() {
            clearTimeout(seekTimeout);
            startTime = 0;
            totalTimeListened = 0;
            isPlaying = false;
            audioStarted = false;
            audioEnded = false;
            isSeeking = false;
            seekTimeout = null;
            hasProgressed = false;
            bailLogged = false;
            if (window.mediaControls) {
                window.mediaControls.resetLoop();
            }
        }

        function updateNavButtons() {
            if (prevUrl) {
                prevBtn.href = prevUrl;
                prevBtn.classList.remove('disabled');
                prevBtn.textContent = '« ' + (prevFile || 'Previous');
                prevBtn.title = 'Previous: ' + (prevFile || '');
            } else {
                prevBtn.href = '#';
                prevBtn.classList.add('disabled');
                prevBtn.textContent = '« Previous';
                prevBtn.title = 'No previous track';
            }
            if (nextUrl) {
                nextBtn.href = nextUrl;
                nextBtn.classList.remove('disabled');
                nextBtn.textContent = (nextFile || 'Next') + ' »';
                nextBtn.title = 'Next: ' + (nextFile || '');
            } else {
                nextBtn.href = '#';
                nextBtn.classList.add('disabled');
                nextBtn.textContent = 'Next »';
                nextBtn.title = 'No next track';
            }
        }

        async function navigateTrack(monitorUrl, isAutoAdvance) {
            if (!monitorUrl) return;
            try {
                const parsed = new URL(monitorUrl, window.location.origin);
                const targetPath = parsed.searchParams.get('u');
                if (targetPath) {
                    const ext = targetPath.split('.').pop().toLowerCase();
                    if (supportedAudioExts.includes(ext)) {
                        if (!isAutoAdvance && audioStarted && !audioEnded && !bailLogged) {
                            bailLogged = true;
                            if (isPlaying) {
                                totalTimeListened += Math.max(0, audioID.currentTime - startTime);
                            }
                            logmsg('user bailed @ ' + formatTime(totalTimeListened));
                        }

                        // Record access in monitorFile background mode without full page reload
                        fetch(monitorUrl + '&bg=1', { keepalive: true }).catch(() => {});

                        const resp = await fetch('/php/audioplayback.php?ajax=1&audio=' + encodeURIComponent(targetPath));
                        if (resp.ok) {
                            const data = await resp.json();
                            resetTrackState();
                            audioFile = data.audio;
                            currentFileName = data.fileName;
                            nextUrl = data.nextUrl;
                            prevUrl = data.prevUrl;
                            nextFile = data.nextFile || '';
                            prevFile = data.prevFile || '';
                            mediaTitle = data.title;

                            document.title = data.title;
                            titleEl.textContent = data.title;
                            if (data.description) {
                                descEl.innerHTML = data.description;
                                descEl.style.display = '';
                            } else {
                                descEl.innerHTML = '';
                                descEl.style.display = 'none';
                            }
                            updateNavButtons();
                            updateMediaSession();

                            history.pushState({ audio: data.audio }, data.title, '/php/audioplayback.php?audio=' + encodeURIComponent(data.audio));

                            // Reuse the same blessed <audio> element so iOS Safari allows continuous autoplay
                            const sourceEl = audioID.querySelector('source');
                            if (sourceEl) {
                                sourceEl.setAttribute('src', data.audio);
                                sourceEl.setAttribute('type', data.mimeType);
                            }
                            audioID.src = data.audio;
                            audioID.load();
                            audioID.play().catch(() => {});
                            return;
                        }
                    }
                }
            } catch (err) {}

            window.location.href = monitorUrl;
        }

        prevBtn.addEventListener('click', (e) => {
            if (!prevUrl) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            navigateTrack(prevUrl, false);
        });

        nextBtn.addEventListener('click', (e) => {
            if (!nextUrl) {
                e.preventDefault();
                return;
            }
            e.preventDefault();
            navigateTrack(nextUrl, false);
        });

        audioID.addEventListener('timeupdate', () => {
            if (audioID.currentTime >= 1) {
                hasProgressed = true;
            }
        });

        audioID.addEventListener('play', () => {
            isPlaying = true;
            startTime = audioID.currentTime;
            requestWakeLock();
            if ('mediaSession' in navigator) {
                navigator.mediaSession.playbackState = 'playing';
            }
            if (!audioStarted) {
                audioStarted = true;
                logmsg('Started ' + currentFileName);
            } else {
                logmsg('Resumed @ ' + formatTime(audioID.currentTime));
            }
        });

        audioID.addEventListener('pause', () => {
            releaseWakeLock();
            if ('mediaSession' in navigator) {
                navigator.mediaSession.playbackState = 'paused';
            }
            if (isPlaying && !isSeeking && !audioEnded && !audioID.ended) {
                totalTimeListened += Math.max(0, audioID.currentTime - startTime);
                logmsg('Paused  @ ' + formatTime(audioID.currentTime));
            }
            isPlaying = false;
        });

        audioID.addEventListener('seeking', () => {
            isSeeking = true;
            clearTimeout(seekTimeout);
        });

        audioID.addEventListener('seeked', () => {
            clearTimeout(seekTimeout);
            seekTimeout = setTimeout(() => {
                isSeeking = false;
                const currentRounded = Math.round(audioID.currentTime);
                if (currentRounded === 0 && !hasProgressed) {
                    return;
                }
                if (currentRounded > 0) {
                    hasProgressed = true;
                }
                logmsg('Seeked to ' + formatTime(audioID.currentTime));
                if (isPlaying) {
                    totalTimeListened += Math.max(0, audioID.currentTime - startTime);
                    startTime = audioID.currentTime;
                }
            }, 200);
        });

        audioID.addEventListener('ended', () => {
            audioEnded = true;
            releaseWakeLock();
            if ('mediaSession' in navigator) {
                navigator.mediaSession.playbackState = 'none';
            }
            logmsg('Ended ' + currentFileName + ' @ ' + formatTime(audioID.currentTime));
            if (nextUrl && autoplayEnabled) {
                navigateTrack(nextUrl, true);
            }
        });

        function logmsg(msg) {
            const fileType = 'Audio';
            const IPAddr = "<?php echo $displayIP; ?>";
            const referer = <?php echo json_encode($_SERVER['HTTP_REFERER'] ?? ''); ?>;

            const data = {
                IPAddr: IPAddr,
                fileType: fileType,
                file: audioFile,
                msg: msg,
                referer: referer,
            };

            const payload = JSON.stringify(data);
            if (navigator.sendBeacon) {
                const blob = new Blob([payload], { type: 'application/json' });
                if (navigator.sendBeacon('/php/log_action.php', blob)) {
                    return;
                }
            }

            fetch('/php/log_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: payload,
                keepalive: true
            }).catch(() => {});
        }

        function handlePageUnload() {
            if (bailLogged) return;
            bailLogged = true;
            releaseWakeLock();
            if (audioStarted && !audioEnded) {
                if (isPlaying) {
                    totalTimeListened += Math.max(0, audioID.currentTime - startTime);
                }
                logmsg('user bailed @ ' + formatTime(totalTimeListened));
            }
        }

        function downloadCurrentMedia() {
            if (!audioFile) return;
            const a = document.createElement('a');
            a.href = audioFile;
            a.download = currentFileName || '';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }

        window.mediaControls = initMediaControls({
            media: audioID,
            markA: document.getElementById('mark-a'),
            markB: document.getElementById('mark-b'),
            markABtn: document.getElementById('btn-mark-a'),
            markBBtn: document.getElementById('btn-mark-b'),
            clearBtn: document.getElementById('clear-loop-button'),
            helpButton: document.getElementById('help-button'),
            skipSeconds: 10,
            enableFullscreen: false,
            enableMute: true,
            onDownload: downloadCurrentMedia,
            onNext: () => {
                if (!nextUrl) return false;
                navigateTrack(nextUrl, false);
                return true;
            },
            onPrev: () => {
                if (!prevUrl) return false;
                navigateTrack(prevUrl, false);
                return true;
            }
        });

        window.addEventListener('pagehide', handlePageUnload);
        window.addEventListener('beforeunload', handlePageUnload);
    </script>
</body>

</html>