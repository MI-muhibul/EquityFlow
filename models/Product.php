<?php
declare(strict_types=1);

/**
 * models/Product.php
 * -----------------------------------------------------------------------------
 * Data-access layer for the `products` table.
 *
 * Rules:
 *   - 100% PDO prepared statements — no string interpolation in SQL queries.
 *   - Every query is strictly scoped to `user_id`.
 *   - Non-negative validation for prices, stock, and min_stock.
 *   - Unique product name checking per user (UNIQUE KEY uq_user_product_name).
 *   - Status calculation in PHP:
 *       • stock = 0           => 'out_of_stock' (Out of Stock)
 *       • stock <= min_stock  => 'low_stock'    (Low Stock)
 *       • otherwise           => 'in_stock'     (In Stock)
 * -----------------------------------------------------------------------------
 */

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/input.php';

class Product
{
    public const SUPPORTED_UNITS = [
        'piece',
        'packet',
        'dozen',
        'kg',
        'g',
        'litre',
        'ml',
        'carton',
    ];

    public const MOVEMENT_TYPES = [
        'opening',
        'received',
        'sold',
        'damaged',
        'expired',
        'adjustment',
        'returned',
    ];

    /**
     * Convert an input quantity from a purchase/entry unit into the product's base unit.
     * Supports standard metric/count pairs (kg<->g, litre<->ml, dozen<->piece) and
     * custom pack factors (e.g. 1 carton = 24 packets).
     *
     * @return array{qty: float, factor: float}|null
     */
    public static function convertToBaseUnit(
        float $inputQty,
        string $fromUnit,
        string $baseUnit,
        float $customFactor = 1.0
    ): ?array {
        if ($inputQty < 0.0 || !in_array($fromUnit, self::SUPPORTED_UNITS, true) || !in_array($baseUnit, self::SUPPORTED_UNITS, true)) {
            return null;
        }

        if ($fromUnit === $baseUnit) {
            return ['qty' => round($inputQty, 2), 'factor' => 1.0];
        }

        $standardFactors = [
            'dozen->piece' => '12',
            'piece->dozen' => '0.08333333',
            'kg->g'        => '1000',
            'g->kg'        => '0.001',
            'litre->ml'    => '1000',
            'ml->litre'    => '0.001',
        ];

        $pairKey = $fromUnit . '->' . $baseUnit;
        if (isset($standardFactors[$pairKey])) {
            $factorStr = $standardFactors[$pairKey];
        } elseif ($customFactor > 0.0) {
            $factorStr = number_format($customFactor, 4, '.', '');
        } else {
            return null;
        }

        $qtyStr  = number_format($inputQty, 4, '.', '');
        $resStr  = bcmul($qtyStr, $factorStr, 4);
        $rounded = (float)bcadd($resStr, '0.005', 2);

        return ['qty' => $rounded, 'factor' => (float)$factorStr];
    }

    /**
     * Standard pre-defined retail categories for grocery/retail shops in Bangladesh.
     */
    public const PREDEFINED_CATEGORIES = [
        'মুদি / Grocery',
        'তেল / Cooking Oil',
        'ডাল / Pulses',
        'চাল ও আটা / Rice & Flour',
        'মসলা / Spices',
        'চা ও পানীয় / Beverage',
        'দুগ্ধজাত / Dairy',
        'প্রসাধন / Toiletries',
        'পরিচ্ছন্নতা / Cleaning',
        'স্ন্যাক্স ও বিস্কুট / Snacks & Biscuits',
        'ওষুধ ও স্বাস্থ্য / Medicine & Health',
        'স্টেশনারি / Stationery',
    ];

    /**
     * Compute stock status for a product row in PHP.
     *
     * @param float $stock
     * @param float $minStock
     * @return array{key: string, badge_class: string}
     */
    public static function computeStatus(float $stock, float $minStock): array
    {
        if ($stock <= 0.0) {
            return [
                'key'         => 'status_out_of_stock',
                'badge_class' => 'badge-red',
            ];
        }

        if ($stock <= $minStock) {
            return [
                'key'         => 'status_low_stock',
                'badge_class' => 'badge-yellow',
            ];
        }

        return [
            'key'         => 'status_in_stock',
            'badge_class' => 'badge-green',
        ];
    }

