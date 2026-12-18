<?php
/**
 * Historiku Automatik i Ndryshimeve (Audit Log).
 * Faqe vetëm për lexim (read-only) që shfaq regjistrimet e krijuara automatikisht
 * nga MySQL Triggers (trg_menu_items_after_update, trg_menu_items_after_delete, trg_orders_after_update).
 */

require_once __DIR__ . '/../includes/init.php';
requireAdmin();

$pageTitle = 'Historiku i Ndryshimeve';

$allowedTables = ['menu_items', 'orders'];
$tableFilter = trim((string) (filter_input(INPUT_GET, 'table', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW) ?? ''));
if (!in_array($tableFilter, $allowedTables, true)) {
    $tableFilter = '';
}

if ($tableFilter !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, table_name, record_id, action_type, old_value, new_value, changed_at
         FROM audit_log
         WHERE table_name = ?
         ORDER BY changed_at DESC, id DESC'
    );
    $stmt->execute([$tableFilter]);
} else {
    $stmt = $pdo->query(
        'SELECT id, table_name, record_id, action_type, old_value, new_value, changed_at
         FROM audit_log
         ORDER BY changed_at DESC, id DESC'
    );
}
$logs = $stmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Historiku Automatik i Ndryshimeve</h1>
        <p>Të gjitha ndryshimet e çmimeve, disponueshmërisë, fshirjeve dhe statusit të porosive të regjistruara automatikisht nga MySQL Triggers.</p>
    </div>
</section>

<section class="card menu-controls">
    <div class="category-tabs">
        <a href="<?= e(url('admin/audit_log.php')) ?>"
           class="category-tab <?= $tableFilter === '' ? 'active' : '' ?>">
            Të gjitha tabelat
        </a>
        <a href="<?= e(url('admin/audit_log.php?table=orders')) ?>"
           class="category-tab <?= $tableFilter === 'orders' ? 'active' : '' ?>">
            Porositë (orders)
        </a>
        <a href="<?= e(url('admin/audit_log.php?table=menu_items')) ?>"
           class="category-tab <?= $tableFilter === 'menu_items' ? 'active' : '' ?>">
            Menyja (menu_items)
        </a>
    </div>
</section>

<section class="card">
    <?php if (empty($logs)): ?>
        <div class="empty-state">
            <p>Ende nuk ka ndryshime të regjistruara në historik.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Tabela</th>
                        <th>ID Rekordi</th>
                        <th>Veprimi</th>
                        <th>Vlera e Vjetër</th>
                        <th>Vlera e Re</th>
                        <th>Koha e Ndryshimit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <?php
                        $actionBadgeClass = match ($log['action_type']) {
                            'DELETE'        => 'badge-cancelled',
                            'UPDATE_STATUS' => 'badge-preparing',
                            default         => 'badge-pending',
                        };
                        ?>
                        <tr>
                            <td>#<?= e($log['id']) ?></td>
                            <td><code><?= e($log['table_name']) ?></code></td>
                            <td><strong>#<?= e($log['record_id']) ?></strong></td>
                            <td>
                                <span class="badge <?= e($actionBadgeClass) ?>">
                                    <?= e($log['action_type']) ?>
                                </span>
                            </td>
                            <td><?= e($log['old_value'] ?? '—') ?></td>
                            <td><strong><?= e($log['new_value'] ?? '—') ?></strong></td>
                            <td><?= e(formatAlbanianDateTime((string) $log['changed_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
