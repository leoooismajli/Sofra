<?php
/**
 * Përfundimi i porosisë (Checkout).
 * - Plotëson automatikisht adresën dhe telefonin nga cookie i enkriptuar (AES-256-CBC).
 * - Validon të dhënat me PHP Filters & Advanced Filters.
 * - Ruan porosinë brenda një transaksioni PDO me try/catch/finally dhe OrderException.
 * - Gjeneron skedarin e faturës .txt dhe regjistron në logs/orders.log.
 */

require_once __DIR__ . '/includes/init.php';
requireLogin();

$cartItems = getCartItems();
if (empty($cartItems)) {
    setFlash('info', 'Shporta juaj është bosh. Shtoni artikuj para se të bëni porosi.');
    redirectTo('menu.php');
}

$pageTitle = 'Përfundo Porosinë';
$errors = [];

// Lexon të dhënat e fundit të dërgesës nga cookie i enkriptuar
$prefilledFromCookie = false;
$deliveryCookieJson = getEncryptedCookie('last_delivery_info');
$cookieInfo = $deliveryCookieJson !== null ? json_decode($deliveryCookieJson, true) : null;

// Merr të dhënat bazë të përdoruesit të kyçur si vlera fillestare
$userStmt = $pdo->prepare('SELECT full_name, phone FROM users WHERE id = ? LIMIT 1');
$userStmt->execute([$_SESSION['user_id']]);
$userRow = $userStmt->fetch() ?: ['full_name' => '', 'phone' => ''];

$formData = [
    'customer_name'    => (string) ($userRow['full_name'] ?? ''),
    'phone'            => (string) ($userRow['phone'] ?? ''),
    'delivery_address' => '',
    'notes'            => '',
];

