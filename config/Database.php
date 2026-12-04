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
                PDO::ATTR_EMULATE_PREPARES   => false,                  // Native prepared statements only
            ];

            // Enable TLS/SSL for remote cloud MySQL (e.g. TiDB Cloud, Aiven, RDS)
            if (defined('DB_SSL') && DB_SSL === true && defined('PDO::MYSQL_ATTR_SSL_CA')) {
                $caCandidates = [];
                if (defined('DB_SSL_CA') && DB_SSL_CA !== '') {
                    $caCandidates[] = DB_SSL_CA;
                }
                $caCandidates[] = '/etc/ssl/certs/ca-certificates.crt';
                $caCandidates[] = '/etc/pki/tls/certs/ca-bundle.crt';
                $caCandidates[] = '/etc/ssl/cert.pem';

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
                } elseif (defined('PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT')) {
                    $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
                }
            }

            // Establish connection
            self::$instance = new PDO($dsn, $user, $pass, $options);
            self::$instance->exec("SET time_zone = '+06:00'");
        }

        return self::$instance;
    }

    /**
     * Reset the active connection (useful in testing or error recovery).
     */
    public static function resetConnection(): void {
        self::$instance = null;
    }
}
