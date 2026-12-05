<?php
declare(strict_types=1);

/**
 * config/constants.php
 * -----------------------------------------------------------------------------
 * EquityFlow — System Constants
 *
 * Loads the .env file first (via config/env.php), then defines PHP constants
 * from the environment values.  config/config.php is still supported as a
 * fallback for existing local installs.
 *
 * Priority (highest wins):
 *   1. Already-defined PHP constants (guard with !defined)
 *   2. .env file (loaded by env.php → putenv / $_ENV)
 *   3. config/config.php hardcoded values
 *   4. Built-in defaults below
 * -----------------------------------------------------------------------------
 */

// 1. Load .env into $_ENV / putenv() — real environment variables win over .env
require_once __DIR__ . '/env.php';

// 2. Define constants from real env / .env FIRST (so they take priority over config.php)
$envMap = [
    'APP_NAME'             => getenv('APP_NAME'),
    'APP_ENV'              => getenv('APP_ENV'),
    'APP_URL'              => getenv('APP_URL') ?: getenv('BASE_URL'),
    'DB_HOST'              => getenv('DB_HOST'),
    'DB_PORT'              => getenv('DB_PORT'),
    'DB_NAME'              => getenv('DB_NAME'),
    'DB_USER'              => getenv('DB_USER'),
    'DB_PASS'              => getenv('DB_PASS'),
    'DB_CHARSET'           => getenv('DB_CHARSET'),
    'DB_SSL'               => getenv('DB_SSL'),
    'DB_SSL_CA'            => getenv('DB_SSL_CA'),
    'SESSION_TIMEOUT'      => getenv('SESSION_TIMEOUT'),
    'MAX_FAILED_ATTEMPTS'  => getenv('MAX_FAILED_ATTEMPTS'),
    'LOCKOUT_TIME'         => getenv('LOCKOUT_TIME'),
    'GOOGLE_CLIENT_ID'     => getenv('GOOGLE_CLIENT_ID'),
    'GOOGLE_CLIENT_SECRET' => getenv('GOOGLE_CLIENT_SECRET'),
    'GOOGLE_REDIRECT_URI'  => getenv('GOOGLE_REDIRECT_URI'),
];

foreach ($envMap as $k => $v) {
    $v = is_string($v) ? trim($v) : $v;
    if (!defined($k) && $v !== false && $v !== '') {
        if (in_array($k, ['SESSION_TIMEOUT', 'MAX_FAILED_ATTEMPTS', 'LOCKOUT_TIME'], true)) {
            define($k, (int)$v);
        } elseif ($k === 'DB_SSL') {
            define($k, filter_var($v, FILTER_VALIDATE_BOOLEAN));
        } else {
            define($k, $v);
        }
    }
}

// 3. Load config/config.php only as fallback for keys still unset
if (file_exists(__DIR__ . '/config.php')) {
    require_once __DIR__ . '/config.php';
}

// 3b. Support TiDB Cloud (TIDB_*) and standard DATABASE_URL / MYSQL_URL (mysql://...)
if (!defined('DB_HOST')) {
    $tidbHost = trim((string)(getenv('TIDB_HOST') ?: ''));
    if ($tidbHost !== '') {
        define('DB_HOST', $tidbHost);
        if (!defined('DB_PORT')) {
            define('DB_PORT', trim((string)(getenv('TIDB_PORT') ?: '4000')));
        }
        if (!defined('DB_NAME')) {
            define('DB_NAME', trim((string)(getenv('TIDB_DATABASE') ?: 'test')));
        }
        if (!defined('DB_USER')) {
            define('DB_USER', trim((string)(getenv('TIDB_USER') ?: '')));
        }
        if (!defined('DB_PASS')) {
            define('DB_PASS', (string)(getenv('TIDB_PASSWORD') ?: ''));
        }
        if (!defined('DB_SSL')) {
            define('DB_SSL', true);
        }
    } else {
        $dbUrl = trim((string)(getenv('DATABASE_URL') ?: getenv('MYSQL_URL') ?: ''));
        if ($dbUrl !== '' && preg_match('#^mysql://#i', $dbUrl)) {
            $parsed = parse_url($dbUrl);
            if (is_array($parsed) && !empty($parsed['host'])) {
                define('DB_HOST', $parsed['host']);
                if (!defined('DB_PORT') && !empty($parsed['port'])) {
                    define('DB_PORT', (string)$parsed['port']);
                }
                if (!defined('DB_NAME') && !empty($parsed['path'])) {
                    $dbPath = ltrim((string)$parsed['path'], '/');
                    if ($dbPath !== '') {
                        define('DB_NAME', $dbPath);
                    }
                }
                if (!defined('DB_USER') && isset($parsed['user'])) {
                    define('DB_USER', urldecode((string)$parsed['user']));
                }
                if (!defined('DB_PASS') && isset($parsed['pass'])) {
                    define('DB_PASS', urldecode((string)$parsed['pass']));
                }
            }
        }
    }
}

