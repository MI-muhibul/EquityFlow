<?php
declare(strict_types=1);

/**
 * models/Supplier.php
 * -----------------------------------------------------------------------------
 * Supplier management model:
 *   - Add/edit suppliers with phone, address, and notes
 *   - Track outstanding supplier balances
 *   - Atomic partial/full supplier payments with Cash, bKash, Nagad, Bank, Other
 *   - Purchase history and payment history per supplier
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/input.php';

class Supplier
{
    public const PAYMENT_METHODS = ['cash', 'bkash', 'nagad', 'bank', 'other'];

    private static function toDec(float|int|string $val, int $scale = 2): string
    {
        return number_format((float)$val, $scale, '.', '');
    }

    public static function all(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT * FROM suppliers WHERE user_id = :uid ORDER BY name ASC'
        );
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $pdo     = Database::getConnection();
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where  = ['user_id = :uid'];
        $params = [':uid' => $userId];

        $q = trim((string)($filters['q'] ?? ''));
        if ($q !== '') {
            $like         = '%' . escape_like($q) . '%';
            $where[]      = '(name LIKE :q1 OR phone LIKE :q2)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }
        if (!empty($filters['with_due'])) {
            $where[] = 'balance > 0';
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM suppliers WHERE {$whereSql}");
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $stmtRows = $pdo->prepare(
            "SELECT * FROM suppliers WHERE {$whereSql}
             ORDER BY balance DESC, name ASC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $stmtRows->execute($params);

        return [
            'rows'        => $stmtRows->fetchAll(),
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    public static function findById(int $supplierId, int $userId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT * FROM suppliers WHERE supplier_id = :sid AND user_id = :uid LIMIT 1'
        );
        $stmt->execute([':sid' => $supplierId, ':uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function create(int $userId, string $name, string $phone, string $address = '', string $notes = ''): int
    {
        $cleanName  = trim($name);
        $cleanPhone = trim($phone);
        if ($cleanName === '' || $cleanPhone === '') {
            throw new \InvalidArgumentException('Supplier name and phone are required.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'INSERT INTO suppliers (user_id, name, phone, address, balance, notes)
             VALUES (:uid, :name, :phone, :addr, 0.00, :notes)'
        );
        $stmt->execute([
            ':uid'   => $userId,
            ':name'  => substr($cleanName, 0, 120),
            ':phone' => substr($cleanPhone, 0, 30),
            ':addr'  => trim($address) !== '' ? substr(trim($address), 0, 255) : null,
            ':notes' => trim($notes) !== '' ? substr(trim($notes), 0, 255) : null,
        ]);

        return (int)$pdo->lastInsertId();
    }

    public static function update(int $supplierId, int $userId, string $name, string $phone, string $address = '', string $notes = ''): bool
    {
        $cleanName  = trim($name);
        $cleanPhone = trim($phone);
        if ($cleanName === '' || $cleanPhone === '') {
            throw new \InvalidArgumentException('Supplier name and phone are required.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE suppliers
             SET name = :name, phone = :phone, address = :addr, notes = :notes
             WHERE supplier_id = :sid AND user_id = :uid'
        );
        $stmt->execute([
            ':name'  => substr($cleanName, 0, 120),
            ':phone' => substr($cleanPhone, 0, 30),
            ':addr'  => trim($address) !== '' ? substr(trim($address), 0, 255) : null,
            ':notes' => trim($notes) !== '' ? substr(trim($notes), 0, 255) : null,
            ':sid'   => $supplierId,
            ':uid'   => $userId,
        ]);

        return $stmt->rowCount() > 0;
    }

    /**
     * Record a partial or full payment to a supplier (optionally linked to a purchase invoice).
     */
    public static function recordPayment(
        int    $supplierId,
        int    $userId,
        float  $amount,
        string $paymentMethod = 'cash',
        ?int   $purchaseId = null,
        string $paymentDate = '',
        string $note = ''
    ): array {
        $pm = strtolower(trim($paymentMethod));
        if (!in_array($pm, self::PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException('Invalid supplier payment method.');
        }

        $amtStr = self::toDec($amount, 2);
        if (bccomp($amtStr, '0.00', 2) <= 0) {
            throw new \InvalidArgumentException('Payment amount must be greater than zero.');
        }

        $dateStr = trim($paymentDate) !== '' ? trim($paymentDate) : date('Y-m-d');

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmtSup = $pdo->prepare(
                'SELECT balance FROM suppliers WHERE supplier_id = :sid AND user_id = :uid FOR UPDATE'
            );
            $stmtSup->execute([':sid' => $supplierId, ':uid' => $userId]);
            $sup = $stmtSup->fetch();
            if (!$sup) {
                throw new \RuntimeException('Supplier not found.');
            }

            $supBalStr = self::toDec($sup['balance'], 2);
            if (bccomp($amtStr, $supBalStr, 2) > 0) {
                throw new \InvalidArgumentException('Payment exceeds outstanding supplier balance.');
            }

            if ($purchaseId !== null && $purchaseId > 0) {
                $stmtPur = $pdo->prepare(
                    'SELECT purchase_id, total_amount, paid_amount, due_amount
                     FROM purchases
                     WHERE purchase_id = :pid AND supplier_id = :sid AND user_id = :uid
                     FOR UPDATE'
                );
                $stmtPur->execute([':pid' => $purchaseId, ':sid' => $supplierId, ':uid' => $userId]);
                $pur = $stmtPur->fetch();
                if (!$pur) {
                    throw new \RuntimeException('Purchase invoice not found for this supplier.');
                }

                $invDueStr = self::toDec($pur['due_amount'], 2);
                if (bccomp($amtStr, $invDueStr, 2) > 0) {
                    throw new \InvalidArgumentException('Payment exceeds invoice due amount.');
                }

                $newPaidStr = bcadd(self::toDec($pur['paid_amount'], 2), $amtStr, 2);
                $newDueStr  = bcsub($invDueStr, $amtStr, 2);
                $newStatus  = bccomp($newDueStr, '0.00', 2) === 0 ? 'paid' : 'partial';

                $stmtUpdPur = $pdo->prepare(
                    'UPDATE purchases
                     SET paid_amount = :paid, due_amount = :due, payment_status = :status
                     WHERE purchase_id = :pid AND user_id = :uid'
                );
                $stmtUpdPur->execute([
                    ':paid'   => $newPaidStr,
                    ':due'    => $newDueStr,
                    ':status' => $newStatus,
                    ':pid'    => $purchaseId,
                    ':uid'    => $userId,
                ]);
            } else {
                $purchaseId = null;
            }

            $stmtPay = $pdo->prepare(
                'INSERT INTO supplier_payments (
                    user_id, supplier_id, purchase_id, amount, payment_method, payment_date, note
                ) VALUES (
                    :uid, :sid, :pid, :amt, :pm, :pdate, :note
                )'
            );
            $stmtPay->execute([
                ':uid'   => $userId,
                ':sid'   => $supplierId,
                ':pid'   => $purchaseId,
                ':amt'   => $amtStr,
                ':pm'    => $pm,
                ':pdate' => $dateStr,
                ':note'  => trim($note) !== '' ? substr(trim($note), 0, 255) : null,
            ]);
            $payId = (int)$pdo->lastInsertId();

            $newSupBal = bcsub($supBalStr, $amtStr, 2);
            $stmtUpdSup = $pdo->prepare(
                'UPDATE suppliers SET balance = :bal WHERE supplier_id = :sid AND user_id = :uid'
            );
            $stmtUpdSup->execute([
                ':bal' => $newSupBal,
                ':sid' => $supplierId,
                ':uid' => $userId,
            ]);

            $pdo->commit();

            return [
                'sup_pay_id'  => $payId,
                'new_balance' => (float)$newSupBal,
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function getPaymentHistory(int $supplierId, int $userId, int $limit = 50): array
    {
        $pdo   = Database::getConnection();
        $limit = max(1, min(200, $limit));
        $stmt  = $pdo->prepare(
            "SELECT sp.*, p.invoice_no
             FROM supplier_payments sp
             LEFT JOIN purchases p ON sp.purchase_id = p.purchase_id AND p.user_id = sp.user_id
             WHERE sp.supplier_id = :sid AND sp.user_id = :uid
             ORDER BY sp.payment_date DESC, sp.sup_pay_id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([':sid' => $supplierId, ':uid' => $userId]);
        return $stmt->fetchAll();
    }

    public static function getPurchaseHistory(int $supplierId, int $userId, int $limit = 50): array
    {
        $pdo   = Database::getConnection();
        $limit = max(1, min(200, $limit));
        $stmt  = $pdo->prepare(
            "SELECT * FROM purchases
             WHERE supplier_id = :sid AND user_id = :uid
             ORDER BY purchase_date DESC, purchase_id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([':sid' => $supplierId, ':uid' => $userId]);
        return $stmt->fetchAll();
    }
}
