<?php
/**
 * Menaxhimi i Porosive nga Administratori.
 * Përditëson statusin përmes Stored Procedure sp_update_order_status(p_order_id, p_status),
 * e cila aktivizon automatikisht Trigger-in trg_orders_after_update.
 */

require_once __DIR__ . '/../includes/init.php';
requireAdmin();

$pageTitle = 'Menaxho Porositë';
$allowedStatuses = ['Në pritje', 'Në përgatitje', 'E dorëzuar', 'E anuluar'];
$deliveredStatus = 'E dorëzuar';
$cancelledStatus = 'E anuluar';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $rawOrderId = $_POST['order_id'] ?? null;
    $rawStatus = $_POST['status'] ?? null;
    $orderId = is_string($rawOrderId) ? validatePositiveInt($rawOrderId) : null;
    $newStatus = is_string($rawStatus) ? trim((string) (filter_var($rawStatus, FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW) ?? '')) : '';

    if ($orderId === null || !in_array($newStatus, $allowedStatuses, true)) {
        setFlash('error', 'Të dhënat për përditësimin e statusit nuk janë të vlefshme.');
        redirectTo('admin/manage_orders.php');
    }

    $adminId = (int) $_SESSION['user_id'];
    $restoredUnits = 0;
    $hasDeductions = false;
    $alreadyRestored = false;

    try {
        $pdo->beginTransaction();

        $lockOrderStmt = $pdo->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE');
        $lockOrderStmt->execute([$orderId]);
        $currentStatus = $lockOrderStmt->fetchColumn();

        if ($currentStatus === false) {
            $pdo->rollBack();
            setFlash('error', 'Porosia e zgjedhur nuk u gjet.');
            redirectTo('admin/manage_orders.php');
        }

        $currentStatus = (string) $currentStatus;

        if ($currentStatus === $newStatus) {
            $pdo->rollBack();
            setFlash('info', 'Statusi i porosisë është tashmë «' . $newStatus . '».');
            redirectTo('admin/manage_orders.php');
        }

        if ($currentStatus === $cancelledStatus) {
            $pdo->rollBack();
            setFlash('error', 'Një porosi e anuluar nuk mund të ndryshohet më.');
            redirectTo('admin/manage_orders.php');
        }

        if ($currentStatus === $deliveredStatus) {
            $pdo->rollBack();
            setFlash('error', 'Një porosi e dorëzuar nuk mund të anulohet ose ndryshohet më.');
            redirectTo('admin/manage_orders.php');
        }

        $statusStmt = $pdo->prepare('CALL sp_update_order_status(?, ?)');
        try {
            $statusStmt->execute([$orderId, $newStatus]);
        } finally {
            $statusStmt->closeCursor();
        }

        if ($newStatus === $cancelledStatus) {
            $alreadyRestoredStmt = $pdo->prepare(
                'SELECT 1 FROM stock_movements WHERE order_id = ? AND movement_type = ? LIMIT 1'
            );
            $alreadyRestoredStmt->execute([$orderId, 'order_cancel_restore']);
            $alreadyRestored = (bool) $alreadyRestoredStmt->fetchColumn();

            if (!$alreadyRestored) {
                $deductionsStmt = $pdo->prepare(
                    "SELECT menu_item_id, SUM(ABS(quantity_change)) AS deducted_qty
                     FROM stock_movements
                     WHERE order_id = ? AND movement_type = 'order_deduction' AND quantity_change < 0
                     GROUP BY menu_item_id
                     ORDER BY menu_item_id ASC"
                );
                $deductionsStmt->execute([$orderId]);
                $deductionRows = $deductionsStmt->fetchAll();

                $qtyByMenuItem = [];
                foreach ($deductionRows as $row) {
                    $menuItemId = (int) $row['menu_item_id'];
                    $deductedQty = (int) $row['deducted_qty'];
                    if ($menuItemId > 0 && $deductedQty > 0) {
                        $qtyByMenuItem[$menuItemId] = $deductedQty;
                    }
                }

                $hasDeductions = !empty($qtyByMenuItem);

                if ($hasDeductions) {
                    $lockStockStmt = $pdo->prepare('SELECT stock_qty FROM menu_items WHERE id = ? FOR UPDATE');
                    $restoreStockStmt = $pdo->prepare('UPDATE menu_items SET stock_qty = stock_qty + ? WHERE id = ?');
                    $logRestoreStmt = $pdo->prepare(
                        'INSERT INTO stock_movements
                            (menu_item_id, user_id, order_id, movement_type, quantity_change, stock_before, stock_after, supplier_name, note)
                         VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?)'
                    );

                    foreach ($qtyByMenuItem as $menuItemId => $restoreQty) {
                        $lockStockStmt->execute([$menuItemId]);
                        $stockBeforeRaw = $lockStockStmt->fetchColumn();
                        if ($stockBeforeRaw === false) {
                            continue;
                        }

                        $stockBefore = (int) $stockBeforeRaw;
                        $stockAfter = $stockBefore + $restoreQty;

                        $restoreStockStmt->execute([$restoreQty, $menuItemId]);
                        $logRestoreStmt->execute([
                            $menuItemId,
                            $adminId,
                            $orderId,
                            'order_cancel_restore',
                            $restoreQty,
                            $stockBefore,
                            $stockAfter,
                            'Anulim i porosisë #' . $orderId,
                        ]);

                        $restoredUnits += $restoreQty;
                    }
                }
            }
        }

        $pdo->commit();

        if ($newStatus === $cancelledStatus) {
            if (!$alreadyRestored && !$hasDeductions) {
                setFlash('success', 'Porosia u anulua me sukses (nuk kishte zbritje stoku të regjistruar për rikthim).');
            } elseif ($restoredUnits > 0) {
                setFlash('success', "Statusi i porosisë #{$orderId} u ndryshua në \"{$newStatus}\" dhe stoku u rikthye automatikisht ({$restoredUnits} copë).");
            } else {
                setFlash('success', "Statusi i porosisë #{$orderId} u ndryshua në \"{$newStatus}\".");
            }
        } else {
            setFlash('success', "Statusi i porosisë #{$orderId} u ndryshua në \"{$newStatus}\".");
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        logAppError('ORDER_STATUS_ERROR', $e->getMessage(), $e->getFile(), $e->getLine());
        setFlash('error', 'Nuk u arrit të përditësohet statusi i porosisë.');
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    redirectTo('admin/manage_orders.php');
}

