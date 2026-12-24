<?php
/**
 * Shporta e blerjeve (Shopping Cart).
 * Menaxhon shtimin, përditësimin e sasive dhe fshirjen e artikujve në $_SESSION['cart'].
 */

require_once __DIR__ . '/includes/init.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW) ?? '';
    $redirectTarget = filter_input(INPUT_POST, 'redirect', FILTER_UNSAFE_RAW) ?? 'cart.php';

    // Lejon ridrejtim vetëm te faqet e brendshme të sigurta
    $redirectTarget = str_replace(["\r", "\n"], '', $redirectTarget);
    if (preg_match('/^(index|menu|cart)\.php(\?category=\d+)?$/', $redirectTarget) !== 1) {
        $redirectTarget = 'cart.php';
    }

    if ($action === 'add') {
        $rawItemId = $_POST['item_id'] ?? null;
        $rawQty = $_POST['qty'] ?? '1';
        $itemId = is_string($rawItemId) ? validatePositiveInt($rawItemId) : null;
        $qty = is_string($rawQty) ? validateQuantity(trim($rawQty)) : null;

        if ($itemId === null || $qty === null) {
            setFlash('error', 'Të dhënat e artikullit ose sasia (1–50) nuk janë të vlefshme.');
            redirectTo($redirectTarget);
        }

        $stmt = $pdo->prepare('SELECT id, name, price, image_path, is_available, stock_qty FROM menu_items WHERE id = ? LIMIT 1');
        $stmt->execute([$itemId]);
        $menuItem = $stmt->fetch();

        if (!$menuItem || (int) $menuItem['is_available'] !== 1) {
            setFlash('error', 'Ky artikull nuk gjendet ose nuk është aktualisht në dispozicion.');
            redirectTo($redirectTarget);
        }

        $stockQty = (int) $menuItem['stock_qty'];
        if ($stockQty <= 0) {
            setFlash('error', 'Ky artikull nuk ka stok momentalisht.');
            redirectTo($redirectTarget);
        }

        $maxAllowed = min(50, $stockQty);
        $currentCart = getCartItems();
        $existingQty = isset($currentCart[$itemId]) ? (int) ($currentCart[$itemId]['qty'] ?? 0) : 0;

        if ($existingQty >= $maxAllowed) {
            if ($stockQty < 50) {
                setFlash('error', sprintf('Nuk mund të shtoni më shumë për «%s» (në dispozicion: %d copë).', $menuItem['name'], $stockQty));
            } else {
                setFlash('error', sprintf('Keni arritur sasinë maksimale (50 copë) për «%s».', $menuItem['name']));
            }
            redirectTo($redirectTarget);
        }

        $targetQty = $existingQty + $qty;
        if ($targetQty > $maxAllowed) {
            addToCart($menuItem, $maxAllowed - $existingQty);
            if ($stockQty < 50) {
                setFlash('info', sprintf('Sasia për «%s» u përshtat në %d copë në shportë (stoku i disponueshëm: %d copë).', $menuItem['name'], $maxAllowed, $stockQty));
            } else {
                setFlash('info', sprintf('Sasia për «%s» u përshtat në maksimumin prej 50 copë në shportë.', $menuItem['name']));
            }
            redirectTo($redirectTarget);
        }

        addToCart($menuItem, $qty);
        setFlash('success', sprintf('«%s» u shtua në shportë (%d copë).', $menuItem['name'], $qty));
        redirectTo($redirectTarget);
    }

    if ($action === 'update') {
        $quantities = $_POST['quantities'] ?? [];
        if (is_array($quantities)) {
            $currentCart = getCartItems();
            $parsedUpdates = [];
            foreach ($quantities as $rawId => $rawQty) {
                $itemId = validatePositiveInt($rawId);
                if ($itemId === null || !isset($currentCart[$itemId])) {
                    continue;
                }

                if (is_array($rawQty) || !is_string($rawQty)) {
                    setFlash('error', 'Sasia e secilit artikull duhet të jetë midis 1 dhe 50.');
                    redirectTo('cart.php');
                }

                $parsedQty = filter_var(trim($rawQty), FILTER_VALIDATE_INT);
                if ($parsedQty === false || $parsedQty < 0 || $parsedQty > 50) {
                    setFlash('error', 'Sasia e secilit artikull duhet të jetë midis 1 dhe 50.');
                    redirectTo('cart.php');
                }

                $parsedUpdates[$itemId] = $parsedQty;
            }

            $dbItemsById = [];
            if (!empty($parsedUpdates)) {
                $ids = array_keys($parsedUpdates);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $stockStmt = $pdo->prepare(
                    "SELECT id, name, is_available, stock_qty
                     FROM menu_items
                     WHERE id IN ({$placeholders})"
                );
                $stockStmt->execute($ids);
                foreach ($stockStmt->fetchAll() as $row) {
                    $dbItemsById[(int) $row['id']] = $row;
                }
            }

            $warnings = [];
            foreach ($parsedUpdates as $itemId => $parsedQty) {
                if ($parsedQty === 0) {
                    removeCartItem($itemId);
                    continue;
                }

                $dbItem = $dbItemsById[$itemId] ?? null;
                if (!$dbItem || (int) $dbItem['is_available'] !== 1) {
                    $itemName = (string) ($currentCart[$itemId]['name'] ?? 'Artikulli');
                    removeCartItem($itemId);
                    $warnings[] = sprintf('«%s» nuk është më në dispozicion dhe u hoq nga shporta.', $itemName);
                    continue;
                }

                $stockQty = (int) $dbItem['stock_qty'];
                if ($stockQty <= 0) {
                    $warnings[] = sprintf('«%s» nuk ka stok momentalisht. Ju lutem hiqeni nga shporta.', $dbItem['name']);
                    continue;
                }

                $maxAllowed = min(50, $stockQty);
                if ($parsedQty > $maxAllowed) {
                    updateCartItem($itemId, $maxAllowed);
                    $warnings[] = sprintf(
                        'Sasia për «%s» u përshtat në %d copë (në dispozicion: %d copë).',
                        $dbItem['name'],
                        $maxAllowed,
                        $stockQty
                    );
                    continue;
                }

                updateCartItem($itemId, $parsedQty);
            }

            if (!empty($warnings)) {
                setFlash('info', implode(' ', $warnings));
            } else {
                setFlash('success', 'Shporta u përditësua me sukses.');
            }
        }
        redirectTo('cart.php');
    }

    if ($action === 'remove') {
        $itemId = validatePositiveInt(filter_input(INPUT_POST, 'item_id', FILTER_UNSAFE_RAW));
        if ($itemId !== null) {
            removeCartItem($itemId);
            setFlash('info', 'Artikulli u hoq nga shporta.');
        }
        redirectTo('cart.php');
    }

    if ($action === 'clear') {
        clearCart();
        setFlash('info', 'Shporta u zbraz.');
        redirectTo('cart.php');
    }
}

