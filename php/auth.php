<?php
/**
 * Authentication and Access Control Engine for defaria.com
 * Handles user credentials, HMAC-signed session cookies, and allowlist routing.
 */

class SiteAuth {
    private static $configFile = '/opt/defaria.com/etc/auth_config.json';
    private static $usersFile = '/opt/defaria.com/etc/auth_users.json';
    private static $allowlistFile = '/opt/defaria.com/etc/public_routes.json';
    
    const COOKIE_NAME = 'defaria_auth';
    const SESSION_DURATION = 2592000; // 30 days in seconds

    /**
     * Get or initialize configuration containing the HMAC secret.
     */
    public static function getConfig() {
        if (!file_exists(self::$configFile)) {
            $defaultConfig = [
                'hmac_secret' => bin2hex(random_bytes(32)),
                'cookie_name' => self::COOKIE_NAME,
                'session_duration' => self::SESSION_DURATION,
                'created_at' => date('c')
            ];
            @mkdir(dirname(self::$configFile), 0775, true);
            file_put_contents(self::$configFile, json_encode($defaultConfig, JSON_PRETTY_PRINT));
            @chmod(self::$configFile, 0660);
            return $defaultConfig;
        }

        $content = file_get_contents(self::$configFile);
        return json_decode($content, true) ?: [];
    }

    /**
     * Load user store.
     */
    public static function getUsers() {
        if (!file_exists(self::$usersFile)) {
            return [];
        }
        $content = file_get_contents(self::$usersFile);
        return json_decode($content, true) ?: [];
    }

    /**
     * Authoritative catalog of restricted pages that can be assigned per-user.
     * Admin ('andrew') always has access to all pages.
     */
    public static function getRestrictedPages() {
        return [
            'aitrader' => [
                'label' => 'AI Trader',
                'description' => 'Autonomous portfolio management & catalyst analysis',
                'paths' => ['/aitrader'],
                'url' => '/?url=/aitrader'
            ],
            'fdb' => [
                'label' => 'FDB',
                'description' => 'Data broker privacy enforcement dashboard',
                'paths' => ['/fdb'],
                'url' => '/?url=/fdb'
            ],
            'jobhunt' => [
                'label' => 'Job Hunt',
                'description' => 'Job opportunities and interview pipelines',
                'paths' => ['/jobhunt'],
                'url' => '/?url=/jobhunt'
            ],
            'reachout' => [
                'label' => 'Reach Out',
                'description' => 'Networking and relationship management',
                'paths' => ['/reachout'],
                'url' => '/?url=/reachout'
            ],
            'uvr' => [
                'label' => "Andrew's Stem Splitter",
                'description' => 'AI stem separation tool (UVR5)',
                'paths' => ['/uvr', '/uvr-app', '/spleeter'],
                'url' => '/uvr'
            ],
            'yt' => [
                'label' => 'YouTube Download',
                'description' => 'Download videos from YouTube',
                'paths' => ['/yt', '/ytdownload'],
                'url' => '/ytdownload'
            ],
            'upload' => [
                'label' => 'File Upload',
                'description' => 'File upload utility',
                'paths' => ['/upload', '/upload.php'],
                'url' => '/upload'
            ],
            'webmonitor' => [
                'label' => 'Web Monitor',
                'description' => 'Link view tracking and log viewer',
                'paths' => ['/webmonitor', '/wm', '/php/logviewer.php'],
                'url' => '/webmonitor'
            ],
            'dad' => [
                'label' => 'Dad',
                'description' => 'Private Dad section',
                'paths' => ['/Dad'],
                'url' => '/Dad'
            ],
            'danielle' => [
                'label' => 'Danielle',
                'description' => 'Private Danielle section',
                'paths' => ['/Danielle'],
                'url' => '/Danielle'
            ],
            'olga' => [
                'label' => 'Olga',
                'description' => 'Private Olga section',
                'paths' => ['/Olga'],
                'url' => '/Olga'
            ],
            'gd' => [
                'label' => 'GD',
                'description' => 'Private GD section',
                'paths' => ['/GD'],
                'url' => '/GD'
            ],
            'cvsadm' => [
                'label' => 'CVS Admin',
                'description' => 'CVS administration area',
                'paths' => ['/cvsadm'],
                'url' => '/cvsadm'
            ],
            'downloads' => [
                'label' => 'Downloads',
                'description' => 'Private downloads directory',
                'paths' => ['/downloads'],
                'url' => '/downloads'
            ],
            'privacy' => [
                'label' => 'Privacy',
                'description' => 'Private privacy files',
                'paths' => ['/privacy'],
                'url' => '/privacy'
            ],
            'secrets' => [
                'label' => 'Secrets',
                'description' => 'secrets.yml configuration file',
                'paths' => ['/secrets.yml'],
                'url' => '/secrets.yml'
            ]
        ];
    }

