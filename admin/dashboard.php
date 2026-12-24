<?php
/**
 * Paneli kryesor i Administratorit (Dashboard).
 * Shfaq statistikat kryesore, porositë e fundit dhe lejon përditësimin
 * e njoftimit ditor në data/njoftime.txt.
 */

require_once __DIR__ . '/../includes/init.php';
requireAdmin();

$pageTitle = 'Paneli i Administratorit';

// Përditësimi i njoftimit ditor në data/njoftime.txt
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'update_notice') {
    requireValidCsrf();

    $rawNotice = filter_input(INPUT_POST, 'daily_notice', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW) ?? '';
    $cleanNotice = decodeSanitizedText($rawNotice);

    if (mb_strlen($cleanNotice) < 5) {
        setFlash('error', 'Njoftimi ditor duhet të ketë të paktën 5 karaktere.');
    } elseif (saveDailyNotice($cleanNotice)) {
        setFlash('success', 'Njoftimi ditor u përditësua me sukses.');
    } else {
        setFlash('error', 'Nuk u arrit të ruhet njoftimi ditor.');
    }

    redirectTo('admin/dashboard.php');
}

// Statistikat e sistemit
$totalOrders = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
$pendingOrders = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status = 'Në pritje'")->fetchColumn();
$totalMenuItems = (int) $pdo->query('SELECT COUNT(*) FROM menu_items')->fetchColumn();
$deliveredRevenue = (float) $pdo->query("SELECT COALESCE(SUM(total_price), 0) FROM orders WHERE status = 'E dorëzuar'")->fetchColumn();
$totalAuditLogs = (int) $pdo->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
$stockStatsRow = $pdo->query(
    'SELECT
        COALESCE(SUM(CASE WHEN is_available = 1 AND stock_qty <= 5 THEN 1 ELSE 0 END), 0) AS low_stock_count,
        COALESCE(SUM(CASE WHEN is_available = 1 AND stock_qty = 0 THEN 1 ELSE 0 END), 0) AS out_of_stock_count
     FROM menu_items'
)->fetch() ?: ['low_stock_count' => 0, 'out_of_stock_count' => 0];
$lowStockCount = (int) $stockStatsRow['low_stock_count'];
$outOfStockCount = (int) $stockStatsRow['out_of_stock_count'];

$recentOrdersStmt = $pdo->query(
    'SELECT id, customer_name, total_price, status, created_at
     FROM orders
     ORDER BY created_at DESC, id DESC
     LIMIT 5'
);
$recentOrders = $recentOrdersStmt->fetchAll();

$currentNotice = readDailyNotice();

include __DIR__ . '/../includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Paneli i Administratorit</h1>
        <p>Përmbledhje e përgjithshme e aktivitetit të Restorant "Sofra".</p>
    </div>
</section>

<section class="stats-grid">
    <div class="stat-card">
        <span class="stat-label">Porosi Gjithsej</span>
        <strong class="stat-value"><?= e($totalOrders) ?></strong>
        <a href="<?= e(url('admin/manage_orders.php')) ?>">Shiko porositë →</a>
    </div>
    <div class="stat-card stat-highlight">
        <span class="stat-label">Porosi në Pritje</span>
        <strong class="stat-value"><?= e($pendingOrders) ?></strong>
        <a href="<?= e(url('admin/manage_orders.php?status=' . urlencode('Në pritje'))) ?>">Trajto tani →</a>
    </div>
    <div class="stat-card">
        <span class="stat-label">Artikuj në Meny</span>
        <strong class="stat-value"><?= e($totalMenuItems) ?></strong>
        <a href="<?= e(url('admin/manage_menu.php')) ?>">Menaxho menynë →</a>
    </div>
    <div class="stat-card <?= $outOfStockCount > 0 ? 'stat-danger' : ($lowStockCount > 0 ? 'stat-highlight' : '') ?>">
        <span class="stat-label">Stok i Ulët / Pa Stok</span>
        <strong class="stat-value"><?= e($lowStockCount) ?></strong>
        <?php if ($outOfStockCount > 0): ?>
            <span class="muted-note">Pa stok: <?= e($outOfStockCount) ?></span>
        <?php endif; ?>
        <a href="<?= e(url('admin/manage_stock.php')) ?>">Stoku &amp; Furnizimi →</a>
    </div>
    <div class="stat-card">
        <span class="stat-label">Të hyra (E dorëzuar)</span>
        <strong class="stat-value"><?= e(formatPrice($deliveredRevenue)) ?></strong>
        <span class="muted-note">Ndryshime të regjistruara: <?= e($totalAuditLogs) ?></span>
    </div>
</section>

<div class="admin-two-col">
    <section class="card">
        <div class="section-header">
            <h2>Porositë e Fundit</h2>
            <a href="<?= e(url('admin/manage_orders.php')) ?>" class="btn btn-outline btn-sm">Të gjitha</a>
        </div>

        <?php if (empty($recentOrders)): ?>
            <p class="muted-note">Ende nuk ka porosi të regjistruara.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Klienti</th>
                            <th>Totali</th>
                            <th>Statusi</th>
                            <th>Data</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td><strong>#<?= e($order['id']) ?></strong></td>
                                <td><?= e($order['customer_name']) ?></td>
                                <td><?= e(formatPrice($order['total_price'])) ?></td>
                                <td>
                                    <span class="badge <?= e(getStatusBadgeClass((string) $order['status'])) ?>">
                                        <?= e($order['status']) ?>
                                    </span>
                                </td>
                                <td><?= e(formatAlbanianDateTime((string) $order['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Njoftimi Ditor</h2>
        <p class="section-subtitle">Shfaqet në ballinë për klientët.</p>
        <form action="<?= e(url('admin/dashboard.php')) ?>" method="post" class="stacked-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update_notice">
            <div class="form-group">
                <label for="daily_notice">Teksti i njoftimit</label>
                <textarea id="daily_notice" name="daily_notice" rows="5" required><?= e($currentNotice) ?></textarea>
            </div>
            <button type="submit" class="btn btn-primary">Ruaj Njoftimin</button>
        </form>
    </section>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