// ─── Application Identity ────────────────────────────────────────────────────
if (!defined('APP_NAME')) {
    define('APP_NAME', 'EquityFlow');
}
if (!defined('APP_TAGLINE')) {
    define('APP_TAGLINE', 'Where Financial Records Flow with Accuracy');
}
if (!defined('APP_ENV')) {
    define('APP_ENV', 'local');
}
if (!defined('APP_URL')) {
    $renderUrl = trim((string)(getenv('RENDER_EXTERNAL_URL') ?: ''));
    if ($renderUrl !== '') {
        define('APP_URL', rtrim($renderUrl, '/'));
    } else {
        define('APP_URL', 'http://localhost:8000');
    }
}

// ─── Currency & Formatting ────────────────────────────────────────────────────
if (!defined('APP_CURRENCY')) {
    define('APP_CURRENCY', '৳');
}

// ─── Database Credentials ─────────────────────────────────────────────────────
if (APP_ENV === 'production' && (!defined('DB_HOST') || !defined('DB_NAME') || !defined('DB_USER'))) {
    error_log('EquityFlow startup configuration error: missing required database environment variables (DB_HOST, DB_NAME, DB_USER).');
}
if (!defined('DB_HOST')) {
    define('DB_HOST', 'localhost');
}
if (!defined('DB_PORT')) {
    define('DB_PORT', '3306');
}
if (!defined('DB_NAME')) {
    define('DB_NAME', 'equityflow');
}
if (!defined('DB_USER')) {
    define('DB_USER', 'root');
}
if (!defined('DB_PASS')) {
    define('DB_PASS', '');
}
if (!defined('DB_CHARSET')) {
    define('DB_CHARSET', 'utf8mb4');
}
if (!defined('DB_SSL')) {
    define('DB_SSL', !in_array(strtolower((string)DB_HOST), ['localhost', '127.0.0.1', '::1'], true));
}
if (!defined('DB_SSL_CA')) {
    define('DB_SSL_CA', '');
}

// ─── Security & Session Lifecycle ─────────────────────────────────────────────
if (!defined('SESSION_TIMEOUT')) {
    define('SESSION_TIMEOUT', 1800);
}
if (!defined('MAX_FAILED_ATTEMPTS')) {
    define('MAX_FAILED_ATTEMPTS', 5);
}
if (!defined('LOCKOUT_TIME')) {
    define('LOCKOUT_TIME', 900);
}

// ─── Google OAuth 2.0 Credentials ─────────────────────────────────────────────
// Built from APP_URL in .env (never from the Host header).
if (!defined('GOOGLE_CLIENT_ID')) {
    define('GOOGLE_CLIENT_ID', '');
}
if (!defined('GOOGLE_CLIENT_SECRET')) {
    define('GOOGLE_CLIENT_SECRET', '');
}
if (!defined('GOOGLE_REDIRECT_URI')) {
    define('GOOGLE_REDIRECT_URI', rtrim((string)APP_URL, '/') . '/index.php?page=google-callback');
}

// ─── Application Timezone ─────────────────────────────────────────────────────
if (!defined('APP_TIMEZONE')) {
    define('APP_TIMEZONE', 'Asia/Dhaka');
}
date_default_timezone_set((string)APP_TIMEZONE);
