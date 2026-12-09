<?php
declare(strict_types=1);

/**
 * models/Customer.php
 * -----------------------------------------------------------------------------
 * Data-access layer for the `customers` table.
 *
 * SECURITY RULE: Every single query is scoped to `user_id` so that shop
 * owners can only ever see their own customers. No cross-tenant data leaks.
 *
 * All queries use PDO prepared statements — no string interpolation in SQL.
 *
 * Public methods:
 *   paginate()     – filtered, paginated list (20 per page), scoped to user
 *   all()          – full list for dropdowns, scoped to user
 *   findById()     – single customer by PK AND user_id (returns null if wrong owner)
 *   create()       – insert new customer for a user
 *   update()       – update existing customer (only if same user owns it)
 *   delete()       – remove customer (only if same user owns it)
 *   phoneExists()  – unique-phone check per user (excludes the same record on edit)
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/input.php';

class Customer
{
    // =========================================================================
    // paginate() — filtered, paginated list scoped to user
    // =========================================================================
    /**
     * Return one page of customers belonging to $userId, with optional filters.
     *
     * @param int    $userId  The logged-in shop owner's ID
     * @param array  $filters Optional: ['name' => '', 'phone' => '']
     * @param int    $page    1-based page number
     * @param int    $perPage Rows per page (default 20)
     * @return array{items: array, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $pdo    = Database::getConnection();
        $page   = max(1, $page);

        // Always start with the ownership scope and exclude soft-deleted rows
        $where  = ['user_id = :uid', 'deleted_at IS NULL'];
        $params = [':uid' => $userId];

        $name  = trim($filters['name']  ?? '');
        $phone = trim($filters['phone'] ?? '');

        if ($name !== '') {
            $where[]         = 'name LIKE :name';
            $params[':name'] = '%' . escape_like($name) . '%';
        }
        if ($phone !== '') {
            $where[]          = 'phone LIKE :phone';
            $params[':phone'] = '%' . escape_like($phone) . '%';
        }

        $whereSQL = 'WHERE ' . implode(' AND ', $where);

        // Count total matching rows
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM customers {$whereSQL}");
        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $totalPages = $total > 0 ? (int)ceil($total / $perPage) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        // Fetch the page (LIMIT/OFFSET are cast to int — safe to interpolate)
        $listStmt = $pdo->prepare(
            "SELECT * FROM customers {$whereSQL}
             ORDER BY name ASC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $listStmt->execute($params);
        $items = $listStmt->fetchAll();

        return [
            'items'       => $items,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    // =========================================================================
    // all() — full list scoped to user (for dropdowns, exports)
    // =========================================================================
    /**
     * @return array All customer rows for this shop owner, ordered by name.
     */
    public static function all(int $userId): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM customers WHERE user_id = :uid AND deleted_at IS NULL ORDER BY name ASC');
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    // =========================================================================
    // findById() — ownership check built in
    // =========================================================================
    /**
     * Find a single customer by PK, but only if it belongs to $userId.
     * Returns null (not false) so the controller can safely pass it to 404.
     *
     * @param int $id     The cust_id to look up
     * @param int $userId The logged-in shop owner's ID
     * @return array<string,mixed>|null
     */
    public static function findById(int $id, int $userId): ?array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT * FROM customers WHERE cust_id = :id AND user_id = :uid AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    // =========================================================================
    // phoneExists() — unique per user, excluding the same record on edit
    // =========================================================================
    /**
     * @param string $phone     Bangladeshi mobile number to check
     * @param int    $userId    The shop owner's user_id
     * @param int    $excludeId cust_id to skip (pass 0 on create, actual ID on edit)
     */
    public static function phoneExists(string $phone, int $userId, int $excludeId = 0): bool
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM customers
             WHERE phone = :phone AND user_id = :uid AND cust_id != :excl AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':phone' => $phone,
            ':uid'   => $userId,
            ':excl'  => $excludeId,
        ]);
        return (int)$stmt->fetchColumn() > 0;
    }

    // =========================================================================
    // create()
    // =========================================================================
    /**
     * Insert a new customer row.
     *
     * @return int The new cust_id
     */
    public static function create(
        int    $userId,
        string $name,
        string $phone,
        string $address,
        float  $creditLimit,
        string $joinDate
    ): int {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO customers (user_id, name, phone, address, credit_limit, join_date)
             VALUES (:uid, :name, :phone, :address, :credit_limit, :join_date)'
        );
        $stmt->execute([
            ':uid'          => $userId,
            ':name'         => $name,
            ':phone'        => $phone,
            ':address'      => $address,
            ':credit_limit' => $creditLimit,
            ':join_date'    => $joinDate,
        ]);
        return (int)$pdo->lastInsertId();
    }

    // =========================================================================
    // update() — scoped to user so no row from another account is ever modified
    // =========================================================================
    /**
     * @return bool True on success
     */
    public static function update(
        int    $id,
        int    $userId,
        string $name,
        string $phone,
        string $address,
        float  $creditLimit
    ): bool {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE customers
             SET name = :name, phone = :phone, address = :address,
                 credit_limit = :credit_limit
             WHERE cust_id = :id AND user_id = :uid'
        );
        return $stmt->execute([
            ':name'         => $name,
            ':phone'        => $phone,
            ':address'      => $address,
            ':credit_limit' => $creditLimit,
            ':id'           => $id,
            ':uid'          => $userId,
        ]);
    }

    // =========================================================================
    // delete() — balance guard + user scope (controller checks balance first)
    // =========================================================================
    /**
     * Soft-delete the customer row only if balance = 0, user_id matches, and not already deleted.
     *
     * @return bool True on success, false if no row was updated (wrong owner / balance != 0)
     */
    public static function delete(int $id, int $userId): bool
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE customers
             SET deleted_at = NOW()
             WHERE cust_id = :id AND user_id = :uid AND balance = 0 AND deleted_at IS NULL'
        );
        $stmt->execute([':id' => $id, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Get the last payment date (YYYY-MM-DD HH:MM:SS) for a customer.
     */
    public static function getLastPaymentDate(int $custId, int $userId): ?string
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT MAX(t.created_at)
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE t.cust_id = :cid AND c.user_id = :uid AND t.type = "payment"'
        );
        $stmt->execute([':cid' => $custId, ':uid' => $userId]);
        $val = $stmt->fetchColumn();
        return ($val !== false && $val !== null) ? (string)$val : null;
    }

    /**
     * Fetch customers with outstanding dues for reminders, including last payment date.
     */
    public static function getDueReminders(int $userId, int $limit = 20): array
    {
        $pdo   = Database::getConnection();
        $limit = max(1, min(100, $limit));
        $stmt  = $pdo->prepare(
            "SELECT c.*,
                    (SELECT MAX(t.created_at)
                     FROM transactions t
                     WHERE t.cust_id = c.cust_id AND t.type = 'payment') AS last_payment_date
             FROM customers c
             WHERE c.user_id = :uid AND c.deleted_at IS NULL AND c.balance > 0
             ORDER BY c.balance DESC, c.name ASC
             LIMIT {$limit}"
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Build a wa.me WhatsApp reminder link for a Bangladeshi phone number.
     */
    public static function buildWhatsAppReminderUrl(array $customer, string $shopName = 'EquityFlow'): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string)($customer['phone'] ?? '')) ?? '';
        if (str_starts_with($digits, '0')) {
            $digits = '88' . $digits;
        } elseif ($digits !== '' && !str_starts_with($digits, '880')) {
            $digits = '880' . $digits;
        }

        $name    = (string)($customer['name'] ?? '');
        $balance = number_format((float)($customer['balance'] ?? 0), 2, '.', ',');
        $msg     = "Assalamu Alaikum {$name}, {$shopName}-e apnar baki {$balance} taka royeche. Subidhamoto porishodh korle upokrito hobo. Dhonnobad.";

        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($msg);
    }
}
