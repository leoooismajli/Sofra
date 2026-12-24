<?php
/**
 * Menaxhimi i Stokut dhe Pranimit të Mallit (Furnizim) nga Administratori.
 * Lejon regjistrimin e furnizimeve, rregullimet manuale të audituara,
 * pasqyrën e gjendjes aktuale dhe historikun e plotë të lëvizjeve të stokut.
 */

require_once __DIR__ . '/../includes/init.php';
requireAdmin();

$pageTitle = 'Stoku & Furnizimi';

$movementTypeLabels = [
    'restock'              => 'Furnizim',
    'order_deduction'      => 'Porosi',
    'order_cancel_restore' => 'Anulim',
    'adjustment'           => 'Rregullim',
];
$movementTypeBadges = [
    'restock'              => 'badge-delivered',
    'order_deduction'      => 'badge-preparing',
    'order_cancel_restore' => 'badge-pending',
    'adjustment'           => 'badge-neutral',
];
$allowedMovementTypes = array_keys($movementTypeLabels);

$restockErrors = [];
$adjustErrors = [];

$preselectedItemId = validatePositiveInt(filter_input(INPUT_GET, 'item_id', FILTER_UNSAFE_RAW)) ?? 0;

$restockForm = [
    'menu_item_id'  => $preselectedItemId,
    'qty'           => '',
    'supplier_name' => '',
    'note'          => '',
];
$adjustForm = [
    'menu_item_id' => $preselectedItemId,
    'new_stock'    => '',
    'note'         => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $rawAction = $_POST['action'] ?? null;
    $action = is_string($rawAction) ? trim($rawAction) : '';
    $adminId = (int) $_SESSION['user_id'];

    if ($action === 'restock') {
        $rawMenuItemId = $_POST['menu_item_id'] ?? null;
        $rawQty = $_POST['qty'] ?? null;
        $rawSupplier = $_POST['supplier_name'] ?? '';
        $rawNote = $_POST['note'] ?? '';

        $menuItemId = validatePositiveInt($rawMenuItemId);
        $qty = validateStockRestockQty($rawQty);
        $supplierName = validateSupplierName($rawSupplier);
        $note = validateStockNote($rawNote, false, 0, 255);

        $restockForm = [
            'menu_item_id'  => $menuItemId ?? 0,
            'qty'           => is_string($rawQty) ? trim($rawQty) : '',
            'supplier_name' => is_string($rawSupplier) ? trim($rawSupplier) : '',
            'note'          => is_string($rawNote) ? trim($rawNote) : '',
        ];

        if ($menuItemId === null) {
            $restockErrors[] = 'Ju lutem zgjidhni një produkt të vlefshëm.';
        }
        if ($qty === null) {
            $restockErrors[] = 'Sasia e pranuar duhet të jetë numër i plotë midis 1 dhe 1000.';
        }
        if ($supplierName === null) {
            $restockErrors[] = 'Emri i furnitorit nuk mund të tejkalojë 120 karaktere.';
        }
        if ($note === null) {
            $restockErrors[] = 'Shënimi ose numri i faturës nuk mund të tejkalojë 255 karaktere.';
        }

        if (empty($restockErrors)) {
            try {
                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare('SELECT id, name, stock_qty FROM menu_items WHERE id = ? FOR UPDATE');
                $lockStmt->execute([$menuItemId]);
                $item = $lockStmt->fetch();

                if (!$item) {
                    $pdo->rollBack();
                    $restockErrors[] = 'Produkti i zgjedhur nuk ekziston.';
                } else {
                    $stockBefore = (int) $item['stock_qty'];
                    if ($stockBefore + $qty > 10000) {
                        $pdo->rollBack();
                        setFlash('error', 'Stoku total për një produkt nuk mund të tejkalojë 10,000 copë.');
                        redirectTo('admin/manage_stock.php');
                    }
                    $stockAfter = $stockBefore + $qty;

                    $updStmt = $pdo->prepare('UPDATE menu_items SET stock_qty = stock_qty + ? WHERE id = ?');
                    $updStmt->execute([$qty, $menuItemId]);

                    $movStmt = $pdo->prepare(
                        'INSERT INTO stock_movements
                            (menu_item_id, user_id, order_id, movement_type, quantity_change, stock_before, stock_after, supplier_name, note)
                         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?)'
                    );
                    $movStmt->execute([
                        $menuItemId,
                        $adminId,
                        'restock',
                        $qty,
                        $stockBefore,
                        $stockAfter,
                        $supplierName !== '' ? $supplierName : null,
                        $note !== '' ? $note : null,
                    ]);

                    $pdo->commit();
                    setFlash(
                        'success',
                        sprintf(
                            'Pranimi i mallit u regjistrua: +%d copë për «%s» (stoku aktual: %d copë).',
                            $qty,
                            $item['name'],
                            $stockAfter
                        )
                    );
                    redirectTo('admin/manage_stock.php');
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                logAppError('STOCK_RESTOCK_ERROR', $e->getMessage(), $e->getFile(), $e->getLine());
                $restockErrors[] = 'Ndodhi një gabim gjatë regjistrimit të furnizimit. Ju lutem provoni përsëri.';
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
    } elseif ($action === 'adjust') {
        $rawMenuItemId = $_POST['menu_item_id'] ?? null;
        $rawNewStock = $_POST['new_stock'] ?? null;
        $rawNote = $_POST['note'] ?? '';

        $menuItemId = validatePositiveInt($rawMenuItemId);
        $newStock = validateStockLevel($rawNewStock);
        $note = validateStockNote($rawNote, true, 3, 255);

        $adjustForm = [
            'menu_item_id' => $menuItemId ?? 0,
            'new_stock'    => is_string($rawNewStock) ? trim($rawNewStock) : '',
            'note'         => is_string($rawNote) ? trim($rawNote) : '',
        ];

        if ($menuItemId === null) {
            $adjustErrors[] = 'Ju lutem zgjidhni një produkt të vlefshëm.';
        }
        if ($newStock === null) {
            $adjustErrors[] = 'Stoku i ri duhet të jetë numër i plotë midis 0 dhe 10000.';
        }
        if ($note === null) {
            $adjustErrors[] = 'Arsyeja e rregullimit është e detyrueshme (3–255 karaktere).';
        }

        if (empty($adjustErrors)) {
            try {
                $pdo->beginTransaction();

                $lockStmt = $pdo->prepare('SELECT id, name, stock_qty FROM menu_items WHERE id = ? FOR UPDATE');
                $lockStmt->execute([$menuItemId]);
                $item = $lockStmt->fetch();

                if (!$item) {
                    $pdo->rollBack();
                    $adjustErrors[] = 'Produkti i zgjedhur nuk ekziston.';
                } else {
                    $stockBefore = (int) $item['stock_qty'];
                    if ($newStock === $stockBefore) {
                        $pdo->rollBack();
                        $adjustErrors[] = sprintf(
                            'Stoku i ri është i njëjtë me stokun aktual për «%s» (%d copë).',
                            $item['name'],
                            $stockBefore
                        );
                    } else {
                        $qtyChange = $newStock - $stockBefore;

                        $updStmt = $pdo->prepare('UPDATE menu_items SET stock_qty = ? WHERE id = ?');
                        $updStmt->execute([$newStock, $menuItemId]);

                        $movStmt = $pdo->prepare(
                            'INSERT INTO stock_movements
                                (menu_item_id, user_id, order_id, movement_type, quantity_change, stock_before, stock_after, supplier_name, note)
                             VALUES (?, ?, NULL, ?, ?, ?, ?, NULL, ?)'
                        );
                        $movStmt->execute([
                            $menuItemId,
                            $adminId,
                            'adjustment',
                            $qtyChange,
                            $stockBefore,
                            $newStock,
                            $note,
                        ]);

                        $pdo->commit();
                        setFlash(
                            'success',
                            sprintf(
                                'Stoku për «%s» u rregullua nga %d në %d copë.',
                                $item['name'],
                                $stockBefore,
                                $newStock
                            )
                        );
                        redirectTo('admin/manage_stock.php');
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                logAppError('STOCK_ADJUST_ERROR', $e->getMessage(), $e->getFile(), $e->getLine());
                $adjustErrors[] = 'Ndodhi një gabim gjatë rregullimit të stokut. Ju lutem provoni përsëri.';
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
        }
    } else {
        setFlash('error', 'Veprimi i kërkuar nuk është i vlefshëm.');
        redirectTo('admin/manage_stock.php');
    }
}

// Gjendja aktuale e stokut për të gjithë produktet (renditur nga stoku më i ulët)
$stockItems = $pdo->query(
    'SELECT m.id, m.name, m.stock_qty, m.is_available, c.name AS category_name
     FROM menu_items m
     INNER JOIN categories c ON c.id = m.category_id
     ORDER BY m.stock_qty ASC, m.name ASC'
)->fetchAll();

// Përmbledhja e gjendjes së stokut
$outOfStockCount = 0;
$lowStockCount = 0;
$healthyStockCount = 0;
foreach ($stockItems as $si) {
    $qty = (int) $si['stock_qty'];
    if ($qty <= 0) {
        $outOfStockCount++;
    } elseif ($qty <= 5) {
        $lowStockCount++;
    } else {
        $healthyStockCount++;
    }
}

// Lista alfabetike për dropdown-et e formularëve dhe filtrit
$dropdownItems = $stockItems;
usort($dropdownItems, static fn(array $a, array $b): int => strcasecmp((string) $a['name'], (string) $b['name']));

// Filtrat dhe faqëzimi për historikun e lëvizjeve të stokut
$filterItemId = validatePositiveInt(filter_input(INPUT_GET, 'filter_item', FILTER_UNSAFE_RAW)) ?? 0;
$rawFilterType = filter_input(INPUT_GET, 'filter_type', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW);
$filterType = is_string($rawFilterType) ? trim($rawFilterType) : '';
if (!in_array($filterType, $allowedMovementTypes, true)) {
    $filterType = '';
}

$perPage = 20;
$page = validatePositiveInt(filter_input(INPUT_GET, 'page', FILTER_UNSAFE_RAW)) ?? 1;

$whereClauses = [];
$filterParams = [];
if ($filterItemId > 0) {
    $whereClauses[] = 'sm.menu_item_id = ?';
    $filterParams[] = $filterItemId;
}
if ($filterType !== '') {
    $whereClauses[] = 'sm.movement_type = ?';
    $filterParams[] = $filterType;
}
$whereSql = !empty($whereClauses) ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$countStmt = $pdo->prepare("SELECT COUNT(*) FROM stock_movements sm {$whereSql}");
$countStmt->execute($filterParams);
$totalRows = (int) $countStmt->fetchColumn();

$totalPages = max(1, (int) ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$movementsSql =
    "SELECT
        sm.id,
        sm.menu_item_id,
        sm.order_id,
        sm.movement_type,
        sm.quantity_change,
        sm.stock_before,
        sm.stock_after,
        sm.supplier_name,
        sm.note,
        sm.created_at,
        m.name AS item_name,
        u.full_name AS user_name
     FROM stock_movements sm
     INNER JOIN menu_items m ON m.id = sm.menu_item_id
     LEFT JOIN users u ON u.id = sm.user_id
     {$whereSql}
     ORDER BY sm.created_at DESC, sm.id DESC
     LIMIT ? OFFSET ?";

$movementsStmt = $pdo->prepare($movementsSql);
$paramIndex = 1;
foreach ($filterParams as $paramValue) {
    $movementsStmt->bindValue($paramIndex++, $paramValue, is_int($paramValue) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$movementsStmt->bindValue($paramIndex++, $perPage, PDO::PARAM_INT);
$movementsStmt->bindValue($paramIndex, $offset, PDO::PARAM_INT);
$movementsStmt->execute();
$movements = $movementsStmt->fetchAll();

$buildStockPageUrl = static function (int $targetPage) use ($filterItemId, $filterType): string {
    $params = ['page' => $targetPage];
    if ($filterItemId > 0) {
        $params['filter_item'] = $filterItemId;
    }
    if ($filterType !== '') {
        $params['filter_type'] = $filterType;
    }
    return url('admin/manage_stock.php?' . http_build_query($params));
};

include __DIR__ . '/../includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Stoku &amp; Furnizimi</h1>
        <p>Regjistroni pranimet e mallit, rregullimet manuale dhe ndiqni historikun e plotë të lëvizjeve të stokut.</p>
    </div>
</section>

<section class="stats-grid">
    <div class="stat-card <?= $outOfStockCount > 0 ? 'stat-danger' : '' ?>">
        <span class="stat-label">Pa Stok (0 copë)</span>
        <strong class="stat-value"><?= e($outOfStockCount) ?></strong>
        <span class="muted-note">Produkte që kërkojnë furnizim</span>
    </div>
    <div class="stat-card <?= $lowStockCount > 0 ? 'stat-highlight' : '' ?>">
        <span class="stat-label">Stok i Ulët (1–5 copë)</span>
        <strong class="stat-value"><?= e($lowStockCount) ?></strong>
        <span class="muted-note">Produkte pranë mbarimit</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Stok Normal (&gt;5 copë)</span>
        <strong class="stat-value"><?= e($healthyStockCount) ?></strong>
        <span class="muted-note">Produkte në gjendje të mirë</span>
    </div>
    <div class="stat-card">
        <span class="stat-label">Lëvizje të Regjistruara</span>
        <strong class="stat-value"><?= e($totalRows) ?></strong>
        <span class="muted-note">Për filtrat aktualë</span>
    </div>
</section>

<div class="admin-two-col section">
    <section class="card" id="restock-form">
        <h2>Pranim Malli (Furnizim)</h2>
        <p class="section-subtitle">Shtoni sasinë e pranuar nga furnitori; gjendja e stokut rritet automatikisht.</p>

        <?php if (!empty($restockErrors)): ?>
            <div class="alert alert-error">
                <strong>Ju lutem korrigjoni gabimet:</strong>
                <ul class="error-list">
                    <?php foreach ($restockErrors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form id="stock-restock-form" action="<?= e(url('admin/manage_stock.php')) ?>" method="post" class="stacked-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="restock">

            <div class="form-group">
                <label for="restock_item_id">Produkti *</label>
                <select id="restock_item_id" name="menu_item_id" required>
                    <option value="">— Zgjidhni produktin —</option>
                    <?php foreach ($dropdownItems as $di): ?>
                        <option value="<?= e($di['id']) ?>"
                            <?= (int) $restockForm['menu_item_id'] === (int) $di['id'] ? 'selected' : '' ?>>
                            <?= e($di['name']) ?> (aktual: <?= e($di['stock_qty']) ?> copë)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="restock_qty">Sasia e pranuar (1–1000) *</label>
                    <input type="number"
                           id="restock_qty"
                           name="qty"
                           min="1"
                           max="1000"
                           value="<?= e($restockForm['qty']) ?>"
                           placeholder="p.sh. 25"
                           required>
                </div>

                <div class="form-group">
                    <label for="supplier_name">Furnitori (opsional)</label>
                    <input type="text"
                           id="supplier_name"
                           name="supplier_name"
                           maxlength="120"
                           value="<?= e($restockForm['supplier_name']) ?>"
                           placeholder="p.sh. Furnitori Lokal Sh.p.k.">
                </div>
            </div>

            <div class="form-group">
                <label for="restock_note">Shënim / Nr. Fature (opsional)</label>
                <input type="text"
                       id="restock_note"
                       name="note"
                       maxlength="255"
                       value="<?= e($restockForm['note']) ?>"
                       placeholder="p.sh. Fatura #F-2026-014">
            </div>

            <button type="submit" class="btn btn-primary">Regjistro Pranimin e Mallit</button>
        </form>
    </section>

    <section class="card">
        <h2>Rregullim Manual i Stokut</h2>
        <p class="section-subtitle">Vendosni sasinë e saktë pas numërimit fizik (arsyeja është e detyrueshme).</p>

        <?php if (!empty($adjustErrors)): ?>
            <div class="alert alert-error">
                <strong>Ju lutem korrigjoni gabimet:</strong>
                <ul class="error-list">
                    <?php foreach ($adjustErrors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form id="stock-adjust-form" action="<?= e(url('admin/manage_stock.php')) ?>" method="post" class="stacked-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="adjust">

            <div class="form-group">
                <label for="adjust_item_id">Produkti *</label>
                <select id="adjust_item_id" name="menu_item_id" required>
                    <option value="">— Zgjidhni produktin —</option>
                    <?php foreach ($dropdownItems as $di): ?>
                        <option value="<?= e($di['id']) ?>"
                            <?= (int) $adjustForm['menu_item_id'] === (int) $di['id'] ? 'selected' : '' ?>>
                            <?= e($di['name']) ?> (aktual: <?= e($di['stock_qty']) ?> copë)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="new_stock">Gjendja e re e stokut (0–10000) *</label>
                <input type="number"
                       id="new_stock"
                       name="new_stock"
                       min="0"
                       max="10000"
                       value="<?= e($adjustForm['new_stock']) ?>"
                       placeholder="p.sh. 12"
                       required>
            </div>

            <div class="form-group">
                <label for="adjust_note">Arsyeja e rregullimit *</label>
                <input type="text"
                       id="adjust_note"
                       name="note"
                       minlength="3"
                       maxlength="255"
                       value="<?= e($adjustForm['note']) ?>"
                       placeholder="p.sh. Numërim fizik i inventarit"
                       required>
            </div>

            <button type="submit" class="btn btn-secondary">Ruaj Rregullimin</button>
        </form>
    </section>
</div>

<section class="card section">
    <div class="section-header">
        <div>
            <h2>Gjendja Aktuale e Stokut (<?= e(count($stockItems)) ?>)</h2>
            <p class="section-subtitle">Renditur nga produktet me stok më të ulët për furnizim më të shpejtë.</p>
        </div>
    </div>

    <?php if (empty($stockItems)): ?>
        <div class="empty-state">
            <p>Nuk ka produkte të regjistruara në meny.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Produkti</th>
                        <th>Kategoria</th>
                        <th>Gjendja e Stokut</th>
                        <th>Statusi</th>
                        <th>Veprimi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($stockItems as $item): ?>
                        <?php $stockQty = (int) $item['stock_qty']; ?>
                        <tr>
                            <td><strong><?= e($item['name']) ?></strong></td>
                            <td><?= e($item['category_name']) ?></td>
                            <td>
                                <?php if ($stockQty <= 0): ?>
                                    <span class="badge badge-cancelled">Pa stok (0)</span>
                                <?php elseif ($stockQty <= 5): ?>
                                    <span class="badge badge-pending">Stok i ulët (<?= e($stockQty) ?> copë)</span>
                                <?php else: ?>
                                    <span class="badge badge-delivered"><?= e($stockQty) ?> copë</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ((int) $item['is_available'] === 1): ?>
                                    <span class="badge badge-delivered">Aktiv</span>
                                <?php else: ?>
                                    <span class="badge badge-neutral">Jo aktiv</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?= e(url('admin/manage_stock.php?item_id=' . (int) $item['id'])) ?>"
                                   class="btn btn-outline btn-sm">
                                    Furnizo
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="card" id="movement-history">
    <div class="section-header">
        <div>
            <h2>Historiku i Lëvizjeve të Stokut</h2>
            <p class="section-subtitle">Të gjitha hyrjet, daljet nga porositë, rikthimet dhe rregullimet manuale.</p>
        </div>
    </div>

    <form action="<?= e(url('admin/manage_stock.php')) ?>" method="get" class="stock-filter-row">
        <div class="form-group stock-filter-field">
            <label for="filter_item">Filtro sipas produktit</label>
            <select id="filter_item" name="filter_item">
                <option value="">Të gjitha produktet</option>
                <?php foreach ($dropdownItems as $di): ?>
                    <option value="<?= e($di['id']) ?>"
                        <?= $filterItemId === (int) $di['id'] ? 'selected' : '' ?>>
                        <?= e($di['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group stock-filter-field">
            <label for="filter_type">Lloji i lëvizjes</label>
            <select id="filter_type" name="filter_type">
                <option value="">Të gjitha llojet</option>
                <?php foreach ($movementTypeLabels as $typeKey => $typeLabel): ?>
                    <option value="<?= e($typeKey) ?>"
                        <?= $filterType === $typeKey ? 'selected' : '' ?>>
                        <?= e($typeLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="stock-filter-actions">
            <button type="submit" class="btn btn-primary">Filtro</button>
            <?php if ($filterItemId > 0 || $filterType !== ''): ?>
                <a href="<?= e(url('admin/manage_stock.php')) ?>" class="btn btn-outline">Pastro</a>
            <?php endif; ?>
        </div>
    </form>

    <?php if (empty($movements)): ?>
        <div class="empty-state">
            <p>Nuk ka lëvizje të stokut për këtë filtër.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Data</th>
                        <th>Produkti</th>
                        <th>Lloji</th>
                        <th>Ndryshimi</th>
                        <th>Para → Pas</th>
                        <th>Furnitori / Porosia</th>
                        <th>Shënim</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($movements as $mov): ?>
                        <?php
                        $change = (int) $mov['quantity_change'];
                        $changeFormatted = ($change > 0 ? '+' : '') . $change;
                        $typeKey = (string) $mov['movement_type'];
                        $typeLabel = $movementTypeLabels[$typeKey] ?? $typeKey;
                        $typeBadge = $movementTypeBadges[$typeKey] ?? 'badge-neutral';
                        ?>
                        <tr>
                            <td><?= e(formatAlbanianDateTime((string) $mov['created_at'])) ?></td>
                            <td><strong><?= e($mov['item_name']) ?></strong></td>
                            <td>
                                <span class="badge <?= e($typeBadge) ?>"><?= e($typeLabel) ?></span>
                            </td>
                            <td>
                                <span class="<?= $change >= 0 ? 'stock-delta-pos' : 'stock-delta-neg' ?>">
                                    <?= e($changeFormatted) ?>
                                </span>
                            </td>
                            <td><?= e($mov['stock_before']) ?> → <strong><?= e($mov['stock_after']) ?></strong></td>
                            <td>
                                <?php if (!empty($mov['supplier_name'])): ?>
                                    <strong><?= e($mov['supplier_name']) ?></strong>
                                <?php elseif (!empty($mov['order_id'])): ?>
                                    <a href="<?= e(url('admin/manage_orders.php')) ?>">Porosia #<?= e($mov['order_id']) ?></a>
                                <?php else: ?>
                                    <span class="muted-note">—</span>
                                <?php endif; ?>
                                <?php if (!empty($mov['user_name'])): ?>
                                    <br><small class="muted-note"><?= e($mov['user_name']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= e($mov['note'] ?? '—') ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Faqëzimi i lëvizjeve të stokut">
                <?php if ($page > 1): ?>
                    <a href="<?= e($buildStockPageUrl($page - 1)) ?>" class="btn btn-outline btn-sm">← Prapa</a>
                <?php endif; ?>
                <span class="pagination-info">Faqja <?= e($page) ?> nga <?= e($totalPages) ?></span>
                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($buildStockPageUrl($page + 1)) ?>" class="btn btn-outline btn-sm">Përpara →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<script>
(function () {
    var formIds = ['stock-restock-form', 'stock-adjust-form'];

    formIds.forEach(function (formId) {
        var form = document.getElementById(formId);
        if (!form) {
            return;
        }
        var btn = form.querySelector('button[type="submit"]');
        if (!btn) {
            return;
        }
        var originalText = btn.textContent;

        form.addEventListener('submit', function (e) {
            if (!form.checkValidity()) {
                return;
            }
            if (form.dataset.submitting === '1') {
                e.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            btn.disabled = true;
            btn.textContent = 'Duke ruajtur...';
        });

        window.addEventListener('pageshow', function () {
            if (form.dataset.submitting === '1') {
                form.dataset.submitting = '0';
                btn.disabled = false;
                btn.textContent = originalText;
            }
        });
    });
})();
</script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
