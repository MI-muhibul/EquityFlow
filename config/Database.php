<?php
declare(strict_types=1);

/**
 * EquityFlow - Singleton Database Connection
 *
 * Provides a single shared PDO database connection instance.
 * Enforces strict error modes, disables emulated prepared statements,
 * and sets full UTF-8 (utf8mb4) support for Bangla characters.
 */

class Database {
    // Holds the singleton PDO instance
    private static ?PDO $instance = null;
    private static int $lastUsedAt = 0;

    // Private constructor prevents direct instantiation
    private function __construct() {}

    // Private clone prevents copying the instance
    private function __clone() {}

    // Prevent deserialization
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton Database instance.");
    }

    /**
     * Get the shared PDO connection instance.
     *
     * @return PDO
     * @throws PDOException When connection cannot be established
     */
    public static function getConnection(): PDO {
        if (self::$instance !== null && (time() - self::$lastUsedAt) >= 10) {
            try {
                self::$instance->query('SELECT 1');
            } catch (PDOException $e) {
                error_log('EquityFlow DB reconnect after idle timeout: ' . $e->getMessage());
                self::$instance = null;
            }
        }

        if (self::$instance === null) {
            // Load .env + constants (env.php guards against double-loading)
            // constants.php also loads config/config.php as legacy fallback
            require_once __DIR__ . '/constants.php';

            // Read database constants (set by constants.php from .env)
            $host    = defined('DB_HOST')    ? DB_HOST    : 'localhost';
            $port    = defined('DB_PORT')    ? DB_PORT    : '3306';
            $dbname  = defined('DB_NAME')    ? DB_NAME    : 'equityflow';
            $user    = defined('DB_USER')    ? DB_USER    : 'root';
            $pass    = defined('DB_PASS')    ? DB_PASS    : '';
            $charset = defined('DB_CHARSET') ? DB_CHARSET : 'utf8mb4';

            // DSN with host, port, database name, and utf8mb4 charset
            $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}";

            // PDO driver options
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw exceptions on errors
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // Return rows as associative arrays
                PDO::ATTR_EMULATE_PREPARES   => (defined('DB_SSL') && DB_SSL === true),
                PDO::ATTR_TIMEOUT            => 5,
            ];
            if (PHP_SAPI !== 'cli') {
                $options[PDO::ATTR_PERSISTENT] = true;
            }
            $initCmdConst = defined('PDO::MYSQL_ATTR_INIT_COMMAND') ? PDO::MYSQL_ATTR_INIT_COMMAND : null;
            if ($initCmdConst !== null) {
                $options[$initCmdConst] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+06:00'";
            }

            // Enable TLS/SSL for remote cloud MySQL (e.g. TiDB Cloud, Aiven, RDS)
            if (defined('DB_SSL') && DB_SSL === true && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $caCandidates = [];
                if (defined('DB_SSL_CA') && DB_SSL_CA !== '') {
                    $caCandidates[] = DB_SSL_CA;
                }
                if (function_exists('openssl_get_cert_locations')) {
                    $certLocs = openssl_get_cert_locations();
                    if (!empty($certLocs['default_cert_file'])) {
                        $caCandidates[] = $certLocs['default_cert_file'];
                    }
                }
                $caCandidates[] = '/etc/ssl/certs/ca-certificates.crt';
                $caCandidates[] = '/etc/ssl/certs/ca-bundle.crt';
                $caCandidates[] = '/etc/pki/tls/certs/ca-bundle.crt';
                $caCandidates[] = '/etc/ssl/cert.pem';
                foreach (['curl.cainfo', 'openssl.cafile'] as $iniKey) {
                    $iniVal = ini_get($iniKey);
                    if (is_string($iniVal) && trim($iniVal) !== '') {
                        $caCandidates[] = trim($iniVal);
                    }
                }
                $caCandidates[] = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'cacert.pem';
                $caCandidates[] = 'C:/xampp/apache/bin/curl-ca-bundle.crt';
                $caCandidates[] = 'C:/xampp/php/extras/ssl/cacert.pem';

                $caPath = '';
                foreach ($caCandidates as $candidate) {
                    if (is_file($candidate) && is_readable($candidate)) {
                        $caPath = $candidate;
                        break;
                    }
                }

                if ($caPath !== '') {
                    $options[PDO::MYSQL_ATTR_SSL_CA] = $caPath;
                    if (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
                    }
                } else {
                    error_log('EquityFlow DB TLS error: DB_SSL is enabled but no readable CA certificate bundle was found. Set DB_SSL_CA.');
                    throw new RuntimeException('Database TLS verification failed: no readable CA certificate bundle found.');
                }
            }

            // Establish connection (auto-create cloud database if 1049 Unknown database)
            try {
                self::$instance = new PDO($dsn, $user, $pass, $options);
            } catch (PDOException $e) {
                $isUnknownDb = str_contains($e->getMessage(), '1049') || str_contains(strtolower($e->getMessage()), 'unknown database');
                if ($isUnknownDb && defined('DB_SSL') && DB_SSL === true && preg_match('/^[a-zA-Z0-9_]+$/', $dbname)) {
                    $bootstrapDsn = "mysql:host={$host};port={$port};charset={$charset}";
                    $tmpPdo = new PDO($bootstrapDsn, $user, $pass, $options);
                    $tmpPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                    $tmpPdo = null;
                    self::$instance = new PDO($dsn, $user, $pass, $options);
                } else {
                    throw $e;
                }
            }
            if ($initCmdConst === null) {
                self::$instance->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci, time_zone = '+06:00'");
            }

            if (defined('DB_SSL') && DB_SSL === true) {
                self::ensureSchema(self::$instance);
            }
        }

        self::$lastUsedAt = time();
        return self::$instance;
    }

    /**
     * Lightweight connectivity check for /health endpoint.
     */
    public static function ping(): bool {
        try {
            $pdo = self::getConnection();
            $pdo->query('SELECT 1');
            return true;
        } catch (Throwable $e) {
            error_log('EquityFlow DB health ping failed: ' . $e->getMessage());
            self::$instance = null;
            return false;
        }
    }

    /**
     * Auto-create database tables on an empty remote/cloud MySQL instance (e.g. TiDB Cloud).
     */
    private static function ensureSchema(PDO $pdo): void {
        $marker = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'equityflow_schema_v1.ok';
        if (is_file($marker)) {
            return;
        }

        $exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
        if (!$exists) {
            self::execSqlFile($pdo, dirname(__DIR__) . '/database/schema.sql', true);
            error_log('EquityFlow schema bootstrap: completed');
        }

        // Apply incremental migrations if newer columns (e.g. transactions.payment_method) are missing
        $hasPaymentMethod = $pdo->query("SHOW COLUMNS FROM `transactions` LIKE 'payment_method'")->fetchColumn();
        if (!$hasPaymentMethod) {
            $migrations = glob(dirname(__DIR__) . '/database/migrations/*.sql') ?: [];
            sort($migrations);
            foreach ($migrations as $migFile) {
                self::execSqlFile($pdo, $migFile, false);
            }
            error_log('EquityFlow schema migrations: completed');
        }

        @file_put_contents($marker, (string)time());
    }

    /**
     * Execute statements from a .sql file safely, ignoring duplicate column/index/table errors.
     */
    private static function execSqlFile(PDO $pdo, string $filePath, bool $skipDrops): void {
        if (!is_file($filePath) || !is_readable($filePath)) {
            error_log("EquityFlow SQL bootstrap: {$filePath} not found or unreadable");
            return;
        }

        $sql = file_get_contents($filePath);
        if ($sql === false) {
            error_log("EquityFlow SQL bootstrap: failed to read {$filePath}");
            return;
        }

        $lines = preg_split('/\r?\n/', $sql);
        $cleanLines = [];
        foreach ($lines as $line) {
            if (preg_match('/^\s*--/', $line)) {
                continue;
            }
            $cleanLines[] = $line;
        }
        $cleanSql = implode("\n", $cleanLines);

        $statements = preg_split('/;\s*(\r?\n|$)/', $cleanSql);
        if (!is_array($statements)) {
            return;
        }

        foreach ($statements as $stmt) {
            $stmt = trim($stmt);
            if ($stmt === '') {
                continue;
            }
            if ($skipDrops && preg_match('/^DROP\s+TABLE\b/i', $stmt)) {
                continue;
            }
            $stmt = preg_replace('/^CREATE\s+TABLE\s+(?!IF\s+NOT\s+EXISTS\b)/i', 'CREATE TABLE IF NOT EXISTS ', $stmt);
            try {
                $pdo->exec($stmt);
            } catch (PDOException $e) {
                $msg = $e->getMessage();
                if (!str_contains($msg, '1060') && !str_contains($msg, '1061') && !str_contains($msg, '1050')) {
                    error_log('EquityFlow SQL bootstrap (' . basename($filePath) . '): ' . $msg);
                }
            }
        }
    }

    /**
     * Reset the active connection (useful in testing or error recovery).
     */
    public static function resetConnection(): void {
        self::$instance = null;
    }
}