    /**
     * Compute profit per unit (retail - cost) and margin percentage.
     *
     * @param float $retailPrice
     * @param float $costPrice
     * @return array{
     *     profit_per_unit: float,
     *     margin_pct: float,
     *     is_loss: bool
     * }
     */
    public static function computeProfitMetrics(float $retailPrice, float $costPrice): array
    {
        $profit = round($retailPrice - $costPrice, 2);
        $isLoss = ($retailPrice < $costPrice);

        // Margin calculation: (Profit / Retail Price) * 100
        if ($retailPrice > 0.0) {
            $margin = round(($profit / $retailPrice) * 100.0, 2);
        } else {
            $margin = 0.0;
        }

        return [
            'profit_per_unit' => $profit,
            'margin_pct'      => $margin,
            'is_loss'         => $isLoss,
        ];
    }

    // =========================================================================
    // paginate() — filtered list with 20-per-page pagination scoped to user
    // =========================================================================
    /**
     * Return a page of products matching optional filters, scoped to the user.
     *
     * Filters accepted (all optional):
     *   'name'     – partial match on products.name
     *   'category' – exact match on products.category
     *   'status'   – 'in_stock' | 'low_stock' | 'out_of_stock'
     *
     * @param int   $userId
     * @param array $filters
     * @param int   $page
     * @param int   $perPage
     * @return array{items: array, total: int, page: int, per_page: int, total_pages: int}
     */
    public static function paginate(int $userId, array $filters = [], int $page = 1, int $perPage = 20, ?int $knownTotal = null): array
    {
        $pdo  = Database::getConnection();
        $page = max(1, $page);

        $where  = ['user_id = :uid'];
        $params = [':uid' => $userId];

        $name     = trim($filters['name']     ?? '');
        $category = trim($filters['category'] ?? '');
        $status   = trim($filters['status']   ?? '');

        if ($name !== '') {
            $like             = '%' . escape_like($name) . '%';
            $where[]          = '(name LIKE :name1 OR sku LIKE :name2 OR barcode LIKE :name3)';
            $params[':name1'] = $like;
            $params[':name2'] = $like;
            $params[':name3'] = $like;
        }
        if ($category !== '') {
            $where[]             = 'category = :category';
            $params[':category'] = $category;
        }
        // Map stock-status filter to SQL expression
        if ($status === 'out_of_stock') {
            $where[] = 'stock <= 0';
        } elseif ($status === 'low_stock') {
            $where[] = 'stock > 0 AND stock <= min_stock';
        } elseif ($status === 'in_stock') {
            $where[] = 'stock > min_stock';
        }

        $whereSQL = 'WHERE ' . implode(' AND ', $where);

        // COUNT scoped to user_id (skip when caller already has unfiltered total_skus)
        if ($knownTotal !== null && $name === '' && $category === '' && $status === '') {
            $total = $knownTotal;
        } else {
            $countStmt = $pdo->prepare("SELECT COUNT(*) FROM products {$whereSQL}");
            $countStmt->execute($params);
            $total = (int) $countStmt->fetchColumn();
        }

        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        $page       = min($page, $totalPages);
        $offset     = ($page - 1) * $perPage;

        // Page rows scoped to user_id
        $listStmt = $pdo->prepare(
            "SELECT * FROM products {$whereSQL}
             ORDER BY category ASC, name ASC
             LIMIT {$perPage} OFFSET {$offset}"
        );
        $listStmt->execute($params);
        $rows = $listStmt->fetchAll();

        // Attach computed metrics
        foreach ($rows as &$row) {
            $row['status_info']    = self::computeStatus((float)$row['stock'], (float)$row['min_stock']);
            $row['profit_metrics'] = self::computeProfitMetrics((float)$row['retail_price'], (float)$row['cost_price']);
        }
        unset($row);

        return [
            'items'       => $rows,
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Fetch all distinct product categories for the user's inventory.
     *
     * @param int $userId
     * @return array<string>
     */
    public static function allCategories(int $userId): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT DISTINCT category FROM products WHERE user_id = :uid ORDER BY category ASC');
        $stmt->execute([':uid' => $userId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /**
     * Fetch all products belonging to the specified user.
     *
     * @param int $userId
     * @return array
     */
    public static function all(int $userId): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM products WHERE user_id = :uid ORDER BY category ASC, name ASC');
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            $row['status_info']    = self::computeStatus((float)$row['stock'], (float)$row['min_stock']);
            $row['profit_metrics'] = self::computeProfitMetrics((float)$row['retail_price'], (float)$row['cost_price']);
        }
        unset($row);

        return $rows;
    }

    /**
     * Find a single product by primary key prod_id and user_id.
     * Returns false if the product does not exist or belongs to another user.
     *
     * @param int $prodId
     * @param int $userId
     * @return array|false
     */
    public static function findById(int $prodId, int $userId): array|false
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM products WHERE prod_id = :id AND user_id = :uid LIMIT 1');
        $stmt->execute([':id' => $prodId, ':uid' => $userId]);
        $row = $stmt->fetch();

        if ($row) {
            $row['status_info']    = self::computeStatus((float)$row['stock'], (float)$row['min_stock']);
            $row['profit_metrics'] = self::computeProfitMetrics((float)$row['retail_price'], (float)$row['cost_price']);
        }

        return $row;
    }

    /**
     * Fetch profit history from sale_items for this product, verified against user_id.
     *
     * @param int $prodId
     * @param int $userId
     * @return array
     */
    public static function getSaleProfitHistory(int $prodId, int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT s.item_id, s.txn_id, s.qty, s.unit_price, s.unit_cost, t.created_at
             FROM sale_items s
             JOIN transactions t ON s.txn_id = t.txn_id
             JOIN products p ON s.prod_id = p.prod_id
             WHERE s.prod_id = :prod_id AND p.user_id = :uid
             ORDER BY t.created_at ASC, s.item_id ASC'
        );
        $stmt->execute([':prod_id' => $prodId, ':uid' => $userId]);
        $rows = $stmt->fetchAll();

        $history = [];
        foreach ($rows as $r) {
            $qty = (float)$r['qty'];
            $price = (float)$r['unit_price'];
            $cost = (float)$r['unit_cost'];
            $unitProfit = round($price - $cost, 2);
            $totalProfit = round($unitProfit * $qty, 2);

            $history[] = [
                'item_id'      => (int)$r['item_id'],
                'txn_id'       => (int)$r['txn_id'],
                'qty'          => $qty,
                'unit_price'   => $price,
                'unit_cost'    => $cost,
                'unit_profit'  => $unitProfit,
                'total_profit' => $totalProfit,
                'created_at'   => (string)$r['created_at'],
            ];
        }

        return $history;
    }

