<?php
/**
 * Anti-phishing module
 * Uses OpenPhish community feed (free, no API key required)
 * and optional Google Safe Browsing API.
 */
if (!defined('SHORTLINK_APP')) {
    http_response_code(403);
    exit('Direct access not allowed.');
}

define('PHISHING_FEED_URL',    'https://openphish.com/feed.txt');
define('PHISHING_DATA_DIR',    __DIR__ . '/../data/');
define('PHISHING_FEED_FILE',   PHISHING_DATA_DIR . 'phishing_feed.txt');
define('PHISHING_DOMAIN_FILE', PHISHING_DATA_DIR . 'phishing_domains.txt');
define('PHISHING_FEED_TTL',    21600); // 6 hours

/**
 * Main entry point: returns true if the URL is suspected phishing.
 */
function isPhishingUrl(string $url, PDO $pdo): bool {
    if (!isValidUrl($url)) {
        return false;
    }

    // Check DB cache first (24-hour TTL)
    $urlHash = hash('sha256', strtolower($url));
    $stmt = $pdo->prepare(
        'SELECT is_phishing FROM phishing_cache WHERE url_hash = ?
         AND checked_at > DATE_SUB(NOW(), INTERVAL 24 HOUR)'
    );
    $stmt->execute([$urlHash]);
    $cached = $stmt->fetch();
    if ($cached !== false) {
        return (bool)$cached['is_phishing'];
    }

    $isPhishing = false;

    // 1. Heuristic checks
    if (!$isPhishing) {
        $isPhishing = heuristicPhishingCheck($url);
    }

    // 2. OpenPhish domain check
    if (!$isPhishing && getSetting($pdo, 'openphish_enabled', '1') === '1') {
        $isPhishing = checkOpenPhishDomains($url, $pdo);
    }

    // 3. Google Safe Browsing (optional)
    if (!$isPhishing && defined('SAFE_BROWSING_API_KEY') && SAFE_BROWSING_API_KEY !== '') {
        $isPhishing = checkGoogleSafeBrowsing($url);
    }

    // Cache result
    $stmt = $pdo->prepare(
        'INSERT INTO phishing_cache (url_hash, url, is_phishing, checked_at)
         VALUES (?, ?, ?, NOW())
         ON DUPLICATE KEY UPDATE is_phishing = VALUES(is_phishing), checked_at = NOW()'
    );
    $stmt->execute([$urlHash, $url, $isPhishing ? 1 : 0]);

    return $isPhishing;
}

/**
 * Heuristic checks for obviously suspicious URLs.
 */
function heuristicPhishingCheck(string $url): bool {
    $lower = strtolower($url);
    $host  = strtolower(parse_url($url, PHP_URL_HOST) ?? '');

    // Block bare IP addresses (common phishing vector)
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        return true;
    }

    // Suspicious patterns in URL
    $patterns = [
        '/paypal\.[a-z]{0,20}login/i',
        '/bank.*secure.*login/i',
        '/apple.*id.*verify/i',
        '/microsoft.*account.*verify/i',
        '/amazon.*signin.*secure/i',
        '/verify.*account.*secure/i',
        '/account.*suspended.*click/i',
        '/secure.*update.*password/i',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $lower)) {
            return true;
        }
    }

    // Extremely long hostnames are suspicious
    if (strlen($host) > 100) {
        return true;
    }

    // Too many hyphens in hostname
    if (substr_count($host, '-') > 5) {
        return true;
    }

    return false;
}

/**
 * Check URL domain against the cached OpenPhish domain list.
 */
function checkOpenPhishDomains(string $url, PDO $pdo): bool {
    // Refresh feed if stale
    refreshOpenPhishFeed($pdo);

    if (!file_exists(PHISHING_DOMAIN_FILE)) {
        return false;
    }

    $host    = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
    $domains = file(PHISHING_DOMAIN_FILE, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!$domains) {
        return false;
    }

    foreach ($domains as $phishDomain) {
        $phishDomain = trim(strtolower($phishDomain));
        if ($phishDomain && ($host === $phishDomain || str_ends_with($host, '.' . $phishDomain))) {
            return true;
        }
    }
    return false;
}

/**
 * Download/refresh the OpenPhish feed if it is older than PHISHING_FEED_TTL seconds.
 */
function refreshOpenPhishFeed(PDO $pdo): void {
    $lastUpdate = getSetting($pdo, 'openphish_last_update', '0');
    if ((time() - (int)$lastUpdate) < PHISHING_FEED_TTL) {
        return;
    }

    // Ensure data directory exists
    if (!is_dir(PHISHING_DATA_DIR)) {
        @mkdir(PHISHING_DATA_DIR, 0755, true);
        // Protect directory from web access
        @file_put_contents(PHISHING_DATA_DIR . '.htaccess', "Deny from all\n");
    }

    $context = stream_context_create([
        'http' => [
            'timeout'    => 15,
            'user_agent' => 'ShortLink/1.0 (phishing-check)',
            'method'     => 'GET',
        ],
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => true,
        ],
    ]);

    $feed = @file_get_contents(PHISHING_FEED_URL, false, $context);
    if ($feed === false || strlen($feed) < 100) {
        // Feed unavailable — just update timestamp to avoid hammering
        setSetting($pdo, 'openphish_last_update', (string)time());
        return;
    }

    // Save raw feed
    file_put_contents(PHISHING_FEED_FILE, $feed);

    // Extract unique domains
    $urls    = explode("\n", $feed);
    $domains = [];
    foreach ($urls as $feedUrl) {
        $feedUrl = trim($feedUrl);
        if ($feedUrl && filter_var($feedUrl, FILTER_VALIDATE_URL)) {
            $d = strtolower(parse_url($feedUrl, PHP_URL_HOST) ?? '');
            if ($d) {
                $domains[$d] = true;
            }
        }
    }

    file_put_contents(PHISHING_DOMAIN_FILE, implode("\n", array_keys($domains)));
    setSetting($pdo, 'openphish_last_update', (string)time());
}

/**
 * Check URL against Google Safe Browsing API v4.
 */
function checkGoogleSafeBrowsing(string $url): bool {
    $apiKey  = SAFE_BROWSING_API_KEY;
    $apiUrl  = 'https://safebrowsing.googleapis.com/v4/threatMatches:find?key=' . urlencode($apiKey);
    $payload = json_encode([
        'client'     => ['clientId' => 'shortlink', 'clientVersion' => '1.0'],
        'threatInfo' => [
            'threatTypes'      => ['MALWARE', 'SOCIAL_ENGINEERING', 'UNWANTED_SOFTWARE', 'POTENTIALLY_HARMFUL_APPLICATION'],
            'platformTypes'    => ['ANY_PLATFORM'],
            'threatEntryTypes' => ['URL'],
            'threatEntries'    => [['url' => $url]],
        ],
    ]);

    $context = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/json\r\n",
            'content' => $payload,
            'timeout' => 5,
        ],
    ]);

    $response = @file_get_contents($apiUrl, false, $context);
    if ($response === false) {
        return false;
    }

    $data = json_decode($response, true);
    return !empty($data['matches']);
}