if (is_array($cookieInfo) && !empty($cookieInfo['delivery_address'])) {
    $formData['customer_name'] = (string) ($cookieInfo['customer_name'] ?? $formData['customer_name']);
    $formData['phone'] = (string) ($cookieInfo['phone'] ?? $formData['phone']);
    $formData['delivery_address'] = (string) ($cookieInfo['delivery_address'] ?? '');
    $prefilledFromCookie = true;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $rawInput = filterCheckoutInput();
    $customerName = validateAlbanianName($rawInput['customer_name'] ?? '');
    $phone = validatePhone($rawInput['phone'] ?? '');
    $deliveryAddress = decodeSanitizedText($rawInput['delivery_address'] ?? '');
    $notes = decodeSanitizedText($rawInput['notes'] ?? '');

    $formData = [
        'customer_name'    => trim((string) ($rawInput['customer_name'] ?? '')),
        'phone'            => trim((string) ($rawInput['phone'] ?? '')),
        'delivery_address' => $deliveryAddress,
        'notes'            => $notes,
    ];

    if ($customerName === null) {
        $errors[] = 'Emri i plotë duhet të përmbajë vetëm shkronja (2–80 karaktere).';
    }
    if ($phone === null) {
        $errors[] = 'Numri i telefonit nuk është i vlefshëm (p.sh. +383 44 123 456 ose 049 123 456).';
    }
    if (mb_strlen($deliveryAddress) < 5 || mb_strlen($deliveryAddress) > 255) {
        $errors[] = 'Adresa e dërgesës duhet të jetë midis 5 dhe 255 karaktereve.';
    }

    if (empty($errors)) {
        $orderCreatedId = 0;

        try {
            // Validon artikujt e shportës dhe përgatit ID-të për lexim të grupuar
            $cartEntries = [];
            $itemIds = [];
            foreach ($cartItems as $cartItem) {
                $itemId = validatePositiveInt($cartItem['id'] ?? 0);
                $qty = validateQuantity($cartItem['qty'] ?? 0);
                if ($itemId === null || $qty === null) {
                    throw new OrderException('Artikull ose sasi e pavlefshme në shportë.');
                }

                $cartEntries[] = [
                    'id'   => $itemId,
                    'qty'  => $qty,
                    'name' => (string) ($cartItem['name'] ?? 'I panjohur'),
                ];
                $itemIds[$itemId] = $itemId;
            }
            $uniqueItemIds = array_values($itemIds);

            $pdo->beginTransaction();

            // Verifikon disponueshmërinë dhe çmimet reale me një query të vetme të grupuar
            $placeholders = implode(',', array_fill(0, count($uniqueItemIds), '?'));
            $itemsStmt = $pdo->prepare(
                "SELECT id, name, price, is_available
                 FROM menu_items
                 WHERE id IN ({$placeholders})"
            );
            $itemsStmt->execute($uniqueItemIds);
            $dbItemsById = [];
            foreach ($itemsStmt->fetchAll() as $row) {
                $dbItemsById[(int) $row['id']] = $row;
            }

            $verifiedItems = [];
            $calculatedTotal = 0.0;

            foreach ($cartEntries as $entry) {
                $dbItem = $dbItemsById[$entry['id']] ?? null;
                if (!$dbItem || (int) $dbItem['is_available'] !== 1) {
                    throw new OrderException(sprintf(
                        'Artikulli "%s" nuk është më në dispozicion. Ju lutem përditësoni shportën.',
                        $entry['name']
                    ));
                }

                $unitPrice = (float) $dbItem['price'];
                $subtotal = round($unitPrice * $entry['qty'], 2);
                $calculatedTotal += $subtotal;

                $verifiedItems[] = [
                    'id'       => (int) $dbItem['id'],
                    'name'     => (string) $dbItem['name'],
                    'price'    => $unitPrice,
                    'qty'      => $entry['qty'],
                    'subtotal' => $subtotal,
                ];
            }

            $calculatedTotal = round($calculatedTotal, 2);
            if ($calculatedTotal <= 0) {
                throw new OrderException('Totali i porosisë duhet të jetë më i madh se 0 €.');
            }

            $createdAt = date('Y-m-d H:i:s');
            $initialStatus = 'Në pritje';

            // Fut porosinë në tabelën orders
            $orderStmt = $pdo->prepare(
                'INSERT INTO orders (user_id, customer_name, phone, delivery_address, notes, total_price, status, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $orderStmt->execute([
                (int) $_SESSION['user_id'],
                $customerName,
                $phone,
                $deliveryAddress,
                $notes !== '' ? $notes : null,
                $calculatedTotal,
                $initialStatus,
                $createdAt,
            ]);

            $orderCreatedId = (int) $pdo->lastInsertId();

            // Fut artikujt e porosisë në order_items
            $orderItemStmt = $pdo->prepare(
                'INSERT INTO order_items (order_id, menu_item_id, item_name, unit_price, quantity, subtotal)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            foreach ($verifiedItems as $vItem) {
                $orderItemStmt->execute([
                    $orderCreatedId,
                    $vItem['id'],
                    $vItem['name'],
                    $vItem['price'],
                    $vItem['qty'],
                    $vItem['subtotal'],
                ]);
            }

            // Përditëson emrin e skedarit të faturës brenda transaksionit (shkrimi në disk kryhet pas commit)
            $receiptFilename = "porosia_{$orderCreatedId}.txt";
            $updateReceiptStmt = $pdo->prepare('UPDATE orders SET receipt_file = ? WHERE id = ?');
            $updateReceiptStmt->execute([$receiptFilename, $orderCreatedId]);

            $pdo->commit();

            // Gjeneron faturën tekstuale pas commit që të mos mbahen lock-et e DB gjatë I/O në disk
            $receiptCreated = false;
            try {
                createOrderReceipt([
                    'id'               => $orderCreatedId,
                    'customer_name'    => $customerName,
                    'phone'            => $phone,
                    'delivery_address' => $deliveryAddress,
                    'notes'            => $notes,
                    'total_price'      => $calculatedTotal,
                    'status'           => $initialStatus,
                    'created_at'       => $createdAt,
                ], $verifiedItems);
                $receiptCreated = true;
            } catch (Throwable $receiptError) {
                logAppError(
                    'RECEIPT_WRITE_ERROR',
                    $receiptError->getMessage(),
                    $receiptError->getFile(),
                    $receiptError->getLine()
                );
            }

            // Regjistron përmbledhjen në logs/orders.log
            appendOrderLog($orderCreatedId, $customerName, $calculatedTotal, $initialStatus);

            // Ruan të dhënat e dërgesës të enkriptuara në cookie për porositë e ardhshme
            $cookiePayload = json_encode([
                'customer_name'    => $customerName,
                'phone'            => $phone,
                'delivery_address' => $deliveryAddress,
            ], JSON_UNESCAPED_UNICODE);

            if ($cookiePayload !== false) {
                setEncryptedCookie('last_delivery_info', $cookiePayload, 30);
            }

            clearCart();
            if ($receiptCreated) {
                setFlash('success', "Porosia #{$orderCreatedId} u regjistrua me sukses! Fatura juaj u gjenerua.");
            } else {
                setFlash('success', "Porosia #{$orderCreatedId} u regjistrua me sukses! Fatura nuk mundi të gjenerohet për momentin.");
            }
            redirectTo('my_orders.php');
        } catch (OrderException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = $e->getMessage();
            logAppError('ORDER_EXCEPTION', $e->getMessage(), $e->getFile(), $e->getLine());
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Porosia nuk mundi të regjistrohet për momentin. Ju lutem provoni përsëri.';
            logAppError('CHECKOUT_ERROR', $e->getMessage(), $e->getFile(), $e->getLine());
        } finally {
            // Siguron që nuk mbetet asnjë transaksion i hapur në rast gabimi
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }
}

