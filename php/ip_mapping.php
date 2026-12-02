<?php
// Define the path to the IP mapping file
$ipMappingFile = realpath(__DIR__ . '/../pm/ips');

/**
 * Resolves the external IP address for defaria.synology.me.
 *
 * @return string The resolved IP address or empty string on failure.
 */
if (!function_exists('getHomeIp')) {
    function getHomeIp(): string
    {
        $host = 'defaria.synology.me';
        $ip = gethostbyname($host);

        if ($ip !== $host && $ip !== '127.0.0.1' && $ip !== '127.0.1.1') {
            return $ip;
        }

        $aRecords = @dns_get_record($host, DNS_A);
        if (!empty($aRecords) && isset($aRecords[0]['ip'])) {
            return $aRecords[0]['ip'];
        }

        return '';
    }
}

/**
 * Checks if the current HTTP request comes from a link-preview or social crawler bot.
 *
 * @return bool True if the User-Agent matches known link preview bots.
 */
if (!function_exists('isPreviewBot')) {
    function isPreviewBot(): bool
    {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if ($ua === '') {
            return false;
        }
        $bots = [
            'facebookexternalhit',
            'Facebot',
            'Twitterbot',
            'Slackbot',
            'WhatsApp',
            'Discordbot',
            'TelegramBot',
            'LinkedInBot',
            'Applebot',
            'Pinterest',
            'SkypeUriPreview',
        ];
        foreach ($bots as $bot) {
            if (stripos($ua, $bot) !== false) {
                return true;
            }
        }
        return false;
    }
}

/**
 * Checks if the current HTTP request comes from an automated scraper, crawler, or empty User-Agent.
 * Social link-preview bots (handled by isPreviewBot) are excluded so link previews continue to work.
 *
 * @return bool True if the request appears to be a non-preview bot or scraper.
 */
if (!function_exists('isScraperOrBot')) {
    function isScraperOrBot(): bool
    {
        if (isPreviewBot()) {
            return false;
        }

        $ua = trim($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($ua === '') {
            return true;
        }

        $pattern = '/(?:'
            . 'bot\b|crawler|spider|scraper|'
            . '\bcurl\b|\bwget\b|python-requests|python-urllib|httpx|aiohttp|'
            . 'Go-http-client|libwww-perl|Scrapy|node-fetch|axios\/|undici|'
            . 'HeadlessChrome|PhantomJS|'
            . 'Bytespider|GPTBot|ChatGPT-User|OAI-SearchBot|ClaudeBot|anthropic-ai|PerplexityBot|'
            . 'Googlebot|bingbot|YandexBot|DuckDuckBot|AhrefsBot|SemrushBot|MJ12bot|DotBot|PetalBot|DataForSeoBot'
            . ')/i';

        return preg_match($pattern, $ua) === 1;
    }
}

/**
 * Validates the HTTP_REFERER header against allowed site hostnames.
 *
 * @param bool $allowEmpty Whether to treat an empty/missing Referer as valid.
 * @return bool True if the Referer is valid (or empty when $allowEmpty is true).
 */
if (!function_exists('hasValidReferer')) {
    function hasValidReferer(bool $allowEmpty = true): bool
    {
        $referer = trim($_SERVER['HTTP_REFERER'] ?? '');
        if ($referer === '') {
            return $allowEmpty;
        }

        $host = parse_url($referer, PHP_URL_HOST);
        if (!$host) {
            return false;
        }
        $host = strtolower($host);

        $serverHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
        $allowedExact = array_filter([
            'defaria.com',
            'www.defaria.com',
            'earth.defariahome.com',
            'localhost',
            '127.0.0.1',
            $serverHost,
        ]);

        if (in_array($host, $allowedExact, true)) {
            return true;
        }

        return str_ends_with($host, '.defaria.com') || str_ends_with($host, '.defariahome.com');
    }
}

/**
 * Loads the IP mapping from the specified file.
 *
 * @param string $filePath The path to the IP mapping file.
 * @return array An associative array where keys are IP addresses and values are their corresponding text descriptions.
 */
function loadIpMapping(string $filePath): array
{
    $ipMapping = [];

    if (file_exists($filePath) && is_readable($filePath)) {
        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        foreach ($lines as $line) {
            // Ignore comment lines
            if (strpos(trim($line), '#') === 0) {
                continue;
            }

            // Split the line into IP and text
            $parts = preg_split('/\s+/', $line, 2);

            if (count($parts) === 2) {
                $ipMapping[$parts[0]] = $parts[1];
            }
        }
    }

    $homeIp = getHomeIp();
    if ($homeIp && !isset($ipMapping[$homeIp])) {
        $ipMapping[$homeIp] = 'Andrew DeFaria (Home LAN)';
    }

    return $ipMapping;
}

/**
 * Replaces the IP address with its corresponding text from the mapping, if available.
 *
 * @param string $ip The IP address to look up.
 * @param array $ipMapping The IP mapping array.
 * @return string The text description if found, otherwise the original IP address.
 */
function replaceIpWithText(string $ip, array $ipMapping): string
{
    return $ipMapping[$ip] ?? $ip;
}
?>