    /**
     * Add or update a user account.
     * If password is null or empty string, existing password hash is preserved.
     * If email, allowedPages, or mustChangePassword are null, existing values are preserved.
     */
    public static function saveUser(
        $username,
        $password = null,
        $displayName = '',
        $email = null,
        $allowedPages = null,
        $mustChangePassword = null
    ) {
        $users = self::getUsers();
        $username = strtolower(trim($username));
        if (empty($username)) {
            return false;
        }

        $existing = $users[$username] ?? null;
        if (!empty($password)) {
            $hash = password_hash($password, PASSWORD_ARGON2ID);
        } elseif ($existing && !empty($existing['password_hash'])) {
            $hash = $existing['password_hash'];
        } else {
            return false;
        }

        $resolvedEmail = $email !== null ? trim((string)$email) : ($existing['email'] ?? '');

        if ($allowedPages !== null) {
            $validKeys = array_keys(self::getRestrictedPages());
            $resolvedPages = array_values(array_unique(array_intersect((array)$allowedPages, $validKeys)));
        } else {
            $resolvedPages = $existing['allowed_pages'] ?? [];
        }

        $resolvedMustChange = $mustChangePassword !== null
            ? (bool)$mustChangePassword
            : (bool)($existing['must_change_password'] ?? false);

        $users[$username] = [
            'username' => $username,
            'display_name' => $displayName ?: ($existing['display_name'] ?? ucfirst($username)),
            'email' => $resolvedEmail,
            'password_hash' => $hash,
            'allowed_pages' => $resolvedPages,
            'must_change_password' => $resolvedMustChange,
            'created_at' => $existing['created_at'] ?? date('c'),
            'updated_at' => date('c')
        ];

        @mkdir(dirname(self::$usersFile), 0775, true);
        file_put_contents(self::$usersFile, json_encode($users, JSON_PRETTY_PRINT));
        @chmod(self::$usersFile, 0660);
        return true;
    }

    /**
     * Generate a readable random temporary password.
     */
    public static function generateTempPassword($length = 12) {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789!@#$%';
        $max = strlen($chars) - 1;
        $pwd = '';
        for ($i = 0; $i < $length; $i++) {
            $pwd .= $chars[random_int(0, $max)];
        }
        return $pwd;
    }

    /**
     * Send welcome email to a newly created user with first-login password setup instructions.
     */
    public static function sendWelcomeEmail($email, $username, $displayName, $tempPassword) {
        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $name = $displayName ?: ucfirst($username);
        $subject = 'Your defaria.com Account Has Been Created';
        $body = "Hello {$name},\n\n"
            . "An account has been created for you on defaria.com.\n\n"
            . "Username: {$username}\n"
            . "Temporary Password: {$tempPassword}\n"
            . "Login URL: https://defaria.com/login.php\n\n"
            . "Important: When you log in for the first time, you will be asked to set your own password. "
            . "You can also change your password at any time from your My Account page (https://defaria.com/account.php).\n\n"
            . "Regards,\n"
            . "Andrew DeFaria\n";

        $headers = "From: Andrew DeFaria <andrew@defaria.com>\r\n"
            . "Reply-To: andrew@defaria.com\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n";

        return @mail($email, $subject, $body, $headers);
    }

    /**
     * Delete a user account.
     */
    public static function deleteUser($username) {
        $users = self::getUsers();
        $username = strtolower(trim($username));
        if (isset($users[$username])) {
            unset($users[$username]);
            file_put_contents(self::$usersFile, json_encode($users, JSON_PRETTY_PRINT));
            return true;
        }
        return false;
    }

    /**
     * Validate user credentials.
     */
    public static function authenticate($username, $password) {
        $users = self::getUsers();
        $username = strtolower(trim($username));
        if (!isset($users[$username])) {
            return false;
        }

        if (password_verify($password, $users[$username]['password_hash'])) {
            return $users[$username];
        }
        return false;
    }