$cartTotal = getCartTotal();
$estimatedDelivery = getEstimatedDeliveryTime(35);

include __DIR__ . '/includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Përfundimi i Porosisë</h1>
        <p>Plotësoni të dhënat e dërgesës. Koha e parashikuar e mbërritjes: <strong>rreth orës <?= e($estimatedDelivery) ?> (+35 minuta)</strong>.</p>
    </div>
</section>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <strong>Ju lutem korrigjoni gabimet e mëposhtme:</strong>
        <ul class="error-list">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if ($prefilledFromCookie && $_SERVER['REQUEST_METHOD'] === 'GET'): ?>
    <div class="alert alert-info">
        Të dhënat e dërgesës së fundit u plotësuan automatikisht nga cookie i enkriptuar (AES-256-CBC).
    </div>
<?php endif; ?>

<div class="checkout-grid">
    <section class="card">
        <h2>Të dhënat e Dërgesës</h2>
        <form id="checkout-form" action="<?= e(url('checkout.php')) ?>" method="post" class="stacked-form">
            <?= csrfField() ?>

            <div class="form-group">
                <label for="customer_name">Emri dhe Mbiemri *</label>
                <input type="text"
                       id="customer_name"
                       name="customer_name"
                       value="<?= e($formData['customer_name']) ?>"
                       required>
            </div>

            <div class="form-group">
                <label for="phone">Numri i Telefonit *</label>
                <input type="text"
                       id="phone"
                       name="phone"
                       value="<?= e($formData['phone']) ?>"
                       placeholder="+383 44 123 456"
                       required>
            </div>

            <div class="form-group">
                <label for="delivery_address">Adresa e Dërgesës *</label>
                <input type="text"
                       id="delivery_address"
                       name="delivery_address"
                       value="<?= e($formData['delivery_address']) ?>"
                       placeholder="Rruga, numri i banesës/hyrjes, lagjja..."
                       required>
            </div>

            <div class="form-group">
                <label for="notes">Shënime shtesë (opsionale)</label>
                <textarea id="notes"
                          name="notes"
                          rows="3"
                          placeholder="P.sh. Pa qepë, kati i 3-të, thirrni në arritje..."><?= e($formData['notes']) ?></textarea>
            </div>

            <button id="checkout-submit-btn" type="submit" class="btn btn-primary btn-block">Konfirmo dhe Dërgo Porosinë</button>
        </form>
    </section>

    <aside class="card summary-card">
        <h2>Përmbledhja e Shportës</h2>
        <ul class="summary-list">
            <?php foreach ($cartItems as $item): ?>
                <li>
                    <span><?= e($item['qty']) ?> × <?= e($item['name']) ?></span>
                    <strong><?= e(formatPrice((float) $item['price'] * (int) $item['qty'])) ?></strong>
                </li>
            <?php endforeach; ?>
        </ul>
        <div class="summary-divider"></div>
        <div class="summary-row">
            <span>Dërgesa (+35 min, rreth <?= e($estimatedDelivery) ?>)</span>
            <strong>Falas</strong>
        </div>
        <div class="summary-row summary-total">
            <span>Totali për pagesë:</span>
            <strong><?= e(formatPrice($cartTotal)) ?></strong>
        </div>
        <p class="muted-note">Pagesa kryhet me para në dorë gjatë pranimit të porosisë.</p>
        <a href="<?= e(url('cart.php')) ?>" class="btn btn-outline btn-block">Ndrysho Shportën</a>
    </aside>
</div>

<script>
(function () {
    var form = document.getElementById('checkout-form');
    var btn = document.getElementById('checkout-submit-btn');
    if (!form || !btn) {
        return;
    }
    var originalText = btn.textContent;
    form.addEventListener('submit', function (e) {
        if (form.dataset.submitting === '1') {
            e.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        btn.disabled = true;
        btn.textContent = 'Duke dërguar...';
    });
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            form.dataset.submitting = '0';
            btn.disabled = false;
            btn.textContent = originalText;
        }
    });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
