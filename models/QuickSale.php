<?php
declare(strict_types=1);

/**
 * models/QuickSale.php
 * -----------------------------------------------------------------------------
 * Quick Sale (POS) model handling:
 *   - Fast product search for the counter
 *   - Atomic checkout for Cash, bKash, Nagad, Other, and Baki (customer credit)
 *   - Server-side price/subtotal/discount/total/change calculation via BCMath
 *   - Idempotent checkout (prevents double-click duplicate submissions)
 *   - Unique receipt numbers per shop
 *   - Safe voiding with exact one-time stock restoration & baki ledger reversal
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/input.php';
require_once __DIR__ . '/Product.php';
require_once __DIR__ . '/Transaction.php';

class QuickSale
{
    public const PAYMENT_METHODS = ['cash', 'bkash', 'nagad', 'bank', 'other', 'baki'];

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

    /**
     * Fast product search for POS counter (by name, SKU, barcode, or category).
     */
    public static function searchProducts(int $userId, string $query = '', int $limit = 30, string $category = ''): array
    {
        $pdo = Database::getConnection();
        $clean = trim($query);
        $cat = trim($category);
        $limit = max(1, min(100, $limit));

        $where = ['user_id = :uid'];
        $params = [':uid' => $userId];

        if ($cat !== '' && $cat !== 'all') {
            $where[] = 'category = :category';
            $params[':category'] = $cat;
        }

        if ($clean === '') {
            $whereSQL = implode(' AND ', $where);
            $stmt = $pdo->prepare(
                "SELECT prod_id, name, sku, barcode, category, base_unit, retail_price, cost_price, stock, min_stock, reorder_level, is_favorite
                 FROM products
                 WHERE {$whereSQL}
                 ORDER BY is_favorite DESC, (stock > 0) DESC, name ASC
                 LIMIT {$limit}"
            );
            $stmt->execute($params);
            return $stmt->fetchAll();
        }

        $like = '%' . escape_like($clean) . '%';
        $where[] = '(name LIKE :q1 OR sku LIKE :q2 OR barcode LIKE :q3 OR category LIKE :q4)';
        $whereSQL = implode(' AND ', $where);
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
        $params[':exact1'] = $clean;
        $params[':exact2'] = $clean;

        $stmt = $pdo->prepare(
            "SELECT prod_id, name, sku, barcode, category, base_unit, retail_price, cost_price, stock, min_stock, reorder_level, is_favorite
             FROM products
             WHERE {$whereSQL}
             ORDER BY
               (LOWER(COALESCE(barcode, '')) = LOWER(:exact1) OR LOWER(COALESCE(sku, '')) = LOWER(:exact2)) DESC,
               is_favorite DESC,
               (stock > 0) DESC,
               name ASC
             LIMIT {$limit}"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Generate a unique receipt number for a shop.
     */
    public static function generateReceiptNumber(int $userId, ?PDO $pdo = null): string
    {
        $pdo = $pdo ?? Database::getConnection();
        $prefix = 'QS-' . date('Ymd') . '-';

        for ($i = 0; $i < 10; $i++) {
            $suffix = strtoupper(bin2hex(random_bytes(3)));
            $candidate = $prefix . $suffix;

            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM quick_sales WHERE user_id = :uid AND receipt_no = :rno'
            );
            $stmt->execute([':uid' => $userId, ':rno' => $candidate]);
            if ((int)$stmt->fetchColumn() === 0) {
                return $candidate;
            }
        }

        return $prefix . strtoupper(bin2hex(random_bytes(5)));
    }

    /**
     * Find a quick sale by idempotency key for a user.
     */
    public static function findByIdempotencyKey(int $userId, string $key): ?array
    {
        $clean = trim($key);
        if ($clean === '') {
            return null;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT sale_id FROM quick_sales WHERE user_id = :uid AND idempotency_key = :ikey LIMIT 1'
        );
        $stmt->execute([':uid' => $userId, ':ikey' => $clean]);
        $saleId = $stmt->fetchColumn();
        if ($saleId === false) {
            return null;
        }
        return self::findById((int)$saleId, $userId);
    }

    /**
     * Execute a Quick Sale checkout atomically.
     *
     * @param int $userId
     * @param array $items Array of ['prod_id' => int, 'qty' => float|string]
     * @param array $options [
     *   'payment_method' => 'cash'|'bkash'|'nagad'|'other'|'baki',
     *   'cust_id' => ?int,
     *   'discount' => float|string,
     *   'paid_amount' => ?float|string,
     *   'receipt_no' => ?string,
     *   'idempotency_key' => ?string,
     *   'note' => ?string,
     * ]
     * @return array Completed sale record (with 'items' and optional 'idempotent_replay' => true)
     */
    public static function checkout(int $userId, array $items, array $options = []): array
    {
        if (empty($items)) {
            throw new \InvalidArgumentException('Cart is empty. Add at least one product.');
        }

        $paymentMethod = isset($options['payment_method']) ? strtolower(trim((string)$options['payment_method'])) : 'cash';
        if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new \InvalidArgumentException('Invalid payment method.');
        }

        // Consolidate duplicate product lines and validate positive quantities
        $merged = [];
        foreach ($items as $item) {
            $prodId = isset($item['prod_id']) ? (int)$item['prod_id'] : 0;
            $qtyRaw = $item['qty'] ?? 0;
            $qtyStr = self::toDec($qtyRaw, 2);

            if ($prodId <= 0) {
                throw new \InvalidArgumentException('Invalid product ID.');
            }
            if (bccomp($qtyStr, '0.00', 2) <= 0) {
                throw new \InvalidArgumentException('Quantity must be greater than zero.');
            }

            if (isset($merged[$prodId])) {
                $merged[$prodId] = bcadd($merged[$prodId], $qtyStr, 2);
            } else {
                $merged[$prodId] = $qtyStr;
            }
        }
        ksort($merged); // Deterministic lock order prevents deadlocks

        $custId = null;
        if ($paymentMethod === 'baki') {
            $custId = isset($options['cust_id']) ? (int)$options['cust_id'] : 0;
            if ($custId <= 0) {
                throw new \InvalidArgumentException('Customer is required for baki sales.');
            }
        }

        $discountStr = self::toDec($options['discount'] ?? 0, 2);
        if (bccomp($discountStr, '0.00', 2) < 0) {
            throw new \InvalidArgumentException('Discount cannot be negative.');
        }

        $idempotencyKey = isset($options['idempotency_key']) ? trim((string)$options['idempotency_key']) : '';
        if ($idempotencyKey === '') {
            $idempotencyKey = 'AUTO-' . bin2hex(random_bytes(16));
        } else {
            $idempotencyKey = substr($idempotencyKey, 0, 64);
        }

        $customReceipt = isset($options['receipt_no']) ? trim((string)$options['receipt_no']) : '';
        $note = isset($options['note']) ? trim((string)$options['note']) : '';

        $pdo = Database::getConnection();

        if ($idempotencyKey !== null) {
            $existing = self::findByIdempotencyKey($userId, $idempotencyKey);
            if ($existing !== null) {
                $existing['idempotent_replay'] = true;
                return $existing;
            }
        }

        $pdo->beginTransaction();

        try {
            // Double-check idempotency inside transaction
            if ($idempotencyKey !== null) {
                $stmtIdem = $pdo->prepare(
                    'SELECT sale_id FROM quick_sales WHERE user_id = :uid AND idempotency_key = :ikey FOR UPDATE'
                );
                $stmtIdem->execute([':uid' => $userId, ':ikey' => $idempotencyKey]);
                $existingId = $stmtIdem->fetchColumn();
                if ($existingId !== false) {
                    $pdo->commit();
                    $existing = self::findById((int)$existingId, $userId);
                    if ($existing !== null) {
                        $existing['idempotent_replay'] = true;
                        return $existing;
                    }
                }
            }

            $receiptNo = $customReceipt !== '' ? substr($customReceipt, 0, 40) : self::generateReceiptNumber($userId, $pdo);

            // Check duplicate receipt number for this shop
            $stmtDup = $pdo->prepare(
                'SELECT COUNT(*) FROM quick_sales WHERE user_id = :uid AND receipt_no = :rno'
            );
            $stmtDup->execute([':uid' => $userId, ':rno' => $receiptNo]);
            if ((int)$stmtDup->fetchColumn() > 0) {
                throw new \RuntimeException('Duplicate receipt number: ' . $receiptNo);
            }

            // Validate customer ownership if baki
            if ($paymentMethod === 'baki') {
                $stmtCust = $pdo->prepare(
                    'SELECT cust_id FROM customers WHERE cust_id = :cid AND user_id = :uid FOR UPDATE'
                );
                $stmtCust->execute([':cid' => $custId, ':uid' => $userId]);
                if (!$stmtCust->fetch()) {
                    throw new \RuntimeException('Customer not found for this shop.');
                }
            }

            // Lock products and compute server-side totals
            $stmtLock = $pdo->prepare(
                'SELECT prod_id, name, base_unit, retail_price, cost_price, stock
                 FROM products
                 WHERE prod_id = :pid AND user_id = :uid
                 FOR UPDATE'
            );

            $lineItems = [];
            $txItems   = [];
            $subtotal  = '0.00';

            foreach ($merged as $prodId => $qtyStr) {
                $stmtLock->execute([':pid' => $prodId, ':uid' => $userId]);
                $prod = $stmtLock->fetch();
                if (!$prod) {
                    throw new \RuntimeException('Product not found or unauthorized.');
                }

                $stockStr = self::toDec($prod['stock'], 2);
                if (bccomp($stockStr, $qtyStr, 2) < 0) {
                    throw new \RuntimeException(
                        sprintf(
                            'Insufficient stock for %s (available: %s, requested: %s).',
                            (string)$prod['name'],
                            $stockStr,
                            $qtyStr
                        )
                    );
                }

                $unitPrice = self::toDec($prod['retail_price'], 2);
                $unitCost  = self::toDec($prod['cost_price'], 2);
                $lineTotal = self::decRound2(bcmul($qtyStr, $unitPrice, 4));
                $subtotal  = bcadd($subtotal, $lineTotal, 2);

                $lineItems[] = [
                    'prod_id'      => $prodId,
                    'product_name' => (string)$prod['name'],
                    'unit'         => (string)$prod['base_unit'],
                    'qty'          => $qtyStr,
                    'unit_price'   => $unitPrice,
                    'unit_cost'    => $unitCost,
                    'line_total'   => $lineTotal,
                ];

                $txItems[] = [
                    'prod_id' => $prodId,
                    'qty'     => (float)$qtyStr,
                ];
            }

            if (bccomp($discountStr, $subtotal, 2) > 0) {
                throw new \InvalidArgumentException('Discount cannot exceed subtotal.');
            }

            $totalStr = bcsub($subtotal, $discountStr, 2);

            $paidStr     = '0.00';
            $changeStr   = '0.00';
            $linkedTxnId = null;

            if ($paymentMethod === 'baki') {
                // Delegate stock deduction, ledger entry, and balance/credit-limit check to Transaction::record()
                $txNote = 'Quick Sale ' . $receiptNo . ($note !== '' ? ' - ' . $note : '');
                $txResult = Transaction::record(
                    (int)$custId,
                    $userId,
                    0.0,
                    'credit',
                    $txNote,
                    $txItems,
                    false,
                    (float)$discountStr
                );
                if (empty($txResult['success']) || empty($txResult['txn_id'])) {
                    $errKey = (string)($txResult['error_key'] ?? 'error_operation_failed');
                    throw new \RuntimeException('Baki ledger transaction failed: ' . $errKey);
                }
                $linkedTxnId = (int)$txResult['txn_id'];
            } else {
                // Walk-in cash/mobile payment: validate tendered amount & deduct stock once
                if (isset($options['paid_amount']) && $options['paid_amount'] !== '' && $options['paid_amount'] !== null) {
                    $paidStr = self::toDec($options['paid_amount'], 2);
                } else {
                    $paidStr = $totalStr;
                }

                if (bccomp($paidStr, $totalStr, 2) < 0) {
                    throw new \InvalidArgumentException('Paid amount cannot be less than payable total.');
                }

                $changeStr = bcsub($paidStr, $totalStr, 2);

                foreach ($lineItems as $li) {
                    $movRes = Product::recordMovement(
                        $li['prod_id'],
                        $userId,
                        'sold',
                        (float)$li['qty'],
                        [
                            'unit'      => $li['unit'],
                            'unit_cost' => (float)$li['unit_cost'],
                            'reason'    => 'Quick Sale ' . $receiptNo,
                        ]
                    );
                    if (empty($movRes['success'])) {
                        throw new \RuntimeException('Failed to deduct stock for ' . $li['product_name']);
                    }
                }
            }

            $stmtSale = $pdo->prepare(
                'INSERT INTO quick_sales (
                    user_id, receipt_no, idempotency_key, cust_id, payment_method,
                    subtotal_amount, discount_amount, total_amount, paid_amount, change_amount,
                    linked_txn_id, status, created_at
                ) VALUES (
                    :uid, :rno, :ikey, :cid, :pmethod,
                    :sub, :disc, :tot, :paid, :chg,
                    :ltxn, "completed", NOW()
                )'
            );
            $stmtSale->execute([
                ':uid'     => $userId,
                ':rno'     => $receiptNo,
                ':ikey'    => $idempotencyKey,
                ':cid'     => $custId,
                ':pmethod' => $paymentMethod,
                ':sub'     => $subtotal,
                ':disc'    => $discountStr,
                ':tot'     => $totalStr,
                ':paid'    => $paidStr,
                ':chg'     => $changeStr,
                ':ltxn'    => $linkedTxnId,
            ]);
            $saleId = (int)$pdo->lastInsertId();

            $stmtItem = $pdo->prepare(
                'INSERT INTO quick_sale_items (
                    sale_id, prod_id, product_name, unit, qty, unit_price, unit_cost, line_total
                ) VALUES (
                    :sid, :pid, :pname, :unit, :qty, :uprice, :ucost, :ltotal
                )'
            );
            foreach ($lineItems as $li) {
                $stmtItem->execute([
                    ':sid'    => $saleId,
                    ':pid'    => $li['prod_id'],
                    ':pname'  => $li['product_name'],
                    ':unit'   => $li['unit'],
                    ':qty'    => $li['qty'],
                    ':uprice' => $li['unit_price'],
                    ':ucost'  => $li['unit_cost'],
                    ':ltotal' => $li['line_total'],
                ]);
            }

            $pdo->commit();

            $created = self::findById($saleId, $userId);
            if ($created === null) {
                throw new \RuntimeException('Failed to load created quick sale.');
            }
            return $created;
        } catch (\PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ((string)$e->getCode() === '23000') {
                if ($idempotencyKey !== null) {
                    $existing = self::findByIdempotencyKey($userId, $idempotencyKey);
                    if ($existing !== null) {
                        $existing['idempotent_replay'] = true;
                        return $existing;
                    }
                }
                throw new \RuntimeException('Duplicate receipt number or submission.', 0, $e);
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Find a single quick sale with its items, strictly scoped by user_id.
     */
    public static function findById(int $saleId, int $userId): ?array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT qs.*, c.name AS customer_name, c.phone AS customer_phone
             FROM quick_sales qs
             LEFT JOIN customers c ON qs.cust_id = c.cust_id AND c.user_id = qs.user_id
             WHERE qs.sale_id = :sid AND qs.user_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':sid' => $saleId, ':uid' => $userId]);
        $sale = $stmt->fetch();
        if (!$sale) {
            return null;
        }

        $stmtItems = $pdo->prepare(
            'SELECT sale_item_id, sale_id, prod_id, product_name, unit, qty, unit_price, unit_cost, line_total
             FROM quick_sale_items
             WHERE sale_id = :sid
             ORDER BY sale_item_id ASC'
        );
        $stmtItems->execute([':sid' => $saleId]);
        $sale['items'] = $stmtItems->fetchAll();

        return $sale;
    }

    /**
     * Paginate quick sales history for a shop.
     */
    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $pdo = Database::getConnection();
        $page    = max(1, $page);
        $perPage = max(1, min(100, $perPage));

        $where  = ['qs.user_id = :uid'];
        $params = [':uid' => $userId];

        if (!empty($filters['payment_method']) && in_array($filters['payment_method'], self::PAYMENT_METHODS, true)) {
            $where[] = 'qs.payment_method = :pmethod';
            $params[':pmethod'] = $filters['payment_method'];
        }
        if (!empty($filters['status']) && in_array($filters['status'], ['completed', 'voided'], true)) {
            $where[] = 'qs.status = :status';
            $params[':status'] = $filters['status'];
        }
        if (!empty($filters['q'])) {
            $where[] = '(qs.receipt_no LIKE :q1 OR COALESCE(c.name, "") LIKE :q2)';
            $like = '%' . escape_like(trim((string)$filters['q'])) . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        $whereSql = implode(' AND ', $where);

        $stmtCount = $pdo->prepare(
            "SELECT COUNT(*) FROM quick_sales qs
             LEFT JOIN customers c ON qs.cust_id = c.cust_id AND c.user_id = qs.user_id
             WHERE {$whereSql}"
        );
        $stmtCount->execute($params);
        $total = (int)$stmtCount->fetchColumn();

        $totalPages = max(1, (int)ceil($total / $perPage));
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        $stmtRows = $pdo->prepare(
            "SELECT qs.*, c.name AS customer_name,
                    (SELECT COUNT(*) FROM quick_sale_items qsi WHERE qsi.sale_id = qs.sale_id) AS item_count
             FROM quick_sales qs
             LEFT JOIN customers c ON qs.cust_id = c.cust_id AND c.user_id = qs.user_id
             WHERE {$whereSql}
             ORDER BY qs.created_at DESC, qs.sale_id DESC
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

    /**
     * Void a completed quick sale with a required reason.
     * Restores stock exactly once and reverses baki balance if applicable.
     */
    public static function voidSale(int $saleId, int $userId, string $reason): array
    {
        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new \InvalidArgumentException('Void reason is required.');
        }

        $pdo = Database::getConnection();
        $pdo->beginTransaction();

        try {
            $stmtLock = $pdo->prepare(
                'SELECT * FROM quick_sales WHERE sale_id = :sid AND user_id = :uid FOR UPDATE'
            );
            $stmtLock->execute([':sid' => $saleId, ':uid' => $userId]);
            $sale = $stmtLock->fetch();

            if (!$sale) {
                throw new \RuntimeException('Sale not found.');
            }
            if ($sale['status'] === 'voided') {
                throw new \RuntimeException('Sale is already voided.');
            }

            $stmtItems = $pdo->prepare(
                'SELECT prod_id, product_name, unit, qty, unit_cost FROM quick_sale_items WHERE sale_id = :sid'
            );
            $stmtItems->execute([':sid' => $saleId]);
            $items = $stmtItems->fetchAll();

            foreach ($items as $item) {
                $movRes = Product::recordMovement(
                    (int)$item['prod_id'],
                    $userId,
                    'returned',
                    (float)$item['qty'],
                    [
                        'unit'             => (string)$item['unit'],
                        'unit_cost'        => (float)$item['unit_cost'],
                        'reason'           => 'Void Quick Sale ' . $sale['receipt_no'] . ': ' . $cleanReason,
                        'reference_txn_id' => !empty($sale['linked_txn_id']) ? (int)$sale['linked_txn_id'] : null,
                    ]
                );
                if (empty($movRes['success'])) {
                    throw new \RuntimeException('Failed to restore stock for ' . $item['product_name']);
                }
            }

            // If this was a baki sale, record a non-cash reversing payment transaction on the customer's ledger
            if ($sale['payment_method'] === 'baki' && !empty($sale['cust_id']) && bccomp((string)$sale['total_amount'], '0.00', 2) > 0) {
                $txRes = Transaction::record(
                    (int)$sale['cust_id'],
                    $userId,
                    (float)$sale['total_amount'],
                    'payment',
                    'Void Quick Sale ' . $sale['receipt_no'] . ': ' . $cleanReason,
                    [],
                    false,
                    0.0,
                    'credit'
                );
                if (empty($txRes['success'])) {
                    $errKey = (string)($txRes['error_key'] ?? 'error_operation_failed');
                    throw new \RuntimeException('Baki void reversal failed: ' . $errKey);
                }
            }

            $stmtUpd = $pdo->prepare(
                'UPDATE quick_sales
                 SET status = "voided", void_reason = :reason, voided_at = NOW()
                 WHERE sale_id = :sid AND user_id = :uid'
            );
            $stmtUpd->execute([
                ':reason' => substr($cleanReason, 0, 255),
                ':sid'    => $saleId,
                ':uid'    => $userId,
            ]);

            $pdo->commit();

            $updated = self::findById($saleId, $userId);
            if ($updated === null) {
                throw new \RuntimeException('Failed to reload voided sale.');
            }
            return $updated;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fetch Favorite, Frequently Sold, and Recently Sold products for POS counter convenience.
     */
    public static function getConvenienceProducts(int $userId): array
    {
        $pdo = Database::getConnection();

        $stmtFav = $pdo->prepare(
            'SELECT prod_id, name, base_unit, retail_price, stock
             FROM products
             WHERE user_id = :uid AND is_favorite = 1 AND stock > 0
             ORDER BY name ASC
             LIMIT 12'
        );
        $stmtFav->execute([':uid' => $userId]);

        $stmtFreq = $pdo->prepare(
            'SELECT p.prod_id, p.name, p.base_unit, p.retail_price, p.stock, COUNT(*) AS sale_count
             FROM quick_sale_items qsi
             JOIN quick_sales qs ON qsi.sale_id = qs.sale_id
             JOIN products p ON qsi.prod_id = p.prod_id AND p.user_id = qs.user_id
             WHERE qs.user_id = :uid AND qs.status = "completed" AND p.stock > 0
             GROUP BY p.prod_id, p.name, p.base_unit, p.retail_price, p.stock
             ORDER BY sale_count DESC, p.name ASC
             LIMIT 8'
        );
        $stmtFreq->execute([':uid' => $userId]);

        $stmtRecent = $pdo->prepare(
            'SELECT p.prod_id, p.name, p.base_unit, p.retail_price, p.stock, MAX(qs.created_at) AS last_sold_at
             FROM quick_sale_items qsi
             JOIN quick_sales qs ON qsi.sale_id = qs.sale_id
             JOIN products p ON qsi.prod_id = p.prod_id AND p.user_id = qs.user_id
             WHERE qs.user_id = :uid AND qs.status = "completed" AND p.stock > 0
             GROUP BY p.prod_id, p.name, p.base_unit, p.retail_price, p.stock
             ORDER BY last_sold_at DESC
             LIMIT 8'
        );
        $stmtRecent->execute([':uid' => $userId]);

        return [
            'favorites' => $stmtFav->fetchAll(),
            'frequent'  => $stmtFreq->fetchAll(),
            'recent'    => $stmtRecent->fetchAll(),
        ];
    }

    /**
     * Fetch items from a previous completed sale (or the latest sale) for fast repeat sale.
     */
    public static function getLastSaleItems(int $userId, int $saleId = 0): array
    {
        $pdo = Database::getConnection();
        if ($saleId <= 0) {
            $stmtLast = $pdo->prepare(
                'SELECT sale_id FROM quick_sales
                 WHERE user_id = :uid AND status = "completed"
                 ORDER BY created_at DESC, sale_id DESC
                 LIMIT 1'
            );
            $stmtLast->execute([':uid' => $userId]);
            $found = $stmtLast->fetchColumn();
            if ($found === false) {
                return [];
            }
            $saleId = (int)$found;
        }

        $sale = self::findById($saleId, $userId);
        return $sale ? ($sale['items'] ?? []) : [];
    }
}
