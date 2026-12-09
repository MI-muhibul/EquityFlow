<?php
declare(strict_types=1);

/**
 * models/Transaction.php
 * -----------------------------------------------------------------------------
 * Model handling Khata transactions (credit sale / payment).
 *
 * Rules:
 *   - Strictly scoped to the logged-in shop owner (user_id).
 *   - Uses PDO beginTransaction(), commit(), rollBack().
 *   - Runs SELECT ... FOR UPDATE on customers row joined/filtered by user_id.
 *   - If products are provided for a credit sale:
 *       • SELECT prod_id, name, retail_price, cost_price, stock FROM products
 *         WHERE prod_id = :id AND user_id = :uid FOR UPDATE
 *       • Rejects if requested quantity > available stock.
 *       • Deducts stock: UPDATE products SET stock = stock - qty WHERE prod_id = :id AND user_id = :uid
 *       • Computes total transaction amount = sum(qty * retail_price).
 *       • Inserts line items into `sale_items`.
 *   - Validates:
 *       1. amount > 0
 *       2. type is either 'credit' or 'payment'
 *       3. customer must exist and belong to user_id
 *       4. credit sale rejected if (balance + amount) > credit_limit
 *       5. payment rejected if amount > current balance
 *   - Inserts row into `transactions`.
 *   - Updates `customers.balance` scoped to user_id.
 *   - Inserts audit trail row into `ledger_entries` (owner_id = user_id, txn_id).
 *   - All SQL uses PDO prepared statements.
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';

class Transaction
{
    /**
     * Record a transaction (credit sale or payment) with full atomicity.
     * Supports optional itemized product sales for credit transactions.
     *
     * @param int $custId
     * @param int $userId (user_id recording the transaction and owning the customer & products)
     * @param float $directAmount Direct amount entered (ignored if items are provided)
     * @param string $type ('credit' or 'payment')
     * @param string|null $note
     * @param array<int, array{prod_id: int, qty: float}> $items Optional product lines for credit sales
     * @param bool $simulateFailure If true, throws exception before commit to test rollback
     * @return array{success: bool, txn_id: ?int, new_balance: ?float, error_key: ?string, error_params?: array}
     */
    /**
     * Format a numeric value as a 2-decimal string using BCMath HALF_UP rounding.
     */
    private static function decRound2(string $val): string
    {
        if (bccomp($val, '0', 6) >= 0) {
            return bcadd($val, '0.005', 2);
        }
        return bcsub($val, '0.005', 2);
    }

    /**
     * Record a transaction (credit sale or payment) with full atomicity and BCMath precision.
     *
     * @param int $custId
     * @param int $userId (user_id recording the transaction and owning the customer & products)
     * @param float $directAmount Direct amount entered (for non-itemized sales/payments, or discounted total <= subtotal)
     * @param string $type ('credit' or 'payment')
     * @param string|null $note
     * @param array<int, array{prod_id: int, qty: float}> $items Optional product lines for credit sales
     * @param bool $simulateFailure If true, throws exception before commit to test rollback
     * @param float $discount Explicit discount amount for itemized credit sales
     * @return array{success: bool, txn_id: ?int, new_balance: ?float, error_key: ?string, error_params?: array}
     */
    public static function record(
        int $custId,
        int $userId,
        float $directAmount,
        string $type,
        ?string $note = null,
        array $items = [],
        bool $simulateFailure = false,
        float $discount = 0.0,
        string $paymentMethod = ''
    ): array {
        $pmClean = strtolower(trim($paymentMethod));
        if ($pmClean === '') {
            $pmClean = ($type === 'payment') ? 'cash' : 'credit';
        }
        $allowedMethods = ['cash', 'bkash', 'nagad', 'bank', 'other', 'credit'];
        if (!in_array($pmClean, $allowedMethods, true)) {
            $pmClean = ($type === 'payment') ? 'cash' : 'credit';
        }
        // Basic type validation
        if ($type !== 'credit' && $type !== 'payment') {
            return [
                'success'     => false,
                'txn_id'      => null,
                'new_balance' => null,
                'error_key'   => 'error_invalid_txn_type',
            ];
        }

        if ($discount < 0.0) {
            return [
                'success'     => false,
                'txn_id'      => null,
                'new_balance' => null,
                'error_key'   => 'error_discount_invalid',
            ];
        }

        if ($type === 'payment' && !empty($items)) {
            return [
                'success'     => false,
                'txn_id'      => null,
                'new_balance' => null,
                'error_key'   => 'error_payment_no_items',
            ];
        }

        if ($type === 'payment' && $discount > 0.0) {
            return [
                'success'     => false,
                'txn_id'      => null,
                'new_balance' => null,
                'error_key'   => 'error_discount_invalid',
            ];
        }

        $pdo   = Database::getConnection();
        $ownTx = !$pdo->inTransaction();

        try {
            // Begin transactional boundary when not already inside an outer transaction
            if ($ownTx) {
                $pdo->beginTransaction();
            }

            // 1. Lock and validate active customer record for atomic update, strictly scoped to user_id
            $stmtCust = $pdo->prepare(
                'SELECT cust_id, balance, credit_limit FROM customers WHERE cust_id = :id AND user_id = :uid AND deleted_at IS NULL FOR UPDATE'
            );
            $stmtCust->execute([':id' => $custId, ':uid' => $userId]);
            $customer = $stmtCust->fetch();

            if (!$customer) {
                if ($ownTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'success'     => false,
                    'txn_id'      => null,
                    'new_balance' => null,
                    'error_key'   => 'error_customer_not_found',
                ];
            }

            $currentBalanceDec = number_format((float)$customer['balance'], 2, '.', '');
            $creditLimitDec    = number_format((float)$customer['credit_limit'], 2, '.', '');

            // 2. Process itemized products if provided for credit sale
            $processedItems    = [];
            $computedAmountDec = '0.00';

            if ($type === 'credit' && !empty($items)) {
                // Prepare product lock statement scoped to user_id
                $stmtProd = $pdo->prepare(
                    'SELECT prod_id, name, base_unit, retail_price, cost_price, stock FROM products WHERE prod_id = :id AND user_id = :uid FOR UPDATE'
                );
                $stmtStockReduce = $pdo->prepare(
                    'UPDATE products SET stock = stock - :qty WHERE prod_id = :id AND user_id = :uid'
                );

                $mergedItems = [];
                foreach ($items as $item) {
                    $prodId = (int)($item['prod_id'] ?? 0);
                    $qty    = (float)($item['qty'] ?? 0.0);
                    if ($prodId <= 0 || $qty <= 0.0) {
                        continue;
                    }
                    $qtyPart = number_format($qty, 2, '.', '');
                    if (bccomp($qtyPart, '0.00', 2) <= 0) {
                        continue;
                    }
                    $mergedItems[$prodId] = isset($mergedItems[$prodId])
                        ? bcadd($mergedItems[$prodId], $qtyPart, 2)
                        : $qtyPart;
                }
                ksort($mergedItems, SORT_NUMERIC);

                foreach ($mergedItems as $prodId => $qtyDec) {
                    $stmtProd->execute([':id' => $prodId, ':uid' => $userId]);
                    $product = $stmtProd->fetch();

                    // If product does not exist or does not belong to user_id, fail
                    if (!$product) {
                        if ($ownTx && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        return [
                            'success'     => false,
                            'txn_id'      => null,
                            'new_balance' => null,
                            'error_key'   => 'error_product_not_found',
                        ];
                    }

                    $availableStock = (float)$product['stock'];
                    $availDec       = number_format($availableStock, 2, '.', '');

                    // Rule: Reject quantities above available stock
                    if (bccomp($qtyDec, $availDec, 2) > 0) {
                        if ($ownTx && $pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        return [
                            'success'      => false,
                            'txn_id'       => null,
                            'new_balance'  => null,
                            'error_key'    => 'error_stock_insufficient_item',
                            'error_params' => [
                                ':product'   => $product['name'],
                                ':stock'     => (string)$availableStock,
                                ':requested' => $qtyDec,
                            ],
                        ];
                    }

                    $unitPriceDec = number_format((float)$product['retail_price'], 2, '.', '');
                    $unitCostDec  = number_format((float)$product['cost_price'], 2, '.', '');
                    $lineTotalDec = self::decRound2(bcmul($unitPriceDec, $qtyDec, 6));
                    $computedAmountDec = bcadd($computedAmountDec, $lineTotalDec, 2);

                    $newStockDec = bcsub($availDec, $qtyDec, 2);

                    // Reduce stock in DB
                    $stmtStockReduce->execute([
                        ':qty' => $qtyDec,
                        ':id'  => $prodId,
                        ':uid' => $userId,
                    ]);

                    $processedItems[] = [
                        'prod_id'       => $prodId,
                        'qty'           => $qtyDec,
                        'unit_price'    => $unitPriceDec,
                        'unit_cost'     => $unitCostDec,
                        'base_unit'     => (string)($product['base_unit'] ?? 'piece'),
                        'balance_after' => $newStockDec,
                    ];
                }
            }

            // Determine server-verified final amount & discount using BCMath
            $discountDec = number_format($discount, 2, '.', '');
            $directDec   = number_format($directAmount, 2, '.', '');

            if (!empty($processedItems)) {
                // Reject any attempt to bill more than the server-calculated subtotal
                if (bccomp($directDec, '0.00', 2) > 0 && bccomp($directDec, $computedAmountDec, 2) > 0) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'     => false,
                        'txn_id'      => null,
                        'new_balance' => null,
                        'error_key'   => 'error_amount_exceeds_subtotal',
                    ];
                }

                // Reject discount exceeding product subtotal
                if (bccomp($discountDec, $computedAmountDec, 2) > 0) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'     => false,
                        'txn_id'      => null,
                        'new_balance' => null,
                        'error_key'   => 'error_discount_exceeds_subtotal',
                    ];
                }

                // If explicit discount is 0 and directAmount < subtotal, treat difference as discount
                if (bccomp($discountDec, '0.00', 2) === 0 && bccomp($directDec, '0.00', 2) > 0 && bccomp($directDec, $computedAmountDec, 2) < 0) {
                    $discountDec = bcsub($computedAmountDec, $directDec, 2);
                }

                $finalDec = bcsub($computedAmountDec, $discountDec, 2);
            } else {
                if (bccomp($discountDec, '0.00', 2) > 0) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'     => false,
                        'txn_id'      => null,
                        'new_balance' => null,
                        'error_key'   => 'error_discount_invalid',
                    ];
                }
                $finalDec = $directDec;
            }

            // Rule: amount > 0
            if (bccomp($finalDec, '0.00', 2) <= 0) {
                if ($ownTx && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                return [
                    'success'     => false,
                    'txn_id'      => null,
                    'new_balance' => null,
                    'error_key'   => 'error_amount_positive',
                ];
            }

            // 3. Validate credit limits or payment limits
            if ($type === 'credit') {
                $newBalanceDec = bcadd($currentBalanceDec, $finalDec, 2);

                // Rule: credit sale rejected if new balance would exceed credit_limit
                if (bccomp($creditLimitDec, '0.00', 2) > 0 && bccomp($newBalanceDec, $creditLimitDec, 2) > 0) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'     => false,
                        'txn_id'      => null,
                        'new_balance' => null,
                        'error_key'   => 'error_credit_limit',
                    ];
                }
            } else { // payment
                // Rule: payment cannot exceed current balance
                if (bccomp($finalDec, $currentBalanceDec, 2) > 0) {
                    if ($ownTx && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    return [
                        'success'     => false,
                        'txn_id'      => null,
                        'new_balance' => null,
                        'error_key'   => 'error_payment_exceeds_balance',
                    ];
                }

                $newBalanceDec = bcsub($currentBalanceDec, $finalDec, 2);
            }

            // 4. Insert transaction row
            $sqlTxn = 'INSERT INTO transactions (cust_id, amount, discount_amount, type, payment_method, note, created_at)
                       VALUES (:cust_id, :amount, :discount_amount, :type, :pmethod, :note, NOW())';
            $stmtTxn = $pdo->prepare($sqlTxn);
            $stmtTxn->execute([
                ':cust_id'         => $custId,
                ':amount'          => $finalDec,
                ':discount_amount' => $discountDec,
                ':type'            => $type,
                ':pmethod'         => $pmClean,
                ':note'            => $note !== null && trim($note) !== '' ? trim($note) : null,
            ]);

            $txnId = (int)$pdo->lastInsertId();

            // 5. Insert sale_items if items were processed
            if (!empty($processedItems)) {
                // Scale unit_price proportionally if discounted so SUM(unit_price * qty) === finalDec
                if (bccomp($discountDec, '0.00', 2) > 0 && bccomp($computedAmountDec, '0.00', 2) > 0) {
                    $ratio    = bcdiv($finalDec, $computedAmountDec, 8);
                    $count    = count($processedItems);
                    $sumSoFar = '0.00';

                    for ($idx = 0; $idx < $count; $idx++) {
                        $qtyDec = $processedItems[$idx]['qty'];
                        if ($idx < $count - 1) {
                            $scaledUnit = self::decRound2(bcmul($processedItems[$idx]['unit_price'], $ratio, 6));
                            $processedItems[$idx]['unit_price'] = $scaledUnit;
                            $sumSoFar = bcadd($sumSoFar, self::decRound2(bcmul($scaledUnit, $qtyDec, 6)), 2);
                        } else {
                            $remaining = bcsub($finalDec, $sumSoFar, 2);
                            if (bccomp($remaining, '0.00', 2) < 0) {
                                $remaining = '0.00';
                            }
                            $processedItems[$idx]['unit_price'] = bccomp($qtyDec, '0.00', 2) > 0
                                ? self::decRound2(bcdiv($remaining, $qtyDec, 6))
                                : '0.00';
                        }
                    }
                }

                $sqlSaleItem = 'INSERT INTO sale_items (txn_id, prod_id, qty, unit_price, unit_cost)
                                VALUES (:txn_id, :prod_id, :qty, :unit_price, :unit_cost)';
                $stmtSaleItem = $pdo->prepare($sqlSaleItem);

                $sqlInvMov = 'INSERT INTO inventory_movements (
                                  user_id, prod_id, movement_type, qty_change, balance_after,
                                  unit, input_qty, conversion_factor, unit_cost, reason, reference_txn_id, created_at
                              ) VALUES (
                                  :uid, :pid, "sold", :qty_change, :bal_after,
                                  :unit, :in_qty, 1.0000, :cost, "Credit sale", :ref_txn, NOW()
                              )';
                $stmtInvMov = $pdo->prepare($sqlInvMov);

                foreach ($processedItems as $pItem) {
                    $stmtSaleItem->execute([
                        ':txn_id'     => $txnId,
                        ':prod_id'    => $pItem['prod_id'],
                        ':qty'        => $pItem['qty'],
                        ':unit_price' => $pItem['unit_price'],
                        ':unit_cost'  => $pItem['unit_cost'],
                    ]);

                    $stmtInvMov->execute([
                        ':uid'        => $userId,
                        ':pid'        => $pItem['prod_id'],
                        ':qty_change' => '-' . $pItem['qty'],
                        ':bal_after'  => $pItem['balance_after'],
                        ':unit'       => $pItem['base_unit'],
                        ':in_qty'     => $pItem['qty'],
                        ':cost'       => $pItem['unit_cost'],
                        ':ref_txn'    => $txnId,
                    ]);
                }
            }

            // 6. Update customer balance (scoped to user_id)
            $sqlUpd = 'UPDATE customers SET balance = :new_balance WHERE cust_id = :id AND user_id = :uid';
            $stmtUpd = $pdo->prepare($sqlUpd);
            $stmtUpd->execute([
                ':new_balance' => $newBalanceDec,
                ':id'          => $custId,
                ':uid'         => $userId,
            ]);

            // 7. Insert audit ledger_entries row
            $sqlLedger = 'INSERT INTO ledger_entries (owner_id, txn_id, created_at)
                          VALUES (:owner_id, :txn_id, NOW())';
            $stmtLedger = $pdo->prepare($sqlLedger);
            $stmtLedger->execute([
                ':owner_id' => $userId,
                ':txn_id'   => $txnId,
            ]);

            // Simulation check for rollback testing
            if ($simulateFailure) {
                throw new RuntimeException('SIMULATED_TRANSACTION_FAILURE');
            }

            // Commit all changes atomically
            if ($ownTx) {
                $pdo->commit();
            }

            return [
                'success'     => true,
                'txn_id'      => $txnId,
                'new_balance' => (float)$newBalanceDec,
                'error_key'   => null,
            ];

        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [
                'success'     => false,
                'txn_id'      => null,
                'new_balance' => null,
                'error_key'   => $e->getMessage() === 'SIMULATED_TRANSACTION_FAILURE'
                                    ? 'SIMULATED_TRANSACTION_FAILURE'
                                    : 'error_db_error',
            ];
        }
    }

    /**
     * Reconcile a customer's stored balance against their transaction ledger
     * and verify 1-to-1 ledger_entries audit coverage.
     *
     * @param int $custId
     * @param int $userId
     * @return array{balanced: bool, stored_balance: string, ledger_balance: string, txn_count: int, ledger_count: int}
     */
    public static function reconcileCustomerBalance(int $custId, int $userId): array
    {
        $pdo = Database::getConnection();

        $stmtCust = $pdo->prepare('SELECT balance FROM customers WHERE cust_id = :id AND user_id = :uid LIMIT 1');
        $stmtCust->execute([':id' => $custId, ':uid' => $userId]);
        $stored = number_format((float)($stmtCust->fetchColumn() ?: 0.0), 2, '.', '');

        $stmtLedger = $pdo->prepare("
            SELECT
                COALESCE(SUM(CASE WHEN t.type = 'credit' THEN t.amount ELSE -t.amount END), 0.00) AS net_balance,
                COUNT(t.txn_id) AS txn_count,
                COUNT(le.ledger_id) AS ledger_count
            FROM transactions t
            JOIN customers c ON t.cust_id = c.cust_id
            LEFT JOIN ledger_entries le ON le.txn_id = t.txn_id AND le.owner_id = c.user_id
            WHERE t.cust_id = :id AND c.user_id = :uid
        ");
        $stmtLedger->execute([':id' => $custId, ':uid' => $userId]);
        $row = $stmtLedger->fetch();

        $ledgerBal   = number_format((float)($row['net_balance'] ?? 0.0), 2, '.', '');
        $txnCount    = (int)($row['txn_count'] ?? 0);
        $ledgerCount = (int)($row['ledger_count'] ?? 0);

        return [
            'balanced'       => bccomp($stored, $ledgerBal, 2) === 0 && $txnCount === $ledgerCount,
            'stored_balance' => $stored,
            'ledger_balance' => $ledgerBal,
            'txn_count'      => $txnCount,
            'ledger_count'   => $ledgerCount,
        ];
    }

    // =========================================================================
    // paginate() — filtered list with 20-per-page pagination, scoped to user
    // =========================================================================
    /**
     * Return a page of transactions matching optional filters, scoped to user_id.
     *
     * @param int   $userId
     * @param array $filters
     * @param int   $page
     * @param int   $perPage
     * @return array{items: array, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20): array
    {
        $pdo  = Database::getConnection();
        $page = max(1, $page);

        $where  = ['c.user_id = :uid'];
        $params = [':uid' => $userId];

        $startDate = trim((string)($filters['start_date'] ?? ''));
        $endDate   = trim((string)($filters['end_date']   ?? ''));
        $custId    = (int) ($filters['cust_id'] ?? 0);
        $type      = trim((string)($filters['type'] ?? ''));

        if ($startDate !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $startDate, $sm) && checkdate((int)$sm[2], (int)$sm[3], (int)$sm[1])) {
            $where[]               = 't.created_at >= :start_date';
            $params[':start_date'] = $startDate . ' 00:00:00';
        }
        if ($endDate !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $endDate, $em) && checkdate((int)$em[2], (int)$em[3], (int)$em[1])) {
            $where[]             = 't.created_at <= :end_date';
            $params[':end_date'] = $endDate . ' 23:59:59';
        }
        if ($custId > 0) {
            $where[]            = 't.cust_id = :cust_id';
            $params[':cust_id'] = $custId;
        }
        if ($type === 'credit' || $type === 'payment') {
            $where[]        = 't.type = :type';
            $params[':type'] = $type;
        }

        $whereSQL = 'WHERE ' . implode(' AND ', $where);

        // COUNT scoped through customers.user_id
        $countStmt = $pdo->prepare(
            "SELECT COUNT(*) FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             {$whereSQL}"
        );
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        // Page of rows — JOIN customers for display, scoped to user_id
        $listStmt = $pdo->prepare(
            "SELECT t.*, c.name AS customer_name, c.phone AS customer_phone
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             {$whereSQL}
             ORDER BY t.txn_id DESC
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

    /**
     * Get recent transactions with customer details scoped to user_id.
     *
     * @param int $userId
     * @param int $limit
     * @return array
     */
    public static function all(int $userId, int $limit = 50): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT t.*, c.name AS customer_name, c.phone AS customer_phone
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE c.user_id = :uid
             ORDER BY t.txn_id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Get transactions for a specific customer with running balance computed,
     * verifying that the customer belongs to the user.
     * Returned newest first.
     *
     * @param int $custId
     * @param int $userId
     * @return array
     */
    public static function findByCustomerWithRunningBalance(int $custId, int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT t.*
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE t.cust_id = :id AND c.user_id = :uid
             ORDER BY t.txn_id ASC'
        );
        $stmt->execute([':id' => $custId, ':uid' => $userId]);
        $rows = $stmt->fetchAll();

        $running = 0.0;
        foreach ($rows as &$row) {
            $amt = (float)$row['amount'];
            if ($row['type'] === 'credit') {
                $running += $amt;
            } else {
                $running -= $amt;
            }
            $row['running_balance'] = round($running, 2);
        }
        unset($row);

        // Reverse to display newest first
        return array_reverse($rows);
    }

    /**
     * Find a single transaction by primary ID, scoped to user_id via customers.
     *
     * @param int $txnId
     * @param int $userId
     * @return array|false
     */
    public static function findById(int $txnId, int $userId): array|false
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT t.*, c.name AS customer_name, c.phone AS customer_phone, c.address AS customer_address, c.balance, c.credit_limit
             FROM transactions t
             JOIN customers c ON t.cust_id = c.cust_id
             WHERE t.txn_id = :id AND c.user_id = :uid
             LIMIT 1'
        );
        $stmt->execute([':id' => $txnId, ':uid' => $userId]);
        $txn = $stmt->fetch();

        if (!$txn) {
            return false;
        }

        // Calculate balance after this transaction occurred
        $stmtBal = $pdo->prepare(
            "SELECT 
                COALESCE(SUM(CASE WHEN t2.type = 'credit' THEN t2.amount ELSE -t2.amount END), 0.00) AS balance_after
             FROM transactions t2
             JOIN customers c ON t2.cust_id = c.cust_id
             WHERE t2.cust_id = :cust_id AND c.user_id = :uid AND t2.txn_id <= :txn_id"
        );
        $stmtBal->execute([
            ':cust_id' => $txn['cust_id'],
            ':uid'     => $userId,
            ':txn_id'  => $txn['txn_id'],
        ]);
        $txn['balance_after'] = (float)$stmtBal->fetchColumn();

        return $txn;
    }
}