    /**
     * Issue an HMAC-signed authentication cookie.
     */
    public static function setAuthCookie($username, $remember = true) {
        $config = self::getConfig();
        $secret = $config['hmac_secret'] ?? 'fallback_defaria_secret';
        $duration = $remember ? ($config['session_duration'] ?? self::SESSION_DURATION) : 0;
        $expiry = $remember ? (time() + $duration) : 0;
        
        // Payload: username:expiry:random_salt
        $salt = bin2hex(random_bytes(8));
        $expiryStr = (string)$expiry;
        $payload = base64_encode(json_encode([
            'u' => $username,
            'exp' => $expiry,
            'salt' => $salt
        ]));

        $signature = hash_hmac('sha256', $payload, $secret);
        $cookieValue = $payload . '.' . $signature;

        $cookieOptions = [
            'expires' => $expiry,
            'path' => '/',
            'domain' => '',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax'
        ];

        setcookie(self::COOKIE_NAME, $cookieValue, $cookieOptions);
        $_COOKIE[self::COOKIE_NAME] = $cookieValue;
        return true;
    }

    /**
     * Clear the authentication cookie.
     */
    public static function clearAuthCookie() {
        setcookie(self::COOKIE_NAME, '', [
            'expires' => time() - 3600,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        unset($_COOKIE[self::COOKIE_NAME]);
    }

    /**
     * Verify an authentication cookie and return user info or false.
     */
    public static function verifyCookie($cookieValue) {
        if (empty($cookieValue) || strpos($cookieValue, '.') === false) {
            return false;
        }

        list($payload, $signature) = explode('.', $cookieValue, 2);
        $config = self::getConfig();
        $secret = $config['hmac_secret'] ?? '';

        $expectedSig = hash_hmac('sha256', $payload, $secret);
        if (!hash_equals($expectedSig, $signature)) {
            return false;
        }

        $data = json_decode(base64_decode($payload), true);
        if (!$data || !isset($data['u'])) {
            return false;
        }

        // Check expiration (0 means session cookie)
        if (!empty($data['exp']) && $data['exp'] < time()) {
            return false;
        }

        $users = self::getUsers();
        $username = strtolower($data['u']);
        if (isset($users[$username])) {
            return $users[$username];
        }

        return false;
    }

    /**
     * Get currently authenticated user, or null.
     */
    public static function getCurrentUser() {
        $cookie = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!$cookie) {
            return null;
        }
        return self::verifyCookie($cookie) ?: null;
    }

    /**
     * Check if currently authenticated user is an administrator.
     * Only 'andrew' has administrative privileges.
     */
    public static function isAdmin($user = null) {
        if ($user === null) {
            $user = self::getCurrentUser();
        }
        if (!$user) {
            return false;
        }
        $username = is_array($user) ? ($user['username'] ?? '') : (string)$user;
        return strtolower(trim($username)) === 'andrew';
    }

    /**
     * Check if a path is on the public allowlist.
     */
    public static function isPublicPath($uri) {
        // Strip query string and fragments
        $path = parse_url($uri, PHP_URL_PATH);
        if (!$path) {
            $path = '/';
        }

        // Canonical clean path
        $path = '/' . ltrim($path, '/');

        // Check allowlist file
        if (!file_exists(self::$allowlistFile)) {
            // Failsafe: root and login are always public
            return in_array($path, ['/', '/index.php', '/welcome.php', '/login.php']);
        }

        static $allowlist = null;
        if ($allowlist === null) {
            $allowlist = json_decode(file_get_contents(self::$allowlistFile), true) ?: [];
        }

        $lowerPath = strtolower($path);

        // Check explicit private paths first (override)
        if (!empty($allowlist['explicit_private_paths'])) {
            foreach ($allowlist['explicit_private_paths'] as $privatePath) {
                $lowerPrivate = strtolower($privatePath);
                if ($path === $privatePath || $lowerPath === $lowerPrivate ||
                    str_starts_with($path, rtrim($privatePath, '/') . '/') ||
                    str_starts_with($lowerPath, rtrim($lowerPrivate, '/') . '/')) {
                    return false;
                }
            }
        }

        // Check public prefixes (e.g., /css/, /JavaScript/, /Icons/, /auth/, /Media/, /Band/, /tmp/)
        if (!empty($allowlist['public_prefixes'])) {
            foreach ($allowlist['public_prefixes'] as $prefix) {
                if (str_starts_with($path, $prefix) || str_starts_with($lowerPath, strtolower($prefix))) {
                    return true;
                }
            }
        }

        // Check exact public paths
        if (!empty($allowlist['public_exact_paths'])) {
            static $lowerExactMap = null;
            if ($lowerExactMap === null) {
                $lowerExactMap = array_map('strtolower', $allowlist['public_exact_paths']);
            }

            // Check exact, plus trailing slash variation, plus clean URL variations
            if (in_array($path, $allowlist['public_exact_paths'], true) || in_array($lowerPath, $lowerExactMap, true)) {
                return true;
            }
            if (str_ends_with($path, '/') && (in_array(rtrim($path, '/'), $allowlist['public_exact_paths'], true) || in_array(rtrim($lowerPath, '/'), $lowerExactMap, true))) {
                return true;
            }
            if (!str_ends_with($path, '/') && (in_array($path . '/', $allowlist['public_exact_paths'], true) || in_array($lowerPath . '/', $lowerExactMap, true))) {
                return true;
            }
            if (str_ends_with($path, '.php') && (in_array(substr($path, 0, -4), $allowlist['public_exact_paths'], true) || in_array(substr($lowerPath, 0, -4), $lowerExactMap, true))) {
                return true;
            }
            if (!str_contains($path, '.') && (in_array($path . '.php', $allowlist['public_exact_paths'], true) || in_array($lowerPath . '.php', $lowerExactMap, true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize a URI to a canonical clean path.
     */
    public static function normalizePath($uri) {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!$path) {
            $path = '/';
        }
        return '/' . ltrim($path, '/');
    }

    /**
     * Check if a URI matches any pattern in a list (exact, trailing slash, .php, or sub-path).
     */
    public static function pathMatchesAny($uri, array $patterns) {
        $path = self::normalizePath($uri);
        $lowerPath = strtolower($path);

        foreach ($patterns as $pattern) {
            $normPattern = '/' . ltrim($pattern, '/');
            $lowerPattern = strtolower($normPattern);
            $trimmedPattern = rtrim($lowerPattern, '/');

            if ($lowerPath === $lowerPattern || $lowerPath === $trimmedPattern) {
                return true;
            }
            if ($trimmedPattern !== '' && str_starts_with($lowerPath, $trimmedPattern . '/')) {
                return true;
            }
            if (!str_ends_with($lowerPattern, '.php') && $lowerPath === $trimmedPattern . '.php') {
                return true;
            }
            if (str_ends_with($lowerPattern, '.php') && $lowerPath === substr($lowerPattern, 0, -4)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check whether an authenticated user is authorized to access a given URI.
     */
    public static function canUserAccess($user, $uri) {
        if (!$user) {
            return false;
        }

        if (self::isAdmin($user)) {
            return true;
        }

        if (self::isPublicPath($uri)) {
            return true;
        }

        // Any authenticated user can access their own account management page
        if (self::pathMatchesAny($uri, ['/account', '/account.php'])) {
            return true;
        }

        // User administration is strictly for admin ('andrew')
        if (self::pathMatchesAny($uri, ['/users', '/users.php'])) {
            return false;
        }

        $allowedPages = $user['allowed_pages'] ?? [];
        if (!is_array($allowedPages) || empty($allowedPages)) {
            return false;
        }

        $restrictedPages = self::getRestrictedPages();
        foreach ($allowedPages as $pageKey) {
            if (isset($restrictedPages[$pageKey]) && self::pathMatchesAny($uri, $restrictedPages[$pageKey]['paths'])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Detailed access check returning HTTP status (200, 401, or 403) and user info.
     */
    public static function checkAccess($uri, $cookieValue = null) {
        if (self::isPublicPath($uri)) {
            return ['allowed' => true, 'status' => 200, 'user' => null];
        }

        $user = !empty($cookieValue) ? self::verifyCookie($cookieValue) : false;
        if (!$user) {
            return ['allowed' => false, 'status' => 401, 'user' => null];
        }

        if (self::canUserAccess($user, $uri)) {
            return ['allowed' => true, 'status' => 200, 'user' => $user];
        }

        return ['allowed' => false, 'status' => 403, 'user' => $user];
    }

    /**
     * Comprehensive access check for a request.
     * Returns true if access is granted, false if rejected.
     */
    public static function verifyAccess($uri, $cookieValue = null) {
        return self::checkAccess($uri, $cookieValue)['allowed'];
    }
}
