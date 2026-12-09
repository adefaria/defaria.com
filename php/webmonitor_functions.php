<?php
require_once realpath(__DIR__ . '/ip_mapping.php');

/**
 * Gets the HTTP address (URL) of the document root.
 *
 * @return string The HTTP address of the document root (e.g., "https://www.example.com/").
 */
function getDocumentRootHttpAddress(): string
{
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? null;

    if (!$host) {
        return "Unable to determine document root HTTP address.";
    }

    return $protocol . '://' . $host . '/';
}

/**
 * Generates a full URL from a relative URL and the current request context.
 *
 * @param string $relativeUrl The relative URL (e.g., "/Media/song.mp3").
 * @return string|null The full URL, or null if the full URL could not be determined.
 */
function getFullUrl(string $relativeUrl): ?string
{
    if (preg_match('/^(http|https):\/\//', $relativeUrl)) {
        return $relativeUrl;
    }

    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? null;
    $requestUri = $_SERVER['REQUEST_URI'] ?? null;

    if (!$host || !$requestUri) {
        return null;
    }

    if (strpos($relativeUrl, '/') === 0) {
        return getDocumentRootHttpAddress() . substr($relativeUrl, 1);
    }

    return ($_SERVER['HTTP_REFERER'] ?? '') . $relativeUrl;
}

/**
 * Determines whether the given IP address belongs to the home LAN / owner.
 *
 * @param string $ipAddr
 * @param array $ipMapping
 * @param string $displayValue
 * @return bool
 */
function isHomeLanClient(string $ipAddr, array $ipMapping, string $displayValue): bool
{
    $myip = getHomeIp();

    return (
        ($myip && $ipAddr === $myip) ||
        $ipAddr === '127.0.0.1' ||
        $ipAddr === '::1' ||
        str_starts_with($ipAddr, '192.168.') ||
        str_starts_with($ipAddr, '10.') ||
        (isset($ipMapping[$ipAddr]) && (str_contains($ipMapping[$ipAddr], 'Home LAN') || str_contains($ipMapping[$ipAddr], 'Andrew DeFaria'))) ||
        str_contains($displayValue, 'Home LAN') ||
        str_contains($displayValue, 'Andrew DeFaria')
    );
}

/**
 * Logs access to .history and sends a WebMonitor email notification if the client
 * is not on the home LAN and is not a preview/scraper bot.
 *
 * @param string $url Web-relative path starting with '/'
 * @param string $verb Action verb for subject/heading (e.g., "accessed", "started playing")
 * @param string $historyVerb Action verb for .history log (e.g., "accessed", "played")
 * @param string|null $refererOverride Optional referer string captured earlier
 * @return void
 */
function sendWebMonitorNotification(
    string $url,
    string $verb = 'accessed',
    string $historyVerb = 'accessed',
    ?string $refererOverride = null
): void {
    global $ipMappingFile;

    if (isPreviewBot() || isScraperOrBot() || !hasValidReferer(true)) {
        return;
    }

    $ipAddr = $_SERVER['REMOTE_ADDR'] ?? '';
    if ($ipAddr === '') {
        return;
    }

    $ipMapping = loadIpMapping($ipMappingFile);
    $displayValue = replaceIpWithText($ipAddr, $ipMapping);

    if (isHomeLanClient($ipAddr, $ipMapping, $displayValue)) {
        return;
    }

    $fullURL = getFullUrl($url);
    $safeUrl = htmlspecialchars($url);
    $safeDisplay = htmlspecialchars($displayValue);

    $msg = '<html><body>';
    if ($displayValue == $ipAddr) {
        $msg .= "<h1>Somebody $verb $safeUrl</h1>";
    } else {
        $msg .= "<h1>$safeDisplay $verb $safeUrl</h1>";
    }

    $msg .= "<p>Full URL: " . htmlspecialchars((string)$fullURL) . "</p>";
    $msg .= "<p>Here's what I know about them:</p>";

    $referer = ($refererOverride !== null && $refererOverride !== '')
        ? $refererOverride
        : ($_SERVER['HTTP_REFERER'] ?? '');

    if ($referer !== '') {
        $msg .= "HTTP_REFERER: " . htmlspecialchars($referer) . "<br>";
    } else {
        $msg .= "HTTP_REFERER: URL Typed<br>";
    }

    foreach ($_SERVER as $key => $value) {
        if (preg_match("/^REMOTE/", $key) || preg_match("/^HTTP_USER_AGENT/", $key)) {
            $msg .= "$key: $value<br>";

            if ($key === 'REMOTE_ADDR') {
                $output = [];
                $result = 0;
                exec("whois " . escapeshellarg($value), $output, $result);

                foreach ($output as $line) {
                    $msg .= htmlspecialchars($line) . "<br>";
                }
            }
        }
    }

    $histfile = @fopen('/web/pm/.history', 'a');
    if ($histfile) {
        $date = date(DATE_RFC822);
        fwrite($histfile, "$ipAddr $historyVerb $url $date\n");
        fclose($histfile);
    }

    $msg .= '</body></html>';

    $headers = "MIME-Version: 1.0\r\n";
    $headers .= "Content-type: text/html; charset=iso-8859-1\r\n";
    $headers .= "From: WebMonitor <WebMonitor@DeFaria.com>";

    if ($displayValue == $ipAddr) {
        $subject = "Somebody just $verb $url";
    } else {
        $subject = "$displayValue just $verb $url";
    }

    $displayIP = replaceIpWithText($ipAddr, $ipMapping);
    $subject = str_replace($ipAddr, $displayIP, $subject);
    $msg = str_replace("REMOTE_ADDR: $ipAddr", "REMOTE_ADDR: $displayIP", $msg);

    mail("andrew@defaria.com", $subject, $msg, $headers);
}
?>