    /**
     * Check whether a product name is already taken for the given user.
     *
     * @param string $name
     * @param int $userId
     * @param int $excludeId
     * @return bool True if name exists on a different record for this user
     */
    public static function nameExists(string $name, int $userId, int $excludeId = 0): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM products
             WHERE user_id = :uid AND LOWER(TRIM(name)) = LOWER(TRIM(:name)) AND prod_id != :exclude'
        );
        $stmt->execute([
            ':uid'     => $userId,
            ':name'    => $name,
            ':exclude' => $excludeId,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Check whether a SKU is already taken for the given user (ignores empty SKU).
     */
    public static function skuExists(string $sku, int $userId, int $excludeId = 0): bool
    {
        $clean = trim($sku);
        if ($clean === '') {
            return false;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM products
             WHERE user_id = :uid AND LOWER(TRIM(sku)) = LOWER(:sku) AND prod_id != :exclude'
        );
        $stmt->execute([
            ':uid'     => $userId,
            ':sku'     => $clean,
            ':exclude' => $excludeId,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Insert a new product into inventory with user_id and record initial opening movement.
     */
    public static function create(
        int     $userId,
        string  $name,
        string  $category,
        float   $retailPrice,
        float   $costPrice,
        float   $stock,
        float   $minStock,
        ?string $sku = null,
        ?string $barcode = null,
        string  $baseUnit = 'piece',
        float   $reorderLevel = 10.0,
        ?int    $supplierId = null
    ): int {
        $pdo       = Database::getConnection();
        $unit      = in_array($baseUnit, self::SUPPORTED_UNITS, true) ? $baseUnit : 'piece';
        $skuClean  = ($sku !== null && trim($sku) !== '') ? trim($sku) : null;
        $barClean  = ($barcode !== null && trim($barcode) !== '') ? trim($barcode) : null;
        $supClean  = ($supplierId !== null && $supplierId > 0) ? $supplierId : null;

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $sql = 'INSERT INTO products (
                        user_id, supplier_id, name, sku, barcode, category, base_unit,
                        retail_price, cost_price, stock, min_stock, reorder_level, created_at
                    ) VALUES (
                        :uid, :supplier_id, :name, :sku, :barcode, :category, :base_unit,
                        :retail_price, :cost_price, :stock, :min_stock, :reorder_level, NOW()
                    )';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':uid'           => $userId,
                ':supplier_id'   => $supClean,
                ':name'          => trim($name),
                ':sku'           => $skuClean,
                ':barcode'       => $barClean,
                ':category'      => trim($category),
                ':base_unit'     => $unit,
                ':retail_price'  => $retailPrice,
                ':cost_price'    => $costPrice,
                ':stock'         => $stock,
                ':min_stock'     => $minStock,
                ':reorder_level' => $reorderLevel,
            ]);

            $prodId = (int)$pdo->lastInsertId();

            if ($stock > 0.0) {
                $stmtMov = $pdo->prepare(
                    'INSERT INTO inventory_movements (
                        user_id, prod_id, movement_type, qty_change, balance_after,
                        unit, input_qty, conversion_factor, unit_cost, reason, created_at
                    ) VALUES (
                        :uid, :pid, "opening", :qty, :bal,
                        :unit, :in_qty, 1.0000, :cost, "Opening stock", NOW()
                    )'
                );
                $stmtMov->execute([
                    ':uid'    => $userId,
                    ':pid'    => $prodId,
                    ':qty'    => number_format($stock, 2, '.', ''),
                    ':bal'    => number_format($stock, 2, '.', ''),
                    ':unit'   => $unit,
                    ':in_qty' => number_format($stock, 2, '.', ''),
                    ':cost'   => number_format($costPrice, 2, '.', ''),
                ]);
            }

            if ($ownTx) {
                $pdo->commit();
            }
            return $prodId;
        } catch (\Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update an existing product's catalog details (preserving stock unless explicitly adjusted via movements).
     */
    public static function update(
        int     $prodId,
        int     $userId,
        string  $name,
        string  $category,
        float   $retailPrice,
        float   $costPrice,
        float   $stock,
        float   $minStock,
        ?string $sku = null,
        ?string $barcode = null,
        string  $baseUnit = 'piece',
        float   $reorderLevel = 10.0
    ): void {
        $pdo      = Database::getConnection();
        $unit     = in_array($baseUnit, self::SUPPORTED_UNITS, true) ? $baseUnit : 'piece';
        $skuClean = ($sku !== null && trim($sku) !== '') ? trim($sku) : null;
        $barClean = ($barcode !== null && trim($barcode) !== '') ? trim($barcode) : null;

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $stmtCur = $pdo->prepare('SELECT stock FROM products WHERE prod_id = :id AND user_id = :uid FOR UPDATE');
            $stmtCur->execute([':id' => $prodId, ':uid' => $userId]);
            $prevStock = $stmtCur->fetchColumn();

            $sql = 'UPDATE products
                    SET name = :name,
                        sku = :sku,
                        barcode = :barcode,
                        category = :category,
                        base_unit = :base_unit,
                        retail_price = :retail_price,
                        cost_price = :cost_price,
                        stock = :stock,
                        min_stock = :min_stock,
                        reorder_level = :reorder_level
                    WHERE prod_id = :id AND user_id = :uid';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':name'          => trim($name),
                ':sku'           => $skuClean,
                ':barcode'       => $barClean,
                ':category'      => trim($category),
                ':base_unit'     => $unit,
                ':retail_price'  => $retailPrice,
                ':cost_price'    => $costPrice,
                ':stock'         => $stock,
                ':min_stock'     => $minStock,
                ':reorder_level' => $reorderLevel,
                ':id'            => $prodId,
                ':uid'           => $userId,
            ]);

            if ($prevStock !== false) {
                $diff = bcsub(number_format($stock, 2, '.', ''), number_format((float)$prevStock, 2, '.', ''), 2);
                if (bccomp($diff, '0.00', 2) !== 0) {
                    $stmtMov = $pdo->prepare(
                        'INSERT INTO inventory_movements (
                            user_id, prod_id, movement_type, qty_change, balance_after,
                            unit, input_qty, conversion_factor, unit_cost, reason, created_at
                        ) VALUES (
                            :uid, :pid, "adjustment", :qty, :bal,
                            :unit, :in_qty, 1.0000, :cost, "Product edit stock adjustment", NOW()
                        )'
                    );
                    $stmtMov->execute([
                        ':uid'    => $userId,
                        ':pid'    => $prodId,
                        ':qty'    => $diff,
                        ':bal'    => number_format($stock, 2, '.', ''),
                        ':unit'   => $unit,
                        ':in_qty' => number_format(abs((float)$diff), 2, '.', ''),
                        ':cost'   => number_format($costPrice, 2, '.', ''),
                    ]);
                }
            }

            if ($ownTx) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Atomically record an inventory movement and update products.stock.
     * Prevents negative stock unless $meta['allow_negative'] === true.
     *
     * @return array{success: bool, balance_after?: float, movement_id?: int, error_key?: string}
     */
    public static function recordMovement(
        int    $prodId,
        int    $userId,
        string $movementType,
        float  $qtyInBaseUnit,
        array  $meta = []
    ): array {
        if (!in_array($movementType, self::MOVEMENT_TYPES, true)) {
            return ['success' => false, 'error_key' => 'error_invalid_input'];
        }

        $pdo   = Database::getConnection();
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            $stmtLock = $pdo->prepare(
                'SELECT stock, base_unit, cost_price FROM products WHERE prod_id = :id AND user_id = :uid FOR UPDATE'
            );
            $stmtLock->execute([':id' => $prodId, ':uid' => $userId]);
            $prod = $stmtLock->fetch();

            if (!$prod) {
                if ($ownTx) $pdo->rollBack();
                return ['success' => false, 'error_key' => 'error_product_not_found'];
            }

            $currentDec = number_format((float)$prod['stock'], 2, '.', '');
            $qtyDec     = number_format(abs($qtyInBaseUnit), 2, '.', '');

            if (in_array($movementType, ['opening', 'received', 'returned'], true)) {
                if (bccomp($qtyDec, '0.00', 2) <= 0) {
                    if ($ownTx) $pdo->rollBack();
                    return ['success' => false, 'error_key' => 'error_invalid_number'];
                }
                $deltaDec = $qtyDec;
            } elseif (in_array($movementType, ['sold', 'damaged', 'expired'], true)) {
                if (bccomp($qtyDec, '0.00', 2) <= 0) {
                    if ($ownTx) $pdo->rollBack();
                    return ['success' => false, 'error_key' => 'error_invalid_number'];
                }
                $deltaDec = '-' . $qtyDec;
            } else {
                // 'adjustment': supports signed delta or explicit mode='set'
                if (($meta['mode'] ?? '') === 'set') {
                    $targetDec = number_format($qtyInBaseUnit, 2, '.', '');
                    $deltaDec  = bcsub($targetDec, $currentDec, 2);
                } else {
                    $deltaDec = number_format($qtyInBaseUnit, 2, '.', '');
                }
            }

            $newBalanceDec = bcadd($currentDec, $deltaDec, 2);
            $allowNegative = !empty($meta['allow_negative']);
            if (!$allowNegative && bccomp($newBalanceDec, '0.00', 2) < 0) {
                if ($ownTx) $pdo->rollBack();
                return ['success' => false, 'error_key' => 'error_stock_negative_blocked'];
            }

            $stmtUpd = $pdo->prepare('UPDATE products SET stock = :stock WHERE prod_id = :id AND user_id = :uid');
            $stmtUpd->execute([
                ':stock' => $newBalanceDec,
                ':id'    => $prodId,
                ':uid'   => $userId,
            ]);

            $unit       = !empty($meta['unit']) ? (string)$meta['unit'] : (string)$prod['base_unit'];
            $inputQty   = isset($meta['input_qty']) ? number_format((float)$meta['input_qty'], 2, '.', '') : number_format(abs((float)$deltaDec), 2, '.', '');
            $convFactor = isset($meta['conversion_factor']) ? number_format((float)$meta['conversion_factor'], 4, '.', '') : '1.0000';
            $unitCost   = isset($meta['unit_cost']) ? number_format((float)$meta['unit_cost'], 2, '.', '') : number_format((float)$prod['cost_price'], 2, '.', '');
            $batchNo    = !empty($meta['batch_no']) ? trim((string)$meta['batch_no']) : null;
            $expiryDate = !empty($meta['expiry_date']) ? trim((string)$meta['expiry_date']) : null;
            $reason     = !empty($meta['reason']) ? trim((string)$meta['reason']) : null;
            $refTxnId   = !empty($meta['reference_txn_id']) ? (int)$meta['reference_txn_id'] : null;

            $stmtMov = $pdo->prepare(
                'INSERT INTO inventory_movements (
                    user_id, prod_id, movement_type, qty_change, balance_after,
                    unit, input_qty, conversion_factor, unit_cost, batch_no,
                    expiry_date, reason, reference_txn_id, created_at
                ) VALUES (
                    :uid, :pid, :mtype, :qty_change, :bal_after,
                    :unit, :in_qty, :conv, :cost, :batch,
                    :expiry, :reason, :ref_txn, NOW()
                )'
            );
            $stmtMov->execute([
                ':uid'        => $userId,
                ':pid'        => $prodId,
                ':mtype'      => $movementType,
                ':qty_change' => $deltaDec,
                ':bal_after'  => $newBalanceDec,
                ':unit'       => $unit,
                ':in_qty'     => $inputQty,
                ':conv'       => $convFactor,
                ':cost'       => $unitCost,
                ':batch'      => $batchNo,
                ':expiry'     => $expiryDate,
                ':reason'     => $reason,
                ':ref_txn'    => $refTxnId,
            ]);

            $movementId = (int)$pdo->lastInsertId();

            if ($ownTx) {
                $pdo->commit();
            }

            return [
                'success'       => true,
                'balance_after' => (float)$newBalanceDec,
                'movement_id'   => $movementId,
            ];
        } catch (\Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Update stock to an exact non-negative value while logging an adjustment movement.
     */
    public static function updateStock(int $prodId, int $userId, float $newStock, bool $allowNegative = false): void
    {
        $res = self::recordMovement($prodId, $userId, 'adjustment', $newStock, [
            'mode'           => 'set',
            'allow_negative' => $allowNegative,
            'reason'         => 'Manual stock set',
        ]);
        if (!$res['success']) {
            throw new \RuntimeException($res['error_key'] ?? 'error_db_error');
        }
    }

    /**
     * Fetch movement history for a product scoped to user_id.
     */
    public static function getMovements(int $prodId, int $userId, int $limit = 50): array
    {
        $pdo  = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT * FROM inventory_movements
             WHERE prod_id = :pid AND user_id = :uid
             ORDER BY movement_id DESC
             LIMIT :lim'
        );
        $stmt->bindValue(':pid', $prodId, PDO::PARAM_INT);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Reconcile products.stock against SUM(qty_change) in inventory_movements.
     */
    public static function reconcileStock(int $prodId, int $userId): array
    {
        $pdo = Database::getConnection();
        $stmtP = $pdo->prepare('SELECT stock FROM products WHERE prod_id = :pid AND user_id = :uid LIMIT 1');
        $stmtP->execute([':pid' => $prodId, ':uid' => $userId]);
        $stored = number_format((float)($stmtP->fetchColumn() ?: 0.0), 2, '.', '');

        $stmtM = $pdo->prepare('SELECT COALESCE(SUM(qty_change), 0.00) FROM inventory_movements WHERE prod_id = :pid AND user_id = :uid');
        $stmtM->execute([':pid' => $prodId, ':uid' => $userId]);
        $ledger = number_format((float)($stmtM->fetchColumn() ?: 0.0), 2, '.', '');

        return [
            'balanced'     => bccomp($stored, $ledger, 2) === 0,
            'stored_stock' => $stored,
            'ledger_stock' => $ledger,
        ];
    }

    /**
     * Fetch expired and near-expiry batches for products with remaining stock.
     */
    public static function getExpiryAlerts(int $userId, int $nearDays = 30): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            "SELECT im.movement_id, im.prod_id, p.name AS product_name, p.stock, p.base_unit,
                    im.batch_no, im.expiry_date,
                    DATEDIFF(im.expiry_date, CURDATE()) AS days_left
             FROM inventory_movements im
             JOIN products p ON im.prod_id = p.prod_id
             WHERE im.user_id = :uid
               AND p.stock > 0
               AND im.expiry_date IS NOT NULL
               AND im.expiry_date <= DATE_ADD(CURDATE(), INTERVAL :days DAY)
             ORDER BY im.expiry_date ASC"
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':days', $nearDays, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Fetch low-stock & out-of-stock alerts with suggested reorder quantities.
     */
    public static function getStockAlerts(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT prod_id, name, sku, base_unit, stock, min_stock, reorder_level,
                    GREATEST(0, reorder_level - stock) AS suggested_reorder
             FROM products
             WHERE user_id = :uid AND stock <= min_stock
             ORDER BY stock ASC, name ASC'
        );
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$r) {
            $r['status_info'] = self::computeStatus((float)$r['stock'], (float)$r['min_stock']);
        }
        unset($r);
        return $rows;
    }

    /**
     * Calculate total inventory valuation at cost and retail for the shop.
     */
    public static function getInventoryValuation(int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT
                COUNT(*) AS total_skus,
                COALESCE(SUM(stock * cost_price), 0.00) AS total_cost_value,
                COALESCE(SUM(stock * retail_price), 0.00) AS total_retail_value
             FROM products
             WHERE user_id = :uid'
        );
        $stmt->execute([':uid' => $userId]);
        $row = $stmt->fetch();

        $costVal   = number_format((float)($row['total_cost_value'] ?? 0.0), 2, '.', '');
        $retailVal = number_format((float)($row['total_retail_value'] ?? 0.0), 2, '.', '');

        return [
            'total_skus'         => (int)($row['total_skus'] ?? 0),
            'total_cost_value'   => (float)$costVal,
            'total_retail_value' => (float)$retailVal,
            'potential_profit'   => (float)bcsub($retailVal, $costVal, 2),
        ];
    }

    /**
     * Fetch all batches (with different purchase costs & expiry dates) for a product.
     */
    public static function getBatches(int $prodId, int $userId): array
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT pb.*, p.invoice_no
             FROM product_batches pb
             LEFT JOIN purchases p ON pb.purchase_id = p.purchase_id AND p.user_id = pb.user_id
             WHERE pb.prod_id = :pid AND pb.user_id = :uid
             ORDER BY pb.created_at DESC, pb.batch_id DESC'
        );
        $stmt->execute([':pid' => $prodId, ':uid' => $userId]);
        return $stmt->fetchAll();
    }

    /**
     * Toggle favorite status for Quick Sale one-tap access.
     */
    public static function toggleFavorite(int $prodId, int $userId): bool
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'UPDATE products SET is_favorite = IF(is_favorite = 1, 0, 1)
             WHERE prod_id = :pid AND user_id = :uid'
        );
        $stmt->execute([':pid' => $prodId, ':uid' => $userId]);
        return $stmt->rowCount() > 0;
    }
}
