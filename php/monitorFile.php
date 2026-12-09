<?php
// Use __DIR__ and realpath() to construct the absolute path
require_once realpath(__DIR__ . '/ip_mapping.php');
require_once realpath(__DIR__ . '/webmonitor_functions.php');

$IPAddr = $_SERVER["REMOTE_ADDR"];
$download = isset($_GET['download']) ? $_GET['download'] : null;

// Define the filesystem path to the web server's document root.
$fsWebRoot = '/web'; // Set to your actual web root path

if (!$fsWebRoot) {
    // Fallback or error if $_SERVER['DOCUMENT_ROOT'] is not set or invalid
    die("Error: Could not determine web root filesystem path.");
}

function debug($message)
{
    echo "<font color='red'>$message</font><br>";
}

// --- Main ---
$URL = "";
$path = null; // Initialize $path to null

$myip = getHomeIp();

// Load the IP mapping
$ipMapping = loadIpMapping($ipMappingFile);

$displayValue = replaceIpWithText($IPAddr, $ipMapping);

if (isset($_GET['u'])) {
    $URL = $_GET['u'];

    // The 'u' parameter is expected to be the web-relative path starting with '/'
    if (empty($URL) || $URL[0] !== '/') {
        header("HTTP/1.0 400 Bad Request");
        echo "Invalid URL format.";
        exit;
    }

    // Construct the potential filesystem path by prepending the document root
    $potentialPath = $fsWebRoot . $URL;

    // Resolve the real path and perform security check
    $realPath = $potentialPath;

    // Security check: Ensure the resolved path exists, is a file, and is within the document root
    if ($realPath === false || !is_file($realPath) || strpos($realPath, $fsWebRoot) !== 0) {
        header("HTTP/1.0 404 Not Found");
        echo "File not found or access denied.";
        exit;
    }

    // Use the validated and resolved path
    $path = $realPath;

    // Now, $path holds the correct absolute filesystem path (e.g., /opt/defaria.com/web/tmp/Something.mp3)
    // And $URL holds the correct web-relative path (e.g., /web/tmp/Something.mp3)
    // The rest of the script can proceed using $path for file operations and $URL for display/logging.

} else {
    echo "No URL passed in";
    exit;
} // if

function log_playback($msg, $ip)
{
    $logFile = '/web/pm/playback.log';
    $timestamp = date('H:i:s');
    $entry = "$timestamp [$ip] $msg\n";
    file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
}

$isPreview = isPreviewBot();

// Block automated scrapers and foreign referers before serving or notifying
if (isScraperOrBot() || !hasValidReferer(true)) {
    http_response_code(403);
    echo "Access denied.";
    exit;
}

// Check if the download parameter is set in $_GET
if (isset($download)) {
    $filename = urldecode($_GET['download']);
    $trimmedFilename = substr($filename, 1, -1);

    if (!$isPreview) {
        // Log the download action to playback.log
        $logMessage = "Downloaded " . $trimmedFilename;
        log_playback($logMessage, $displayValue);
    }

    // Set headers for file download.
    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . trim($trimmedFilename) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit; // Important: Stop further execution after sending the file
}

// Require media helper functions
require_once realpath(__DIR__ . '/media_functions.php');

// Determine file type based on extension and send redirect immediately
// so slow whois/mail lookups do not stall playback or expire iOS user gestures.
$fileExtension = strtolower(pathinfo($URL, PATHINFO_EXTENSION));
$isVideoFile = in_array($fileExtension, ['mp4', 'webm', 'ogv', 'mkv', 'mov'], true);
$isAudioFile = in_array($fileExtension, ['m4a', 'mp3', 'wav', 'ogg', 'flac', 'aac'], true);
$isImageFile = in_array($fileExtension, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'], true);

if (isset($_GET['bg'])) {
    http_response_code(204);
} elseif ($isVideoFile) {
    header("Location: /php/videoplayback.php?video=" . urlencode($URL));
} elseif ($isAudioFile) {
    header("Location: /php/audioplayback.php?audio=" . urlencode($URL));
} elseif ($isImageFile) {
    header("Location: /php/imageview.php?image=" . urlencode($URL));
} else {
    header("Location: " . $URL);
}

if (function_exists('fastcgi_finish_request')) {
    fastcgi_finish_request();
}

// Only log and send WebMonitor email for non-audio/video accesses here;
// audio/video files log "Started <file>" and send the email when playback actually begins.
if (!$isAudioFile && !$isVideoFile) {
    $me = isHomeLanClient($IPAddr, $ipMapping, $displayValue);

    if (!$me && !$isPreview) {
        if ($download) {
            $verb = "Downloading";
        } elseif ($isImageFile) {
            $verb = "Viewing";
        } else {
            $verb = "Opening";
        }
        $logMessage = "$verb " . basename($URL);
        log_playback($logMessage, $displayValue);

        sendWebMonitorNotification($URL, $download ? 'downloaded' : 'accessed', $download ? 'downloaded' : 'accessed');
    }
}

exit;
?>
