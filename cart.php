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
        $itemId = validatePositiveInt(filter_input(INPUT_POST, 'item_id', FILTER_UNSAFE_RAW));
        $qty = validateQuantity(filter_input(INPUT_POST, 'qty', FILTER_UNSAFE_RAW) ?? 1);

        if ($itemId === null || $qty === null) {
            setFlash('error', 'Të dhënat e artikullit ose sasia (1–50) nuk janë të vlefshme.');
            redirectTo($redirectTarget);
        }

        $stmt = $pdo->prepare('SELECT id, name, price, image_path FROM menu_items WHERE id = ? AND is_available = 1 LIMIT 1');
        $stmt->execute([$itemId]);
        $menuItem = $stmt->fetch();

        if (!$menuItem) {
            setFlash('error', 'Ky artikull nuk gjendet ose nuk është aktualisht në dispozicion.');
            redirectTo($redirectTarget);
        }

        addToCart($menuItem, $qty);
        setFlash('success', sprintf('"%s" u shtua në shportë (%d copë).', $menuItem['name'], $qty));
        redirectTo($redirectTarget);
    }

    if ($action === 'update') {
        $quantities = $_POST['quantities'] ?? [];
        if (is_array($quantities)) {
            foreach ($quantities as $rawId => $rawQty) {
                $itemId = validatePositiveInt($rawId);
                if ($itemId === null) {
                    continue;
                }

                if (is_array($rawQty)) {
                    setFlash('error', 'Sasia e secilit artikull duhet të jetë midis 1 dhe 50.');
                    redirectTo('cart.php');
                }

                $parsedQty = filter_var(trim((string) $rawQty), FILTER_VALIDATE_INT);
                if ($parsedQty === false) {
                    setFlash('error', 'Sasia e secilit artikull duhet të jetë midis 1 dhe 50.');
                    redirectTo('cart.php');
                }

                if ($parsedQty === 0) {
                    removeCartItem($itemId);
                    continue;
                }

                $validQty = validateQuantity($parsedQty);
                if ($validQty === null) {
                    setFlash('error', 'Sasia e secilit artikull duhet të jetë midis 1 dhe 50.');
                    redirectTo('cart.php');
                }
                updateCartItem($itemId, $validQty);
            }
            setFlash('success', 'Shporta u përditësua me sukses.');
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
$cartTotal = getCartTotal();

include __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Shporta e Blerjeve</h1>
        <p>Rishikoni artikujt tuaj dhe rregulloni sasitë para se të përfundoni porosinë.</p>
    </div>
</section>

<?php if (empty($cartItems)): ?>
    <div class="empty-state card">
        <h3>Shporta juaj është bosh</h3>
        <p>Shfletoni menynë tonë për të shtuar ushqime dhe pije të shijshme.</p>
        <a href="<?= e(url('menu.php')) ?>" class="btn btn-primary">Shko te Menyja</a>
    </div>
<?php else: ?>
    <div class="card">
        <form action="<?= e(url('cart.php')) ?>" method="post">
            <?= csrfField() ?>
            <input type="hidden" name="action" value="update">

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Artikulli</th>
                            <th>Çmimi njësi</th>
                            <th>Sasia (1–50)</th>
                            <th>Nëntotali</th>
                            <th>Veprimi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cartItems as $item): ?>
                            <?php $subtotal = (float) $item['price'] * (int) $item['qty']; ?>
                            <tr>
                                <td>
                                    <div class="cart-item-cell">
                                        <img src="<?= e(getMenuImageUrl($item['image_path'] ?? null)) ?>"
                                             alt="<?= e($item['name']) ?>"
                                             class="cart-thumb"
                                             loading="lazy"
                                             decoding="async">
                                        <strong><?= e($item['name']) ?></strong>
                                    </div>
                                </td>
                                <td><?= e(formatPrice($item['price'])) ?></td>
                                <td>
                                    <input type="number"
                                           name="quantities[<?= e($item['id']) ?>]"
                                           value="<?= e($item['qty']) ?>"
                                           min="1"
                                           max="50"
                                           class="qty-input">
                                </td>
                                <td><strong><?= e(formatPrice($subtotal)) ?></strong></td>
                                <td>
                                    <button type="submit"
                                            form="remove-form-<?= e($item['id']) ?>"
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
                    <a href="<?= e(url('checkout.php')) ?>" class="btn btn-primary">Përfundo Porosinë →</a>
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
