<?php
/**
 * Historiku i porosive të klientit.
 * Përdor Stored Procedure sp_get_user_orders(p_user_id) dhe lejon shikimin/shkarkimin e faturës .txt.
 */

require_once __DIR__ . '/includes/init.php';
requireLogin();

$pageTitle = 'Porositë e mia';

// Thirrja e Stored Procedure për të marrë historikun e porosive të klientit
$stmt = $pdo->prepare('CALL sp_get_user_orders(?)');
try {
    $stmt->execute([(int) $_SESSION['user_id']]);
    $orders = $stmt->fetchAll();
} finally {
    $stmt->closeCursor();
}

// Merr artikujt për secilën porosi për shfaqje të qartë
$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds = array_map(static fn(array $o): int => (int) $o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsStmt = $pdo->prepare(
        "SELECT order_id, item_name, unit_price, quantity, subtotal
         FROM order_items
         WHERE order_id IN ({$placeholders})
         ORDER BY id ASC"
    );
    $itemsStmt->execute($orderIds);
    foreach ($itemsStmt->fetchAll() as $row) {
        $itemsByOrder[(int) $row['order_id']][] = $row;
    }
}

include __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Porositë e mia</h1>
        <p>Ndiqni statusin e porosive tuaja dhe shkarkoni faturat e gjeneruara (.txt).</p>
    </div>
    <a href="<?= e(url('menu.php')) ?>" class="btn btn-primary">+ Porosi e Re</a>
</section>

<?php if (empty($orders)): ?>
    <div class="empty-state card">
        <h3>Ende nuk keni kryer asnjë porosi</h3>
        <p>Porosia juaj e parë është vetëm disa klikime larg.</p>
        <a href="<?= e(url('menu.php')) ?>" class="btn btn-primary">Shiko Menynë</a>
    </div>
<?php else: ?>
    <div class="orders-stack">
        <?php foreach ($orders as $order): ?>
            <?php
            $orderId = (int) $order['id'];
            $orderItems = $itemsByOrder[$orderId] ?? [];
            ?>
            <article class="card order-card">
                <div class="order-card-header">
                    <div>
                        <h3>Porosia #<?= e($orderId) ?></h3>
                        <p class="muted-note">
                            Data: <?= e(formatAlbanianDateTime((string) $order['created_at'])) ?> |
                            Adresa: <?= e($order['delivery_address']) ?>
                        </p>
                    </div>
                    <div class="order-header-right">
                        <span class="badge <?= e(getStatusBadgeClass((string) $order['status'])) ?>">
                            <?= e($order['status']) ?>
                        </span>
                        <strong class="order-total"><?= e(formatPrice($order['total_price'])) ?></strong>
                    </div>
                </div>

                <?php if (!empty($orderItems)): ?>
                    <ul class="order-items-mini">
                        <?php foreach ($orderItems as $oi): ?>
                            <li>
                                <span><?= e($oi['quantity']) ?> × <?= e($oi['item_name']) ?></span>
                                <span><?= e(formatPrice($oi['subtotal'])) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <div class="order-card-footer">
                    <span class="muted-note">
                        Artikuj gjithsej: <strong><?= e($order['total_qty']) ?></strong> copë
                        (<?= e($order['item_count']) ?> lloje)
                    </span>
                    <div class="order-receipt-actions">
                        <?php if (!empty($order['receipt_file']) && is_file(RECEIPTS_DIR . '/' . basename((string) $order['receipt_file']))): ?>
                            <a href="<?= e(url('download_receipt.php?id=' . $orderId . '&mode=view')) ?>"
                               class="btn btn-outline btn-sm">
                                Shiko Faturën
                            </a>
                            <a href="<?= e(url('download_receipt.php?id=' . $orderId . '&mode=download')) ?>"
                               class="btn btn-secondary btn-sm">
                                Shkarko (.txt)
                            </a>
                        <?php else: ?>
                            <span class="muted-note">Fatura nuk është e disponueshme</span>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