// Filtrim opsional sipas statusit
$statusFilter = trim((string) (filter_input(INPUT_GET, 'status', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW) ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$perPage = 25;
$page = validatePositiveInt(filter_input(INPUT_GET, 'page', FILTER_UNSAFE_RAW)) ?? 1;

if ($statusFilter !== '') {
    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE status = ?');
    $countStmt->execute([$statusFilter]);
    $totalRows = (int) $countStmt->fetchColumn();
} else {
    $totalRows = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
}

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

if ($statusFilter !== '') {
    $ordersStmt = $pdo->prepare(
        'SELECT o.*, u.email AS user_email
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         WHERE o.status = ?
         ORDER BY o.created_at DESC, o.id DESC
         LIMIT ? OFFSET ?'
    );
    $ordersStmt->bindValue(1, $statusFilter, PDO::PARAM_STR);
    $ordersStmt->bindValue(2, $perPage, PDO::PARAM_INT);
    $ordersStmt->bindValue(3, $offset, PDO::PARAM_INT);
    $ordersStmt->execute();
} else {
    $ordersStmt = $pdo->prepare(
        'SELECT o.*, u.email AS user_email
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         ORDER BY o.created_at DESC, o.id DESC
         LIMIT ? OFFSET ?'
    );
    $ordersStmt->bindValue(1, $perPage, PDO::PARAM_INT);
    $ordersStmt->bindValue(2, $offset, PDO::PARAM_INT);
    $ordersStmt->execute();
}
$orders = $ordersStmt->fetchAll();

$buildOrdersPageUrl = static function (int $targetPage) use ($statusFilter): string {
    $params = ['page' => $targetPage];
    if ($statusFilter !== '') {
        $params['status'] = $statusFilter;
    }
    return url('admin/manage_orders.php?' . http_build_query($params));
};

// Ngarkon artikujt për porositë e shfaqura
$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_map(static fn(array $o): int => (int) $o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare(
        "SELECT order_id, item_name, quantity, subtotal
         FROM order_items
         WHERE order_id IN ({$placeholders})
         ORDER BY id ASC"
    );
    $itemsStmt->execute($orderIds);
    foreach ($itemsStmt->fetchAll() as $row) {
        $itemsByOrder[(int) $row['order_id']][] = $row;
    }
}

include __DIR__ . '/../includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Menaxhimi i Porosive</h1>
        <p>Ndryshoni statusin e porosive të klientëve.</p>
    </div>
</section>

<section class="card menu-controls">
    <div class="category-tabs">
        <a href="<?= e(url('admin/manage_orders.php')) ?>"
           class="category-tab <?= $statusFilter === '' ? 'active' : '' ?>">
            Të gjitha
        </a>
        <?php foreach ($allowedStatuses as $st): ?>
            <a href="<?= e(url('admin/manage_orders.php?status=' . urlencode($st))) ?>"
               class="category-tab <?= $statusFilter === $st ? 'active' : '' ?>">
                <?= e($st) ?>
            </a>
        <?php endforeach; ?>
    </div>
</section>

<?php if (empty($orders)): ?>
    <div class="empty-state card">
        <p>Nuk ka porosi për këtë filtër.</p>
    </div>
<?php else: ?>
    <div class="card">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nr.</th>
                        <th>Klienti &amp; Kontakti</th>
                        <th>Artikujt</th>
                        <th>Totali</th>
                        <th>Data</th>
                        <th>Statusi &amp; Ndryshimi</th>
                        <th>Fatura</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <?php
                        $orderId = (int) $order['id'];
                        $orderItems = $itemsByOrder[$orderId] ?? [];
                        ?>
                        <tr>
                            <td><strong>#<?= e($orderId) ?></strong></td>
                            <td>
                                <strong><?= e($order['customer_name']) ?></strong><br>
                                <small class="muted-note"><?= e($order['phone']) ?></small><br>
                                <small class="muted-note"><?= e($order['delivery_address']) ?></small>
                                <?php if (!empty($order['notes'])): ?>
                                    <br><small class="note-tag">Shënim: <?= e($order['notes']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <ul class="compact-item-list">
                                    <?php foreach ($orderItems as $oi): ?>
                                        <li><?= e($oi['quantity']) ?> × <?= e($oi['item_name']) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </td>
                            <td><strong><?= e(formatPrice($order['total_price'])) ?></strong></td>
                            <td><?= e(formatAlbanianDateTime((string) $order['created_at'])) ?></td>
                            <td>
                                <span class="badge <?= e(getStatusBadgeClass((string) $order['status'])) ?>">
                                    <?= e($order['status']) ?>
                                </span>
                                <?php if ($order['status'] === $cancelledStatus): ?>
                                    <br><span class="badge badge-neutral">Anuluar</span>
                                <?php elseif ($order['status'] === $deliveredStatus): ?>
                                    <br><span class="badge badge-neutral">Përfunduar</span>
                                <?php else: ?>
                                    <form action="<?= e(url('admin/manage_orders.php')) ?>" method="post" class="status-update-form">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="order_id" value="<?= e($orderId) ?>">
                                        <select name="status" aria-label="Ndrysho statusin për porosinë #<?= e($orderId) ?>">
                                            <?php foreach ($allowedStatuses as $st): ?>
                                                <option value="<?= e($st) ?>" <?= $order['status'] === $st ? 'selected' : '' ?>>
                                                    <?= e($st) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm">Ruaj</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($order['receipt_file']) && is_file(RECEIPTS_DIR . '/' . basename((string) $order['receipt_file']))): ?>
                                    <a href="<?= e(url('download_receipt.php?id=' . $orderId . '&mode=view')) ?>"
                                       class="btn btn-outline btn-sm">
                                        Shiko
                                    </a>
                                <?php else: ?>
                                    <span class="muted-note">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Faqëzimi i porosive">
                <?php if ($page > 1): ?>
                    <a href="<?= e($buildOrdersPageUrl($page - 1)) ?>" class="btn btn-outline btn-sm">← Prapa</a>
                <?php endif; ?>
                <span class="pagination-info">Faqja <?= e($page) ?> nga <?= e($totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($buildOrdersPageUrl($page + 1)) ?>" class="btn btn-outline btn-sm">Përpara →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
