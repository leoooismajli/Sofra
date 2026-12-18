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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $orderId = validatePositiveInt(filter_input(INPUT_POST, 'order_id', FILTER_UNSAFE_RAW));
    $newStatus = trim((string) (filter_input(INPUT_POST, 'status', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW) ?? ''));

    if ($orderId === null || !in_array($newStatus, $allowedStatuses, true)) {
        setFlash('error', 'Të dhënat për përditësimin e statusit nuk janë të vlefshme.');
        redirectTo('admin/manage_orders.php');
    }

    $stmt = $pdo->prepare('CALL sp_update_order_status(?, ?)');
    try {
        $stmt->execute([$orderId, $newStatus]);
        setFlash('success', "Statusi i porosisë #{$orderId} u ndryshua në \"{$newStatus}\" (u regjistrua automatikisht në Historik).");
    } catch (Throwable $e) {
        logAppError('ORDER_STATUS_ERROR', $e->getMessage(), $e->getFile(), $e->getLine());
        setFlash('error', 'Nuk u arrit të përditësohet statusi i porosisë.');
    } finally {
        $stmt->closeCursor();
    }

    redirectTo('admin/manage_orders.php');
}

// Filtrim opsional sipas statusit
$statusFilter = trim((string) (filter_input(INPUT_GET, 'status', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW) ?? ''));
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

if ($statusFilter !== '') {
    $ordersStmt = $pdo->prepare(
        'SELECT o.*, u.email AS user_email
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         WHERE o.status = ?
         ORDER BY o.created_at DESC, o.id DESC'
    );
    $ordersStmt->execute([$statusFilter]);
} else {
    $ordersStmt = $pdo->query(
        'SELECT o.*, u.email AS user_email
         FROM orders o
         INNER JOIN users u ON u.id = o.user_id
         ORDER BY o.created_at DESC, o.id DESC'
    );
}
$orders = $ordersStmt->fetchAll();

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
        <p>Ndryshoni statusin e porosive përmes Stored Procedure <code>sp_update_order_status</code>.</p>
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
    </div>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