$pageTitle = 'Shporta';
$cartItems = getCartItems();

$cartDbById = [];
$hasStockIssue = false;
if (!empty($cartItems)) {
    $cartIds = [];
    foreach ($cartItems as $ci) {
        $cid = validatePositiveInt($ci['id'] ?? 0);
        if ($cid !== null) {
            $cartIds[$cid] = $cid;
        }
    }
    if (!empty($cartIds)) {
        $placeholders = implode(',', array_fill(0, count($cartIds), '?'));
        $cartDbStmt = $pdo->prepare(
            "SELECT id, name, price, is_available, stock_qty
             FROM menu_items
             WHERE id IN ({$placeholders})"
        );
        $cartDbStmt->execute(array_values($cartIds));
        foreach ($cartDbStmt->fetchAll() as $row) {
            $rowId = (int) $row['id'];
            $cartDbById[$rowId] = $row;
            if (isset($_SESSION['cart'][$rowId])) {
                $_SESSION['cart'][$rowId]['price'] = (float) $row['price'];
                $_SESSION['cart'][$rowId]['name'] = (string) $row['name'];
            }
        }
    }

    $cartItems = getCartItems();
    foreach ($cartItems as $ci) {
        $cid = (int) ($ci['id'] ?? 0);
        $dbRow = $cartDbById[$cid] ?? null;
        if (!$dbRow || (int) $dbRow['is_available'] !== 1 || (int) $dbRow['stock_qty'] <= 0 || (int) $ci['qty'] > (int) $dbRow['stock_qty']) {
            $hasStockIssue = true;
            break;
        }
    }
}
$cartTotal = getCartTotal();

include __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Shporta e Blerjeve</h1>
        <p>Rishikoni artikujt tuaj dhe rregulloni sasitë para se të përfundoni porosinë.</p>
    </div>
</section>

<?php if ($hasStockIssue): ?>
    <div class="alert alert-error">
        Disa artikuj në shportë nuk kanë stok të mjaftueshëm ose nuk janë më në dispozicion. Ju lutem rregulloni sasitë ose hiqni artikujt përkatës para se të përfundoni porosinë.
    </div>
