<?php
declare(strict_types=1);

/**
 * models/Purchase.php
 * -----------------------------------------------------------------------------
 * Purchase invoice management:
 *   - Multi-item supplier purchase invoices
 *   - Supports carton-to-piece / unit conversions
 *   - Automatically updates inventory via Product::recordMovement('received')
 *   - Records multi-batch cost & expiry entries in `product_batches`
 *   - Tracks paid / partial / unpaid invoices & supplier due balances
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/Product.php';
require_once __DIR__ . '/Supplier.php';

class Purchase
{
    private static function decRound2(string $val): string
    {
        $val = trim($val);
        if ($val === '' || !is_numeric($val)) {
            return '0.00';
        }
        $neg = str_starts_with($val, '-');
        $abs = $neg ? substr($val, 1) : $val;
        $rounded = bcadd($abs, '0.005', 2);
        if (bccomp($rounded, '0.00', 2) === 0) {
            return '0.00';
        }
        return $neg ? '-' . $rounded : $rounded;
    }

    private static function toDec(float|int|string $val, int $scale = 2): string
    {
        return number_format((float)$val, $scale, '.', '');
    }

    public static function generateInvoiceNumber(int $userId, ?PDO $pdo = null): string
    {
        $pdo    = $pdo ?? Database::getConnection();
        $prefix = 'PUR-' . date('Ymd') . '-';

        for ($i = 0; $i < 10; $i++) {
            $candidate = $prefix . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE user_id = :uid AND invoice_no = :ino');
            $stmt->execute([':uid' => $userId, ':ino' => $candidate]);
            if ((int)$stmt->fetchColumn() === 0) {
                return $candidate;
            }
        }
        return $prefix . strtoupper(bin2hex(random_bytes(5)));
    }

    /**
     * Create a purchase invoice atomically.
     *
     * @param int $userId
     * @param int $supplierId
     * @param array $items Each: ['prod_id' => int, 'input_qty' => float, 'input_unit' => string, 'conversion_factor' => float, 'unit_cost' => float, 'batch_no' => ?string, 'expiry_date' => ?string]
     * @param array $options ['invoice_no', 'purchase_date', 'paid_amount', 'payment_method', 'note']
     */
    public static function create(int $userId, int $supplierId, array $items, array $options = []): array
    {
        if ($supplierId <= 0) {
            throw new \InvalidArgumentException('Supplier is required.');
        }
        if (empty($items)) {
            throw new \InvalidArgumentException('At least one product is required for a purchase invoice.');
        }

        $pm = strtolower(trim((string)($options['payment_method'] ?? 'cash')));
        if (!in_array($pm, Supplier::PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException('Invalid payment method.');
        }

        $paidStr = self::toDec($options['paid_amount'] ?? 0, 2);
        if (bccomp($paidStr, '0.00', 2) < 0) {
            throw new \InvalidArgumentException('Paid amount cannot be negative.');
        }

        $purchaseDate = trim((string)($options['purchase_date'] ?? ''));
        if (
            $purchaseDate === '' ||
            !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $purchaseDate, $dm) ||
            !checkdate((int)$dm[2], (int)$dm[3], (int)$dm[1])
        ) {
            $purchaseDate = date('Y-m-d');
        }
        $note = trim((string)($options['note'] ?? ''));

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmtSup = $pdo->prepare(
                'SELECT supplier_id, balance FROM suppliers WHERE supplier_id = :sid AND user_id = :uid FOR UPDATE'
            );
            $stmtSup->execute([':sid' => $supplierId, ':uid' => $userId]);
            $sup = $stmtSup->fetch();
            if (!$sup) {
                throw new \RuntimeException('Supplier not found.');
            }

            $invoiceNo = trim((string)($options['invoice_no'] ?? ''));
            if ($invoiceNo === '') {
                $invoiceNo = self::generateInvoiceNumber($userId, $pdo);
            } else {
                $invoiceNo = substr($invoiceNo, 0, 50);
            }

            $stmtDup = $pdo->prepare('SELECT COUNT(*) FROM purchases WHERE user_id = :uid AND invoice_no = :ino');
            $stmtDup->execute([':uid' => $userId, ':ino' => $invoiceNo]);
            if ((int)$stmtDup->fetchColumn() > 0) {
                throw new \RuntimeException('Duplicate purchase invoice number: ' . $invoiceNo);
            }

            $stmtLockProd = $pdo->prepare(
                'SELECT prod_id, name, base_unit FROM products WHERE prod_id = :pid AND user_id = :uid FOR UPDATE'
            );

            $lockProdIds = [];
            foreach ($items as $raw) {
                $pid = (int)($raw['prod_id'] ?? 0);
                if ($pid <= 0) {
                    throw new \InvalidArgumentException('Invalid product in purchase items.');
                }
                $lockProdIds[$pid] = $pid;
            }
            ksort($lockProdIds, SORT_NUMERIC);

            $lockedProds = [];
            foreach ($lockProdIds as $pid) {
                $stmtLockProd->execute([':pid' => $pid, ':uid' => $userId]);
                $prod = $stmtLockProd->fetch();
                if (!$prod) {
                    throw new \RuntimeException('Product not found or unauthorized.');
                }
                $lockedProds[$pid] = $prod;
            }

            $preparedItems = [];
            $totalAmount   = '0.00';

            foreach ($items as $raw) {
                $prodId = (int)$raw['prod_id'];
                $prod   = $lockedProds[$prodId];

                $inputQty   = self::toDec($raw['input_qty'] ?? 0, 2);
                $convFactor = self::toDec($raw['conversion_factor'] ?? 1, 4);
                $unitCost   = self::toDec($raw['unit_cost'] ?? 0, 2);

                if (bccomp($inputQty, '0.00', 2) <= 0) {
                    throw new \InvalidArgumentException('Purchase quantity must be positive.');
                }
                if (bccomp($convFactor, '0.0000', 4) <= 0) {
                    throw new \InvalidArgumentException('Conversion factor must be positive.');
                }
                if (bccomp($unitCost, '0.00', 2) < 0) {
                    throw new \InvalidArgumentException('Unit cost cannot be negative.');
                }

                $baseQty   = self::decRound2(bcmul($inputQty, $convFactor, 4));
                $lineTotal = self::decRound2(bcmul($baseQty, $unitCost, 4));
                $totalAmount = bcadd($totalAmount, $lineTotal, 2);

                $inputUnit = trim((string)($raw['input_unit'] ?? $prod['base_unit']));
                if ($inputUnit === '') {
                    $inputUnit = (string)$prod['base_unit'];
                }

                $batchNo = trim((string)($raw['batch_no'] ?? ''));
                if ($batchNo === '') {
                    $batchNo = $invoiceNo;
                }
                $expiryDate = trim((string)($raw['expiry_date'] ?? ''));
                $expiryDate = $expiryDate !== '' ? $expiryDate : null;

                $preparedItems[] = [
                    'prod_id'           => $prodId,
                    'product_name'      => (string)$prod['name'],
                    'input_qty'         => $inputQty,
                    'input_unit'        => substr($inputUnit, 0, 30),
                    'conversion_factor' => $convFactor,
                    'base_qty'          => $baseQty,
                    'unit_cost'         => $unitCost,
                    'line_total'        => $lineTotal,
                    'batch_no'          => substr($batchNo, 0, 60),
                    'expiry_date'       => $expiryDate,
                ];
            }

            if (bccomp($paidStr, $totalAmount, 2) > 0) {
                throw new \InvalidArgumentException('Paid amount cannot exceed invoice total.');
            }

            $dueStr = bcsub($totalAmount, $paidStr, 2);
            if (bccomp($dueStr, '0.00', 2) === 0) {
                $status = 'paid';
            } elseif (bccomp($paidStr, '0.00', 2) > 0) {
                $status = 'partial';
            } else {
                $status = 'unpaid';
            }

            $stmtPur = $pdo->prepare(
                'INSERT INTO purchases (
                    user_id, supplier_id, invoice_no, purchase_date,
                    total_amount, paid_amount, due_amount, payment_status, payment_method, note
                ) VALUES (
                    :uid, :sid, :ino, :pdate,
                    :tot, :paid, :due, :status, :pm, :note
                )'
            );
            $stmtPur->execute([
                ':uid'    => $userId,
                ':sid'    => $supplierId,
                ':ino'    => $invoiceNo,
                ':pdate'  => $purchaseDate,
                ':tot'    => $totalAmount,
                ':paid'   => $paidStr,
                ':due'    => $dueStr,
                ':status' => $status,
                ':pm'     => $pm,
                ':note'   => $note !== '' ? substr($note, 0, 255) : null,
            ]);
            $purchaseId = (int)$pdo->lastInsertId();

            $stmtItem = $pdo->prepare(
                'INSERT INTO purchase_items (
                    purchase_id, prod_id, product_name, input_qty, input_unit,
                    conversion_factor, base_qty, unit_cost, line_total, batch_no, expiry_date
                ) VALUES (
                    :pur_id, :pid, :pname, :iqty, :iunit,
                    :conv, :bqty, :ucost, :ltot, :bno, :exp
                )'
            );

            $stmtBatch = $pdo->prepare(
                'INSERT INTO product_batches (
                    user_id, prod_id, purchase_id, batch_no, expiry_date,
                    qty_received, qty_remaining, unit_cost
                ) VALUES (
                    :uid, :pid, :pur_id, :bno, :exp, :qrec, :qrem, :ucost
                )'
            );

            $stmtCostUpd = $pdo->prepare(
                'UPDATE products SET cost_price = :cost WHERE prod_id = :pid AND user_id = :uid'
            );

            foreach ($preparedItems as $pi) {
                $stmtItem->execute([
                    ':pur_id' => $purchaseId,
                    ':pid'    => $pi['prod_id'],
                    ':pname'  => $pi['product_name'],
                    ':iqty'   => $pi['input_qty'],
                    ':iunit'  => $pi['input_unit'],
                    ':conv'   => $pi['conversion_factor'],
                    ':bqty'   => $pi['base_qty'],
                    ':ucost'  => $pi['unit_cost'],
                    ':ltot'   => $pi['line_total'],
                    ':bno'    => $pi['batch_no'],
                    ':exp'    => $pi['expiry_date'],
                ]);

                $movRes = Product::recordMovement(
                    $pi['prod_id'],
                    $userId,
                    'received',
                    (float)$pi['base_qty'],
                    [
                        'unit'              => $pi['input_unit'],
                        'input_qty'         => (float)$pi['input_qty'],
                        'conversion_factor' => (float)$pi['conversion_factor'],
                        'unit_cost'         => (float)$pi['unit_cost'],
                        'batch_no'          => $pi['batch_no'],
                        'expiry_date'       => $pi['expiry_date'],
                        'reason'            => 'Purchase ' . $invoiceNo,
                    ]
                );
                if (empty($movRes['success'])) {
                    throw new \RuntimeException('Failed to update stock for ' . $pi['product_name']);
                }

                $stmtCostUpd->execute([
                    ':cost' => $pi['unit_cost'],
                    ':pid'  => $pi['prod_id'],
                    ':uid'  => $userId,
                ]);

                $stmtBatch->execute([
                    ':uid'    => $userId,
                    ':pid'    => $pi['prod_id'],
                    ':pur_id' => $purchaseId,
                    ':bno'    => $pi['batch_no'],
                    ':exp'    => $pi['expiry_date'],
                    ':qrec'   => $pi['base_qty'],
                    ':qrem'   => $pi['base_qty'],
                    ':ucost'  => $pi['unit_cost'],
                ]);
            }

            if (bccomp($paidStr, '0.00', 2) > 0) {
                $stmtPay = $pdo->prepare(
                    'INSERT INTO supplier_payments (
                        user_id, supplier_id, purchase_id, amount, payment_method, payment_date, note
                    ) VALUES (
                        :uid, :sid, :pur_id, :amt, :pm, :pdate, :note
                    )'
                );
                $stmtPay->execute([
                    ':uid'    => $userId,
                    ':sid'    => $supplierId,
                    ':pur_id' => $purchaseId,
                    ':amt'    => $paidStr,
                    ':pm'     => $pm,
                    ':pdate'  => $purchaseDate,
                    ':note'   => 'Initial payment for ' . $invoiceNo,
                ]);
            }

            if (bccomp($dueStr, '0.00', 2) > 0) {
                $newBal = bcadd(self::toDec($sup['balance'], 2), $dueStr, 2);
                $stmtUpdSup = $pdo->prepare(
                    'UPDATE suppliers SET balance = :bal WHERE supplier_id = :sid AND user_id = :uid'
                );
                $stmtUpdSup->execute([
                    ':bal' => $newBal,
                    ':sid' => $supplierId,
                    ':uid' => $userId,
                ]);
            }

            $pdo->commit();
            return self::findById($purchaseId, $userId) ?? [];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function findById(int $purchaseId, int $userId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT p.*, s.name AS supplier_name, s.phone AS supplier_phone
             FROM purchases p
             JOIN suppliers s ON p.supplier_id = s.supplier_id AND s.user_id = p.user_id
             WHERE p.purchase_id = :pid AND p.user_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':pid' => $purchaseId, ':uid' => $userId]);
        $purchase = $stmt->fetch();
        if (!$purchase) {
            return null;
        }

        $stmtItems = $pdo->prepare(
            'SELECT * FROM purchase_items WHERE purchase_id = :pid ORDER BY purchase_item_id ASC'
        );
        $stmtItems->execute([':pid' => $purchaseId]);
        $purchase['items'] = $stmtItems->fetchAll();

        return $purchase;
    }

    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $pdo     = Database::getConnection();
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where  = ['p.user_id = :uid'];
        $params = [':uid' => $userId];

        if (!empty($filters['supplier_id'])) {
            $where[] = 'p.supplier_id = :sid';
            $params[':sid'] = (int)$filters['supplier_id'];
        }
        if (!empty($filters['payment_status']) && in_array($filters['payment_status'], ['paid', 'partial', 'unpaid'], true)) {
            $where[] = 'p.payment_status = :pstatus';
            $params[':pstatus'] = $filters['payment_status'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(p.invoice_no LIKE :q1 OR s.name LIKE :q2)';
            $like = '%' . escape_like(trim((string)$filters['q'])) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $pdo->prepare(
            "SELECT COUNT(*) FROM purchases p
             JOIN suppliers s ON p.supplier_id = s.supplier_id AND s.user_id = p.user_id
             WHERE {$whereSql}"
        );
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $stmtRows = $pdo->prepare(
            "SELECT p.*, s.name AS supplier_name
             FROM purchases p
             JOIN suppliers s ON p.supplier_id = s.supplier_id AND s.user_id = p.user_id
             WHERE {$whereSql}
             ORDER BY p.purchase_date DESC, p.purchase_id DESC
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
}
