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
$cardName = '';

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

    // Validon të dhënat e kartelës para transaksionit; numri dhe CVC nuk ruhen apo ripopullohen kurrë
    $validCardName = validateCardholderName($_POST['card_name'] ?? null);
    $validCardNumber = validateCardNumber($_POST['card_number'] ?? null);
    $validCardExpiry = validateCardExpiry($_POST['card_expiry'] ?? null);
    $validCardCvc = validateCardCvc($_POST['card_cvc'] ?? null);

    $rawCardName = $_POST['card_name'] ?? '';
    $cardName = $validCardName ?? (is_string($rawCardName) ? trim($rawCardName) : '');
    unset($_POST['card_number'], $_POST['card_expiry'], $_POST['card_cvc'], $rawCardName);

    if ($validCardName === null) {
        $errors[] = 'Emri në kartelë nuk është i vlefshëm (2–100 shkronja; lejohen hapësira, viza, apostrofe dhe pika).';
    }
    if ($validCardNumber === null) {
        $errors[] = 'Numri i kartelës nuk është i vlefshëm. Ju lutem kontrolloni shifrat e kartelës.';
    }
    if ($validCardExpiry === null) {
        $errors[] = 'Data e skadimit nuk është e vlefshme ose kartela ka skaduar (formati MM/VV).';
    }
    if ($validCardCvc === null) {
        $errors[] = 'Kodi i sigurisë CVC / CVV duhet të ketë 3 ose 4 shifra.';
    }

    $cardLast4 = empty($errors) ? substr($validCardNumber, -4) : null;
    unset($validCardNumber, $validCardCvc, $validCardExpiry);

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
            sort($uniqueItemIds, SORT_NUMERIC);

            $pdo->beginTransaction();

            // Verifikon disponueshmërinë, stokun dhe çmimet reale me kyçje deterministike (ORDER BY id ASC FOR UPDATE)
            $placeholders = implode(',', array_fill(0, count($uniqueItemIds), '?'));
            $itemsStmt = $pdo->prepare(
                "SELECT id, name, price, is_available, stock_qty
                 FROM menu_items
                 WHERE id IN ({$placeholders})
                 ORDER BY id ASC
                 FOR UPDATE"
            );
            $itemsStmt->execute($uniqueItemIds);
            $dbItemsById = [];
            $remainingStockById = [];
            foreach ($itemsStmt->fetchAll() as $row) {
                $id = (int) $row['id'];
                $dbItemsById[$id] = $row;
                $remainingStockById[$id] = (int) $row['stock_qty'];
            }

            $verifiedItems = [];
            $requestedQtyById = [];
            $calculatedTotal = 0.0;

            foreach ($cartEntries as $entry) {
                $entryId = $entry['id'];
                $dbItem = $dbItemsById[$entryId] ?? null;
                if (!$dbItem || (int) $dbItem['is_available'] !== 1) {
                    throw new OrderException(sprintf(
                        'Artikulli «%s» nuk është më në dispozicion. Ju lutem përditësoni shportën.',
                        $entry['name']
                    ));
                }

                $stockAvailable = (int) $dbItem['stock_qty'];
                $requestedQtyById[$entryId] = ($requestedQtyById[$entryId] ?? 0) + $entry['qty'];
                if ($stockAvailable <= 0) {
                    throw new OrderException(sprintf(
                        'Artikulli «%s» është pa stok momentalisht.',
                        $dbItem['name']
                    ));
                }
                if ($stockAvailable < $requestedQtyById[$entryId]) {
                    throw new OrderException(sprintf(
                        'Stoku i pamjaftueshëm për «%s» (në dispozicion: %d copë).',
                        $dbItem['name'],
                        $stockAvailable
                    ));
                }

                $unitPrice = (float) $dbItem['price'];
                $subtotal = round($unitPrice * $entry['qty'], 2);
                $calculatedTotal += $subtotal;

                $verifiedItems[] = [
                    'id'       => $entryId,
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

            $expectedTotalRaw = $_POST['expected_total'] ?? null;
            if (is_string($expectedTotalRaw)) {
                $expectedTotalTrimmed = trim($expectedTotalRaw);
                if (preg_match('/^\d+(\.\d{1,2})?$/', $expectedTotalTrimmed) === 1) {
                    $actualTotalFormatted = number_format($calculatedTotal, 2, '.', '');
                    $expectedTotalFormatted = number_format((float) $expectedTotalTrimmed, 2, '.', '');
                    if ($actualTotalFormatted !== $expectedTotalFormatted) {
                        foreach ($verifiedItems as $vItem) {
                            if (isset($_SESSION['cart'][$vItem['id']])) {
                                $_SESSION['cart'][$vItem['id']]['price'] = $vItem['price'];
                                $_SESSION['cart'][$vItem['id']]['name'] = $vItem['name'];
                            }
                        }
                        throw new OrderException(
                            'Çmimi i një ose më shumë artikujve ka ndryshuar ndërkohë. Ju lutemi rishikoni totalin e ri dhe konfirmoni porosinë përsëri.'
                        );
                    }
                }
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
            $deductStockStmt = $pdo->prepare(
                'UPDATE menu_items
                 SET stock_qty = stock_qty - ?
                 WHERE id = ? AND stock_qty >= ?'
            );
            $stockMovementStmt = $pdo->prepare(
                'INSERT INTO stock_movements
                    (menu_item_id, user_id, order_id, movement_type, quantity_change, stock_before, stock_after, supplier_name, note)
                 VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?)'
            );

            $currentUserId = (int) $_SESSION['user_id'];
            foreach ($verifiedItems as $vItem) {
                $orderItemStmt->execute([
                    $orderCreatedId,
                    $vItem['id'],
                    $vItem['name'],
                    $vItem['price'],
                    $vItem['qty'],
                    $vItem['subtotal'],
                ]);

                $itemId = $vItem['id'];
                $qty = $vItem['qty'];
                $stockBefore = $remainingStockById[$itemId];
                $stockAfter = $stockBefore - $qty;

                $deductStockStmt->execute([$qty, $itemId, $qty]);
                if ($deductStockStmt->rowCount() !== 1) {
                    throw new OrderException(sprintf(
                        'Stoku i pamjaftueshëm për «%s». Ju lutem kontrolloni shportën dhe provoni përsëri.',
                        $vItem['name']
                    ));
                }

                $stockMovementStmt->execute([
                    $itemId,
                    $currentUserId,
                    $orderCreatedId,
                    'order_deduction',
                    -$qty,
                    $stockBefore,
                    $stockAfter,
                    'Porosia #' . $orderCreatedId,
                ]);

                $remainingStockById[$itemId] = $stockAfter;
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
                ], $verifiedItems, $cardLast4);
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

$cartItems = getCartItems();
if (!empty($cartItems)) {
    $liveIds = [];
    foreach ($cartItems as $ci) {
        $cid = validatePositiveInt($ci['id'] ?? 0);
        if ($cid !== null) {
            $liveIds[$cid] = $cid;
        }
    }
    if (!empty($liveIds)) {
        $placeholders = implode(',', array_fill(0, count($liveIds), '?'));
        $liveStmt = $pdo->prepare(
            "SELECT id, name, price, is_available, stock_qty
             FROM menu_items
             WHERE id IN ({$placeholders})"
        );
        $liveStmt->execute(array_values($liveIds));
        foreach ($liveStmt->fetchAll() as $row) {
            $rowId = (int) $row['id'];
            if (isset($_SESSION['cart'][$rowId])) {
                $_SESSION['cart'][$rowId]['price'] = (float) $row['price'];
                $_SESSION['cart'][$rowId]['name'] = (string) $row['name'];
            }
        }
        $cartItems = getCartItems();
    }
}

$displayTotal = 0.0;
foreach ($cartItems as $ci) {
    $displayTotal += round((float) ($ci['price'] ?? 0) * (int) ($ci['qty'] ?? 0), 2);
}
$displayTotal = round($displayTotal, 2);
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
        Të dhënat e dërgesës së fundit u plotësuan automatikisht.
    </div>
<?php endif; ?>

<div class="checkout-grid">
    <section class="card">
        <h2>Të dhënat e Dërgesës</h2>
        <form id="checkout-form" action="<?= e(url('checkout.php')) ?>" method="post" class="stacked-form">
            <?= csrfField() ?>
            <input type="hidden" name="expected_total" value="<?= e(number_format($displayTotal, 2, '.', '')) ?>">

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

            <div class="checkout-section-divider"></div>
            <h3 class="form-section-title">Të dhënat e Kartelës</h3>
            <p class="muted-note form-section-note">Pagesa me Kartelë. Numri i plotë i kartelës dhe CVC nuk ruhen në server.</p>

            <div class="form-group">
                <label for="card_name">Emri në kartelë *</label>
                <input type="text"
                       id="card_name"
                       name="card_name"
                       value="<?= e($cardName) ?>"
                       maxlength="100"
                       autocomplete="off"
                       required>
            </div>

            <div class="form-group">
                <label for="card_number">Numri i kartelës *</label>
                <input type="text"
                       id="card_number"
                       name="card_number"
                       inputmode="numeric"
                       maxlength="23"
                       placeholder="0000 0000 0000 0000"
                       autocomplete="off"
                       required>
            </div>

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="card_expiry">Data e skadimit (MM/VV) *</label>
                    <input type="text"
                           id="card_expiry"
                           name="card_expiry"
                           inputmode="numeric"
                           maxlength="5"
                           placeholder="MM/VV"
                           autocomplete="off"
                           required>
                </div>

                <div class="form-group">
                    <label for="card_cvc">CVC / CVV *</label>
                    <input type="text"
                           id="card_cvc"
                           name="card_cvc"
                           inputmode="numeric"
                           maxlength="4"
                           placeholder="123"
                           autocomplete="off"
                           required>
                </div>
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
            <strong><?= e(formatPrice($displayTotal)) ?></strong>
        </div>
        <p class="muted-note">Pagesa me Kartelë është e detyrueshme para konfirmimit të porosisë. Të dhënat e ndjeshme të kartelës nuk ruhen në sistem.</p>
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

    var cardNameInput = document.getElementById('card_name');
    var cardNumberInput = document.getElementById('card_number');
    var cardExpiryInput = document.getElementById('card_expiry');
    var cardCvcInput = document.getElementById('card_cvc');

    function isValidLuhn(digits) {
        if (!/^\d{13,19}$/.test(digits)) {
            return false;
        }
        var sum = 0;
        var shouldDouble = false;
        for (var i = digits.length - 1; i >= 0; i--) {
            var digit = parseInt(digits.charAt(i), 10);
            if (shouldDouble) {
                digit *= 2;
                if (digit > 9) {
                    digit -= 9;
                }
            }
            sum += digit;
            shouldDouble = !shouldDouble;
        }
        return sum % 10 === 0;
    }

    function validateCardNameField() {
        if (!cardNameInput) {
            return;
        }
        var value = cardNameInput.value.replace(/\s+/g, ' ').trim();
        if (value === '') {
            cardNameInput.setCustomValidity('');
            return;
        }
        var valid = value.length >= 2 &&
            value.length <= 100 &&
            /^[\p{L}\s\-'.]+$/u.test(value) &&
            /\p{L}/u.test(value);
        cardNameInput.setCustomValidity(
            valid ? '' : 'Emri në kartelë nuk është i vlefshëm (2–100 shkronja; lejohen hapësira, viza, apostrofe dhe pika).'
        );
    }

    function validateCardNumberField() {
        if (!cardNumberInput) {
            return;
        }
        var digits = cardNumberInput.value.replace(/\D/g, '');
        if (digits === '') {
            cardNumberInput.setCustomValidity('');
            return;
        }
        cardNumberInput.setCustomValidity(
            isValidLuhn(digits) ? '' : 'Numri i kartelës nuk është i vlefshëm. Ju lutem kontrolloni shifrat e kartelës.'
        );
    }

    function validateCardExpiryField() {
        if (!cardExpiryInput) {
            return;
        }
        var value = cardExpiryInput.value.trim();
        if (value === '') {
            cardExpiryInput.setCustomValidity('');
            return;
        }
        var match = value.match(/^(0[1-9]|1[0-2])\/(\d{2})$/);
        if (!match) {
            cardExpiryInput.setCustomValidity('Data e skadimit duhet të jetë në formatin MM/VV.');
            return;
        }
        var month = parseInt(match[1], 10);
        var year = parseInt('20' + match[2], 10);
        var now = new Date();
        var currentYear = now.getFullYear();
        var currentMonth = now.getMonth() + 1;
        var valid = year <= currentYear + 20 &&
            (year > currentYear || (year === currentYear && month >= currentMonth));
        cardExpiryInput.setCustomValidity(
            valid ? '' : 'Data e skadimit nuk është e vlefshme ose kartela ka skaduar (formati MM/VV).'
        );
    }

    function validateCardCvcField() {
        if (!cardCvcInput) {
            return;
        }
        var value = cardCvcInput.value.trim();
        if (value === '') {
            cardCvcInput.setCustomValidity('');
            return;
        }
        cardCvcInput.setCustomValidity(
            /^\d{3,4}$/.test(value) ? '' : 'Kodi i sigurisë CVC / CVV duhet të ketë 3 ose 4 shifra.'
        );
    }

    if (cardNameInput) {
        cardNameInput.addEventListener('input', validateCardNameField);
    }
    if (cardNumberInput) {
        cardNumberInput.addEventListener('input', function () {
            var digits = cardNumberInput.value.replace(/\D/g, '').slice(0, 19);
            cardNumberInput.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
            validateCardNumberField();
        });
        cardNumberInput.addEventListener('paste', function (e) {
            var clipboard = e.clipboardData || window.clipboardData;
            if (!clipboard) {
                return;
            }
            e.preventDefault();
            var pasted = clipboard.getData('text') || '';
            var digits = pasted.replace(/\D/g, '').slice(0, 19);
            cardNumberInput.value = digits.replace(/(\d{4})(?=\d)/g, '$1 ');
            validateCardNumberField();
        });
    }
    if (cardExpiryInput) {
        cardExpiryInput.addEventListener('input', function (e) {
            var raw = cardExpiryInput.value;
            var digits = raw.replace(/\D/g, '').slice(0, 4);
            var isDeleting = e && e.inputType === 'deleteContentBackward';
            if (digits.length > 2) {
                cardExpiryInput.value = digits.slice(0, 2) + '/' + digits.slice(2);
            } else if (digits.length === 2 && raw.endsWith('/') && !isDeleting) {
                cardExpiryInput.value = digits + '/';
            } else {
                cardExpiryInput.value = digits;
            }
            validateCardExpiryField();
        });
        cardExpiryInput.addEventListener('paste', function (e) {
            var clipboard = e.clipboardData || window.clipboardData;
            if (!clipboard) {
                return;
            }
            e.preventDefault();
            var pasted = (clipboard.getData('text') || '').trim();
            var formatted = '';
            var matchLong = pasted.match(/^(\d{1,2})\s*[\/\-.\s]\s*(\d{4})$/);
            var matchShort = pasted.match(/^(\d{1,2})\s*[\/\-.\s]\s*(\d{2})$/);
            if (matchLong) {
                var longMonth = matchLong[1].length === 1 ? '0' + matchLong[1] : matchLong[1];
                formatted = longMonth + '/' + matchLong[2].slice(-2);
            } else if (matchShort) {
                var shortMonth = matchShort[1].length === 1 ? '0' + matchShort[1] : matchShort[1];
                formatted = shortMonth + '/' + matchShort[2];
            } else {
                var digits = pasted.replace(/\D/g, '');
                if (digits.length === 6) {
                    formatted = digits.slice(0, 2) + '/' + digits.slice(4, 6);
                } else if (digits.length === 4) {
                    formatted = digits.slice(0, 2) + '/' + digits.slice(2, 4);
                } else if (digits.length > 2) {
                    formatted = digits.slice(0, 2) + '/' + digits.slice(2, 4);
                } else {
                    formatted = digits;
                }
            }
            cardExpiryInput.value = formatted;
            validateCardExpiryField();
        });
    }
    if (cardCvcInput) {
        cardCvcInput.addEventListener('input', function () {
            cardCvcInput.value = cardCvcInput.value.replace(/\D/g, '').slice(0, 4);
            validateCardCvcField();
        });
    }

    var originalText = btn.textContent;
    form.addEventListener('submit', function (e) {
        validateCardNameField();
        validateCardNumberField();
        validateCardExpiryField();
        validateCardCvcField();
        if (!form.checkValidity()) {
            e.preventDefault();
            form.reportValidity();
            return;
        }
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
            if (cardNumberInput) {
                cardNumberInput.value = '';
            }
            if (cardExpiryInput) {
                cardExpiryInput.value = '';
            }
            if (cardCvcInput) {
                cardCvcInput.value = '';
            }
        }
    });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
