<?php
declare(strict_types=1);

/**
 * models/User.php
 * -----------------------------------------------------------------------------
 * Shop Owner (User) Model.
 * Handles user authentication, registration, password hashing/verification,
 * PIN management, failed attempt tracking, and automatic account lockout.
 *
 * Rules:
 *  - 100% PDO prepared statements.
 *  - Multi-tenant shop owner account support.
 *  - Supports local email+password and Google OAuth accounts.
 *  - Rejects login if password_hash is NULL (e.g. Google-only accounts).
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../config/constants.php';

class User {

    /**
     * Fixed dummy bcrypt hash used when verifying unknown emails or Google-only
     * accounts so password_verify() timing does not leak account existence.
     */
    private const DUMMY_BCRYPT_HASH = '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG';

    /**
     * Resolve normalized client IP address for login attempt rate limiting.
     */
    private static function clientIp(): string {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
        return $ip !== '' ? substr($ip, 0, 45) : '0.0.0.0';
    }

    /**
     * Find a user account by email address (case-insensitive, trimmed).
     *
     * @param string $email
     * @return array<string, mixed>|null User record or null if not found
     */
    public static function findByEmail(string $email): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(email) = LOWER(:email) LIMIT 1');
        $stmt->execute(['email' => trim($email)]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /**
     * Look up a user account by primary key ID.
     *
     * @param int $userId Primary user ID
     * @return array<string, mixed>|null User record without sensitive hash, or null
     */
    public static function findById(int $userId): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT user_id, name, email, google_id, avatar_url, auth_provider, shop_name, failed_attempts, locked, created_at, last_login FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /**
     * Look up a user account by unique Google OAuth ID (sub).
     *
     * @param string $googleId
     * @return array<string, mixed>|null User record or null if not found
     */
    public static function findByGoogleId(string $googleId): ?array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM users WHERE google_id = :google_id LIMIT 1');
        $stmt->execute(['google_id' => trim($googleId)]);
        $user = $stmt->fetch();
        return $user ?: null;
    }

    /**
     * Link a Google OAuth account to an existing user matched by email.
     * Sets auth_provider to 'both', records google_id, and updates avatar if missing.
     *
     * @param int $userId
     * @param string $googleId
     * @param string|null $avatarUrl
     * @return bool
     */
    public static function linkGoogleAccount(int $userId, string $googleId, ?string $avatarUrl = null, bool $clearPassword = false): bool {
        $pdo = Database::getConnection();
        if ($clearPassword) {
            $stmt = $pdo->prepare('
                UPDATE users
                SET google_id = :google_id,
                    password_hash = NULL,
                    auth_provider = "google",
                    avatar_url = COALESCE(avatar_url, :avatar_url),
                    last_login = NOW()
                WHERE user_id = :id
            ');
        } else {
            $stmt = $pdo->prepare('
                UPDATE users
                SET google_id = :google_id,
                    auth_provider = CASE WHEN auth_provider = "local" THEN "both" ELSE auth_provider END,
                    avatar_url = COALESCE(avatar_url, :avatar_url),
                    last_login = NOW()
                WHERE user_id = :id
            ');
        }
        return $stmt->execute([
            'google_id'  => trim($googleId),
            'avatar_url' => $avatarUrl,
            'id'         => $userId,
        ]);
    }

    /**
     * Create a new shop owner account from Google OAuth 2.0 profile.
     * password_hash is NULL, auth_provider is 'google'. No extra email verification step.
     *
     * @param array{
     *     name: string,
     *     email: string,
     *     google_id: string,
     *     avatar_url?: string|null,
     *     shop_name?: string|null
     * } $data
     * @return int Newly created user_id
     */
    public static function createFromGoogle(array $data): int {
        $pdo = Database::getConnection();

        $name      = trim((string)($data['name'] ?? 'Shop Owner'));
        $email     = strtolower(trim((string)$data['email']));
        $googleId  = trim((string)$data['google_id']);
        $avatarUrl = !empty($data['avatar_url']) ? trim((string)$data['avatar_url']) : null;
        $shopName  = !empty($data['shop_name']) ? trim((string)$data['shop_name']) : ($name . ' স্টোর');

        $stmt = $pdo->prepare('
            INSERT INTO users (
                name, email, password_hash, google_id, avatar_url,
                auth_provider, pin_hash, shop_name, failed_attempts, locked, created_at, last_login
            ) VALUES (
                :name, :email, NULL, :google_id, :avatar_url,
                "google", NULL, :shop_name, 0, 0, NOW(), NOW()
            )
        ');

        $stmt->execute([
            'name'       => $name,
            'email'      => $email,
            'google_id'  => $googleId,
            'avatar_url' => $avatarUrl,
            'shop_name'  => $shopName,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Touch last_login timestamp on successful login.
     *
     * @param int $userId
     * @return void
     */
    public static function touchLastLogin(int $userId): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
    }

    /**
     * Create a new shop owner user account.
     * Generates secure bcrypt password_hash and optional pin_hash.
     *
     * @param array{
     *     name: string,
     *     email: string,
     *     password: string,
     *     shop_name: string,
     *     pin?: string|null,
     *     auth_provider?: string
     * } $data
     * @return int Newly created user_id
     */
    public static function create(array $data): int {
        $pdo = Database::getConnection();

        $name         = trim((string)$data['name']);
        $email        = strtolower(trim((string)$data['email']));
        $passwordHash = password_hash((string)$data['password'], PASSWORD_DEFAULT);
        $shopName     = trim((string)$data['shop_name']);
        $authProvider = isset($data['auth_provider']) && in_array($data['auth_provider'], ['local', 'google', 'both'], true)
            ? $data['auth_provider']
            : 'local';

        $stmt = $pdo->prepare('
            INSERT INTO users (
                name, email, password_hash, google_id, avatar_url,
                auth_provider, pin_hash, shop_name, failed_attempts, locked, created_at
            ) VALUES (
                :name, :email, :password_hash, NULL, NULL,
                :auth_provider, NULL, :shop_name, 0, 0, NOW()
            )
        ');

        $stmt->execute([
            'name'          => $name,
            'email'         => $email,
            'password_hash' => $passwordHash,
            'auth_provider' => $authProvider,
            'shop_name'     => $shopName,
        ]);

        return (int)$pdo->lastInsertId();
    }

    /**
     * Verify login credentials against email and password.
     * Rejects if:
     *   1. Account does not exist.
     *   2. password_hash is NULL (crucial: Google-only accounts cannot log in via password).
     *   3. Account is currently locked (failed_attempts >= threshold).
     *   4. password_verify() fails.
     *
     * On success:
     *   - Resets failed_attempts to 0.
     *   - Updates last_login to current timestamp.
     *
     * @param string $email
     * @param string $password
     * @return array<string, mixed>|null Authenticated user array or null
     */
    public static function verifyLogin(string $email, string $password, ?string $ip = null): ?array {
        $normEmail = strtolower(trim($email));
        $clientIp  = $ip ?? self::clientIp();

        // 1. Reject if currently within temporary lockout window (resets expired locks)
        if (self::isLocked($normEmail, $clientIp)) {
            return null;
        }

        $user = self::findByEmail($normEmail);

        // 2. Run dummy password_verify() for unknown or passwordless accounts to equalize timing
        if (!$user || empty($user['password_hash'])) {
            password_verify($password, self::DUMMY_BCRYPT_HASH);
            return null;
        }

        // 3. Verify password against stored hash
        if (!password_verify($password, (string)$user['password_hash'])) {
            return null;
        }

        // 4. Success: update last_login and reset failed_attempts / lockout state
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET last_login = NOW(), failed_attempts = 0, locked = 0, locked_until = NULL WHERE user_id = :id');
        $stmt->execute(['id' => (int)$user['user_id']]);

        $clearAttempts = $pdo->prepare('DELETE FROM login_attempts WHERE email = :email AND ip = :ip');
        $clearAttempts->execute(['email' => $normEmail, 'ip' => $clientIp]);

        return $user;
    }

    /**
     * Set or update the user's security PIN.
     * If $pin is empty string, clears the PIN (sets pin_hash to NULL).
     *
     * @param int $userId
     * @param string $pin 4 to 6 digit string, or empty to clear
     * @return bool
     */
    public static function setPin(int $userId, string $pin): bool {
        $pdo = Database::getConnection();
        $pinClean = trim($pin);
        $pinHash  = $pinClean !== '' ? password_hash($pinClean, PASSWORD_DEFAULT) : null;

        $stmt = $pdo->prepare('UPDATE users SET pin_hash = :pin_hash WHERE user_id = :id');
        return $stmt->execute([
            'pin_hash' => $pinHash,
            'id'       => $userId,
        ]);
    }

    /**
     * Verify a submitted PIN against user's stored pin_hash.
     *
     * @param int $userId
     * @param string $pin
     * @return bool
     */
    public static function verifyPin(int $userId, string $pin): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT pin_hash FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();

        if (!$hash) {
            return false;
        }
        return password_verify(trim($pin), (string)$hash);
    }

    /**
     * Check if an email+IP or user account is currently in a temporary lockout window.
     * Automatically resets expired lockouts (when locked_until <= NOW()).
     *
     * @param string $email
     * @param string|null $ip
     * @return bool
     */
    public static function isLocked(string $email, ?string $ip = null): bool {
        $pdo       = Database::getConnection();
        $normEmail = strtolower(trim($email));
        $clientIp  = $ip ?? self::clientIp();

        // 1. Check (lower(email), ip) lockout in login_attempts
        $stmtAtt = $pdo->prepare('
            SELECT locked_until, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_active
            FROM login_attempts
            WHERE email = :email AND ip = :ip
            LIMIT 1
        ');
        $stmtAtt->execute(['email' => $normEmail, 'ip' => $clientIp]);
        $att = $stmtAtt->fetch();

        if ($att) {
            if (!empty($att['is_active'])) {
                return true;
            }
            if ($att['locked_until'] !== null) {
                $resetAtt = $pdo->prepare('UPDATE login_attempts SET failed_attempts = 0, locked_until = NULL WHERE email = :email AND ip = :ip');
                $resetAtt->execute(['email' => $normEmail, 'ip' => $clientIp]);
            }
        }

        // 2. Check user-level locked_until (never permanent locked flag)
        $stmtUser = $pdo->prepare('
            SELECT user_id, locked_until, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_active
            FROM users
            WHERE LOWER(email) = :email
            LIMIT 1
        ');
        $stmtUser->execute(['email' => $normEmail]);
        $user = $stmtUser->fetch();

        if ($user) {
            if (!empty($user['is_active'])) {
                return true;
            }
            if ($user['locked_until'] !== null) {
                $resetUser = $pdo->prepare('UPDATE users SET failed_attempts = 0, locked = 0, locked_until = NULL WHERE user_id = :id');
                $resetUser->execute(['id' => (int)$user['user_id']]);
            }
        }

        return false;
    }

    /**
     * Record a failed login attempt keyed by (lower(email), ip) so both known
     * and unknown emails share identical attempt counters and lockout timing.
     *
     * @param string $email
     * @param string|null $ip
     * @return array{exists: bool, locked: bool, failed_attempts: int, remaining: int}
     */
    public static function recordFailedAttempt(string $email, ?string $ip = null): array {
        $pdo            = Database::getConnection();
        $normEmail      = strtolower(trim($email));
        $clientIp       = $ip ?? self::clientIp();
        $maxAttempts    = defined('MAX_FAILED_ATTEMPTS') ? (int)MAX_FAILED_ATTEMPTS : 5;
        $lockoutSeconds = defined('LOCKOUT_TIME') ? (int)LOCKOUT_TIME : 900;

        // 1. Read current attempt row for (lower(email), ip)
        $stmtAtt = $pdo->prepare('
            SELECT failed_attempts, locked_until, (locked_until IS NOT NULL AND locked_until <= NOW()) AS expired
            FROM login_attempts
            WHERE email = :email AND ip = :ip
            LIMIT 1
        ');
        $stmtAtt->execute(['email' => $normEmail, 'ip' => $clientIp]);
        $att = $stmtAtt->fetch();

        $prevAttempts = ($att && empty($att['expired'])) ? (int)$att['failed_attempts'] : 0;
        $newAttempts  = $prevAttempts + 1;
        $isNowLocked  = $newAttempts >= $maxAttempts;

        $upsert = $pdo->prepare("
            INSERT INTO login_attempts (email, ip, failed_attempts, locked_until, updated_at)
            VALUES (:email, :ip, :attempts, " . ($isNowLocked ? "DATE_ADD(NOW(), INTERVAL {$lockoutSeconds} SECOND)" : "NULL") . ", NOW())
            ON DUPLICATE KEY UPDATE
                failed_attempts = VALUES(failed_attempts),
                locked_until    = VALUES(locked_until),
                updated_at      = NOW()
        ");
        $upsert->execute([
            'email'    => $normEmail,
            'ip'       => $clientIp,
            'attempts' => $newAttempts,
        ]);

        // 2. Mirror temporary lockout on users row if account exists
        $user = self::findByEmail($normEmail);
        if ($user) {
            $userPrev = (int)$user['failed_attempts'];
            if (!empty($user['locked_until']) && strtotime((string)$user['locked_until']) <= time()) {
                $userPrev = 0;
            }
            $userAttempts = $userPrev + 1;
            $userLocked   = $userAttempts >= $maxAttempts;

            $stmtUpd = $pdo->prepare("
                UPDATE users
                SET failed_attempts = :attempts,
                    locked = 0,
                    locked_until = " . ($userLocked ? "DATE_ADD(NOW(), INTERVAL {$lockoutSeconds} SECOND)" : "NULL") . "
                WHERE user_id = :id
            ");
            $stmtUpd->execute([
                'attempts' => $userAttempts,
                'id'       => (int)$user['user_id'],
            ]);
            if ($userLocked) {
                $isNowLocked = true;
            }
        }

        return [
            'exists'          => true,
            'locked'          => $isNowLocked,
            'failed_attempts' => $newAttempts,
            'remaining'       => max(0, $maxAttempts - $newAttempts),
        ];
    }

    /**
     * Check if a user currently has a password configured.
     * Google-only accounts will return false.
     *
     * @param int $userId
     * @return bool
     */
    public static function hasPassword(int $userId): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();
        return !empty($hash);
    }

    /**
     * Verify whether a submitted password matches current user password.
     *
     * @param int $userId
     * @param string $password
     * @return bool
     */
    public static function verifyPassword(int $userId, string $password): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();

        return $hash ? password_verify($password, (string)$hash) : false;
    }

    /**
     * Update the user's password with a fresh bcrypt hash.
     *
     * @param int $userId
     * @param string $newPassword
     * @return bool
     */
    public static function updatePassword(int $userId, string $newPassword): bool {
        $pdo = Database::getConnection();
        $newHash = password_hash($newPassword, PASSWORD_DEFAULT);

        // If previously Google-only, elevate auth_provider to 'both'
        $stmt = $pdo->prepare('
            UPDATE users
            SET password_hash = :hash,
                auth_provider = CASE WHEN auth_provider = "google" THEN "both" ELSE auth_provider END
            WHERE user_id = :id
        ');
        return $stmt->execute([
            'hash' => $newHash,
            'id'   => $userId,
        ]);
    }

    /**
     * Unlock an account and reset failed attempts counter.
     *
     * @param int $userId
     * @return void
     */
    public static function unlockUser(int $userId): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE users SET failed_attempts = 0, locked = 0 WHERE user_id = :id');
        $stmt->execute(['id' => $userId]);
    }

    /**
     * Safely delete a user account and all user-scoped child records in FK order.
     * Preserves ON DELETE RESTRICT protection on standalone product/supplier deletes.
     *
     * @param int $userId
     * @return bool True if the user row was deleted
     */
    public static function deleteAccount(int $userId): bool {
        $pdo   = Database::getConnection();
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $queries = [
                'DELETE qsi FROM quick_sale_items qsi JOIN quick_sales qs ON qsi.sale_id = qs.sale_id WHERE qs.user_id = ?',
                'DELETE FROM quick_sales WHERE user_id = ?',
                'DELETE si FROM sale_items si JOIN transactions t ON si.txn_id = t.txn_id JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = ?',
                'DELETE FROM ledger_entries WHERE owner_id = ?',
                'DELETE t FROM transactions t JOIN customers c ON t.cust_id = c.cust_id WHERE c.user_id = ?',
                'DELETE FROM supplier_payments WHERE user_id = ?',
                'DELETE pi FROM purchase_items pi JOIN purchases p ON pi.purchase_id = p.purchase_id WHERE p.user_id = ?',
                'DELETE FROM product_batches WHERE user_id = ?',
                'DELETE FROM inventory_movements WHERE user_id = ?',
                'DELETE FROM purchases WHERE user_id = ?',
                'DELETE FROM cash_book_entries WHERE user_id = ?',
                'DELETE FROM cash_book_daily WHERE user_id = ?',
                'DELETE FROM expenses WHERE user_id = ?',
                'DELETE FROM reports WHERE user_id = ?',
                'DELETE FROM settings WHERE user_id = ?',
                'DELETE FROM suppliers WHERE user_id = ?',
                'DELETE FROM products WHERE user_id = ?',
                'DELETE FROM customers WHERE user_id = ?',
            ];

            foreach ($queries as $sql) {
                $stmt = $pdo->prepare($sql);
                $stmt->execute([$userId]);
            }

            $delUser = $pdo->prepare('DELETE FROM users WHERE user_id = ?');
            $delUser->execute([$userId]);
            $deleted = $delUser->rowCount() > 0;

            if ($ownTx) {
                $pdo->commit();
            }

            return $deleted;
        } catch (\Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