<?php endif; ?>

<?php if (empty($cartItems)): ?>
    <div class="empty-state card">
        <h3>Shporta juaj është bosh</h3>
        <p>Shfletoni menynë tonë për të shtuar ushqime dhe pije të shijshme.</p>
        <a href="<?= e(url('menu.php')) ?>" class="btn btn-primary">Shko te Menyja</a>
    </div>
<?php else: ?>
    <div class="card">
        <form action="<?= e(url('cart.php')) ?>" method="post" novalidate>
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Artikulli</th>
                            <th>Çmimi njësi</th>
                            <th>Sasia</th>
                            <th>Nëntotali</th>
                            <th>Veprimi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cartItems as $item): ?>
                            <?php
                            $itemId = (int) $item['id'];
                            $itemQty = (int) $item['qty'];
                            $subtotal = (float) $item['price'] * $itemQty;
                            $dbRow = $cartDbById[$itemId] ?? null;
                            $isAvailable = $dbRow && (int) $dbRow['is_available'] === 1;
                            $stockQty = $dbRow ? (int) $dbRow['stock_qty'] : 0;
                            $maxAllowed = min(50, max(1, $stockQty));
                            ?>
                            <tr>
                                <td>
                                    <div class="cart-item-cell">
                                        <img src="<?= e(getMenuImageUrl($item['image_path'] ?? null)) ?>"
                                             alt="<?= e($item['name']) ?>"
                                             class="cart-thumb"
                                             loading="lazy"
                                             decoding="async">
                                        <div>
                                            <strong><?= e($item['name']) ?></strong>
                                            <?php if (!$isAvailable): ?>
                                                <br><span class="badge badge-cancelled">Jo aktiv</span>
                                            <?php elseif ($stockQty <= 0): ?>
                                                <br><span class="badge badge-cancelled">Pa stok</span>
                                            <?php elseif ($itemQty > $stockQty): ?>
                                                <br><span class="badge badge-pending">Në dispozicion: <?= e($stockQty) ?> copë</span>
                                            <?php elseif ($stockQty <= 5): ?>
                                                <br><span class="badge badge-pending">Edhe <?= e($stockQty) ?> në stok</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><?= e(formatPrice($item['price'])) ?></td>
                                <td>
                                    <?php if (!$isAvailable || $stockQty <= 0): ?>
                                        <input type="number"
                                               value="<?= e($itemQty) ?>"
                                               min="0"
                                               max="0"
                                               class="qty-input"
                                               disabled>
                                    <?php else: ?>
                                        <input type="number"
                                               name="quantities[<?= e($itemId) ?>]"
                                               value="<?= e($itemQty) ?>"
                                               min="1"
                                               max="<?= e($maxAllowed) ?>"
                                               class="qty-input">
                                    <?php endif; ?>
                                </td>
                                <td><strong><?= e(formatPrice($subtotal)) ?></strong></td>
                                <td>
                                    <button type="submit"
                                            form="remove-form-<?= e($itemId) ?>"
                                            class="btn btn-danger btn-sm">
                                        Hiq
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="text-right"><strong>Totali i Porosisë:</strong></td>
                            <td colspan="2"><strong class="total-highlight"><?= e(formatPrice($cartTotal)) ?></strong></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="cart-actions">
                <div class="cart-actions-left">
                    <a href="<?= e(url('menu.php')) ?>" class="btn btn-outline">← Vazhdo me Menynë</a>
                    <button type="submit" form="clear-cart-form" class="btn btn-secondary">Zbraze Shportën</button>
                </div>
                <div class="cart-actions-right">
                    <button type="submit" class="btn btn-secondary">Përditëso Sasitë</button>
                    <?php if ($hasStockIssue): ?>
                        <button type="button" class="btn btn-primary" disabled>Përfundo Porosinë →</button>
                    <?php else: ?>
                        <a href="<?= e(url('checkout.php')) ?>" class="btn btn-primary">Përfundo Porosinë →</a>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <?php foreach ($cartItems as $item): ?>
            <form id="remove-form-<?= e($item['id']) ?>" action="<?= e(url('cart.php')) ?>" method="post" class="hidden-form">
                <?= csrfField() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="item_id" value="<?= e($item['id']) ?>">
            </form>
        <?php endforeach; ?>

        <form id="clear-cart-form" action="<?= e(url('cart.php')) ?>" method="post" class="hidden-form">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="clear">
        </form>
    </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
