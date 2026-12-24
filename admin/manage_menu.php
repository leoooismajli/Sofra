<?php
/**
 * Menaxhimi i Menysë nga Administratori.
 * Lejon shtimin, redaktimin, ndryshimin e disponueshmërisë dhe fshirjen e artikujve,
 * duke përfshirë ngarkimin e sigurt të fotove në uploads/menu/.
 */

require_once __DIR__ . '/../includes/init.php';
requireAdmin();

$pageTitle = 'Menaxho Menynë';
$errors = [];

// Ngarkon kategoritë për dropdown
$categories = $pdo->query('SELECT id, name, type FROM categories ORDER BY id ASC')->fetchAll();
$validCategoryIds = array_map(static fn(array $c): int => (int) $c['id'], $categories);

// Kontrollon nëse po redaktohet një artikull ekzistues
$editId = validatePositiveInt(filter_input(INPUT_GET, 'edit', FILTER_UNSAFE_RAW));
$editingItem = null;
if ($editId !== null) {
    $editStmt = $pdo->prepare('SELECT * FROM menu_items WHERE id = ? LIMIT 1');
    $editStmt->execute([$editId]);
    $editingItem = $editStmt->fetch() ?: null;
}

$formData = [
    'id'           => $editingItem['id'] ?? 0,
    'category_id'  => $editingItem['category_id'] ?? ($categories[0]['id'] ?? 1),
    'name'         => $editingItem['name'] ?? '',
    'description'  => $editingItem['description'] ?? '',
    'price'        => $editingItem['price'] ?? '',
    'stock_qty'    => isset($editingItem['stock_qty']) ? (int) $editingItem['stock_qty'] : 20,
    'is_available' => isset($editingItem['is_available']) ? (int) $editingItem['is_available'] : 1,
    'image_path'   => $editingItem['image_path'] ?? null,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        setFlash('error', 'Skedari i ngarkuar tejkalon madhësinë maksimale të lejuar (2 MB).');
        redirectTo('admin/manage_menu.php');
    }
    requireValidCsrf();
    $action = filter_input(INPUT_POST, 'action', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW) ?? '';

    if ($action === 'toggle') {
        $itemId = validatePositiveInt(filter_input(INPUT_POST, 'item_id', FILTER_UNSAFE_RAW));
        if ($itemId !== null) {
            $stmt = $pdo->prepare('UPDATE menu_items SET is_available = IF(is_available = 1, 0, 1) WHERE id = ?');
            $stmt->execute([$itemId]);
            if ($stmt->rowCount() > 0) {
                setFlash('success', 'Disponueshmëria e artikullit u përditësua.');
            } else {
                setFlash('error', 'Artikulli i zgjedhur nuk ekziston.');
            }
        }
        redirectTo('admin/manage_menu.php');
    }

    if ($action === 'delete') {
        $itemId = validatePositiveInt(filter_input(INPUT_POST, 'item_id', FILTER_UNSAFE_RAW));
        if ($itemId !== null) {
            $imgStmt = $pdo->prepare('SELECT image_path FROM menu_items WHERE id = ? LIMIT 1');
            $imgStmt->execute([$itemId]);
            $row = $imgStmt->fetch();

            $delStmt = $pdo->prepare('DELETE FROM menu_items WHERE id = ?');
            $delStmt->execute([$itemId]);

            if ($delStmt->rowCount() > 0) {
                if ($row && !empty($row['image_path'])) {
                    deleteMenuImage((string) $row['image_path']);
                }
                setFlash('info', 'Artikulli u fshi nga menyja dhe veprimi u regjistrua në historik.');
            } else {
                setFlash('error', 'Artikulli i zgjedhur nuk ekziston.');
            }
        }
        redirectTo('admin/manage_menu.php');
    }

    if ($action === 'save') {
        $itemId = validatePositiveInt(filter_input(INPUT_POST, 'item_id', FILTER_UNSAFE_RAW)) ?? 0;
        $rawInput = filterMenuItemInput();

        $categoryId = $rawInput['category_id'] ?: null;
        $name = decodeSanitizedText($rawInput['name'] ?? '');
        $description = decodeSanitizedText($rawInput['description'] ?? '');
        $price = validatePrice($rawInput['price'] ?? '');
        $isAvailable = isset($_POST['is_available']) ? 1 : 0;

        $existingImage = null;
        $existingStockQty = 0;
        $initialStockQty = null;
        if ($itemId > 0) {
            $curStmt = $pdo->prepare('SELECT image_path, stock_qty FROM menu_items WHERE id = ? LIMIT 1');
            $curStmt->execute([$itemId]);
            $curRow = $curStmt->fetch();
            if (!$curRow) {
                setFlash('error', 'Artikulli i zgjedhur për redaktim nuk ekziston.');
                redirectTo('admin/manage_menu.php');
            }
            $existingImage = $curRow['image_path'];
            $existingStockQty = (int) $curRow['stock_qty'];
        } else {
            $rawStockQty = array_key_exists('stock_qty', $_POST) ? $_POST['stock_qty'] : '20';
            $initialStockQty = validateStockLevel($rawStockQty);
        }

        $formData = [
            'id'           => $itemId,
            'category_id'  => $categoryId ?? 0,
            'name'         => $name,
            'description'  => $description,
            'price'        => trim((string) ($rawInput['price'] ?? '')),
            'stock_qty'    => $itemId > 0 ? $existingStockQty : ($initialStockQty ?? (is_string($_POST['stock_qty'] ?? null) ? trim($_POST['stock_qty']) : '20')),
            'is_available' => $isAvailable,
            'image_path'   => $existingImage,
        ];

        if ($categoryId === null || !in_array((int) $categoryId, $validCategoryIds, true)) {
            $errors[] = 'Ju lutem zgjidhni një kategori të vlefshme.';
        }
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors[] = 'Emri i artikullit duhet të jetë midis 2 dhe 120 karaktereve.';
        }
        if (mb_strlen($description) < 5 || mb_strlen($description) > 1000) {
            $errors[] = 'Përshkrimi duhet të jetë midis 5 dhe 1000 karaktereve.';
        }
        if ($price === null) {
            $errors[] = 'Çmimi duhet të jetë midis 0.50 € dhe 500.00 €.';
        }
        if ($itemId === 0 && $initialStockQty === null) {
            $errors[] = 'Stoku fillestar duhet të jetë numër i plotë midis 0 dhe 10000.';
        }

        if (empty($errors)) {
            $uploadedImage = null;
            $savedSuccessfully = false;

            try {
                // Ngarkimi i fotos së re nëse është zgjedhur një skedar
                if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $uploadedImage = handleMenuImageUpload($_FILES['image']);
                }

                $finalImage = $uploadedImage ?? $existingImage;

                if ($itemId > 0) {
                    $updStmt = $pdo->prepare(
                        'UPDATE menu_items
                         SET category_id = ?, name = ?, description = ?, price = ?, image_path = ?, is_available = ?
                         WHERE id = ?'
                    );
                    $updStmt->execute([$categoryId, $name, $description, $price, $finalImage, $isAvailable, $itemId]);
                    if ($uploadedImage !== null && $existingImage !== null) {
                        deleteMenuImage($existingImage);
                    }
                    $savedSuccessfully = true;
                    setFlash('success', "Artikulli \"{$name}\" u përditësua me sukses.");
                } else {
                    $pdo->beginTransaction();

                    $insStmt = $pdo->prepare(
                        'INSERT INTO menu_items (category_id, name, description, price, image_path, is_available, stock_qty)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $insStmt->execute([$categoryId, $name, $description, $price, $finalImage, $isAvailable, $initialStockQty]);
                    $newItemId = (int) $pdo->lastInsertId();

                    if ($initialStockQty > 0) {
                        $movStmt = $pdo->prepare(
                            'INSERT INTO stock_movements
                                (menu_item_id, user_id, order_id, movement_type, quantity_change, stock_before, stock_after, supplier_name, note)
                             VALUES (?, ?, NULL, ?, ?, 0, ?, NULL, ?)'
                        );
                        $movStmt->execute([
                            $newItemId,
                            (int) $_SESSION['user_id'],
                            'restock',
                            $initialStockQty,
                            $initialStockQty,
                            'Stoku fillestar',
                        ]);
                    }

                    $pdo->commit();
                    $savedSuccessfully = true;
                    setFlash('success', "Artikulli i ri \"{$name}\" u shtua në meny.");
                }

                redirectTo('admin/manage_menu.php');
            } catch (UploadException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = $e->getMessage();
                logAppError('UPLOAD_EXCEPTION', $e->getMessage(), $e->getFile(), $e->getLine());
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Ndodhi një gabim gjatë ruajtjes së artikullit në bazën e të dhënave.';
                logAppError('MENU_SAVE_ERROR', $e->getMessage(), $e->getFile(), $e->getLine());
            } finally {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                // Pastron foton e ngarkuar nëse ruajtja në DB dështoi
                if (!$savedSuccessfully && $uploadedImage !== null) {
                    deleteMenuImage($uploadedImage);
                }
            }
        }
    }
}

// Merr të gjithë artikujt e menysë për tabelën admin
$menuStmt = $pdo->query(
    'SELECT m.*, c.name AS category_name
     FROM menu_items m
     INNER JOIN categories c ON c.id = m.category_id
     ORDER BY c.id ASC, m.id DESC'
);
$allMenuItems = $menuStmt->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<section class="page-head">
    <div>
        <h1>Menaxhimi i Menysë</h1>
        <p>Shtoni, redaktoni ose fshini ushqime dhe pije. Ndryshimet regjistrohen automatikisht në historik.</p>
    </div>
</section>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <strong>Gabime në formular:</strong>
        <ul class="error-list">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<section class="card section">
    <h2><?= (int) $formData['id'] > 0 ? 'Redakto Artikullin #' . e($formData['id']) : 'Shto Artikull të Ri në Meny' ?></h2>

    <form action="<?= e(url('admin/manage_menu.php')) ?>"
          method="post"
          enctype="multipart/form-data"
          class="stacked-form">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="item_id" value="<?= e($formData['id']) ?>">

        <div class="form-grid-2">
            <div class="form-group">
                <label for="name">Emri i Artikullit *</label>
                <input type="text"
                       id="name"
                       name="name"
                       value="<?= e($formData['name']) ?>"
                       placeholder="p.sh. Tavë Elbasani"
                       required>
            </div>

            <div class="form-group">
                <label for="category_id">Kategoria *</label>
                <select id="category_id" name="category_id" required>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?= e($cat['id']) ?>"
                            <?= (int) $formData['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                            <?= e($cat['name']) ?> (<?= $cat['type'] === 'pije' ? 'Pije' : 'Ushqim' ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="price">Çmimi (€) (0.50 – 500.00) *</label>
                <input type="number"
                       id="price"
                       name="price"
                       step="0.05"
                       min="0.50"
                       max="500.00"
                       value="<?= e($formData['price']) ?>"
                       placeholder="5.50"
                       required>
            </div>

            <div class="form-group">
                <label for="image">Fotografia (JPG, PNG, WEBP — maks. 2MB)</label>
                <input type="file"
                       id="image"
                       name="image"
                       accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                <?php if (!empty($formData['image_path'])): ?>
                    <small class="muted-note">Foto aktuale: <?= e($formData['image_path']) ?></small>
                <?php endif; ?>
            </div>

            <?php if ((int) $formData['id'] === 0): ?>
                <div class="form-group">
                    <label for="stock_qty">Stoku fillestar (0–10000) *</label>
                    <input type="number"
                           id="stock_qty"
                           name="stock_qty"
                           min="0"
                           max="10000"
                           value="<?= e($formData['stock_qty']) ?>"
                           required>
                </div>
            <?php else: ?>
                <div class="form-group">
                    <label>Stoku aktual</label>
                    <div class="stock-readonly-box">
                        <span><strong><?= e($formData['stock_qty']) ?> copë</strong></span>
                        <a href="<?= e(url('admin/manage_stock.php?item_id=' . (int) $formData['id'])) ?>">
                            Përditëso te «Stoku &amp; Furnizimi» →
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="form-group">
            <label for="description">Përshkrimi *</label>
            <textarea id="description"
                      name="description"
                      rows="3"
                      placeholder="Përbërësit kryesorë dhe mënyra e përgatitjes..."
                      required><?= e($formData['description']) ?></textarea>
        </div>

        <div class="form-check">
            <input type="checkbox"
                   id="is_available"
                   name="is_available"
                   value="1"
                   <?= (int) $formData['is_available'] === 1 ? 'checked' : '' ?>>
            <label for="is_available">Artikulli është në dispozicion për porosi</label>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                <?= (int) $formData['id'] > 0 ? 'Ruaj Ndryshimet' : 'Shto në Meny' ?>
            </button>
            <?php if ((int) $formData['id'] > 0): ?>
                <a href="<?= e(url('admin/manage_menu.php')) ?>" class="btn btn-outline">Anulo Redaktimin</a>
            <?php endif; ?>
        </div>
    </form>
</section>

<section class="card">
    <h2>Lista e Artikujve (<?= e(count($allMenuItems)) ?>)</h2>
    <div class="table-responsive">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Foto</th>
                    <th>Emri</th>
                    <th>Kategoria</th>
                    <th>Çmimi</th>
                    <th>Stoku</th>
                    <th>Statusi</th>
                    <th>Veprimet</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($allMenuItems as $item): ?>
                    <?php $itemStockQty = (int) $item['stock_qty']; ?>
                    <tr>
                        <td>
                            <img src="<?= e(getMenuImageUrl($item['image_path'])) ?>"
                                 alt="<?= e($item['name']) ?>"
                                 class="cart-thumb"
                                 loading="lazy"
                                 decoding="async">
                        </td>
                        <td>
                            <strong><?= e($item['name']) ?></strong><br>
                            <small class="muted-note"><?= e(mb_strimwidth((string) $item['description'], 0, 70, '...')) ?></small>
                        </td>
                        <td><?= e($item['category_name']) ?></td>
                        <td><strong><?= e(formatPrice($item['price'])) ?></strong></td>
                        <td>
                            <div class="stock-cell">
                                <?php if ($itemStockQty <= 0): ?>
                                    <span class="badge badge-cancelled">Pa stok</span>
                                <?php elseif ($itemStockQty <= 5): ?>
                                    <span class="badge badge-pending"><?= e($itemStockQty) ?> copë</span>
                                <?php else: ?>
                                    <span class="badge badge-delivered"><?= e($itemStockQty) ?> copë</span>
                                <?php endif; ?>
                                <a href="<?= e(url('admin/manage_stock.php?item_id=' . (int) $item['id'])) ?>" class="stock-quick-link">Furnizo</a>
                            </div>
                        </td>
                        <td>
                            <?php if ((int) $item['is_available'] === 1): ?>
                                <span class="badge badge-delivered">Në dispozicion</span>
                            <?php else: ?>
                                <span class="badge badge-cancelled">Jo aktiv</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="action-buttons">
                                <a href="<?= e(url('admin/manage_menu.php?edit=' . $item['id'])) ?>"
                                   class="btn btn-outline btn-sm">
                                    Redakto
                                </a>

                                <form action="<?= e(url('admin/manage_menu.php')) ?>" method="post" class="inline-form">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="item_id" value="<?= e($item['id']) ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= (int) $item['is_available'] === 1 ? 'Çaktivizo' : 'Aktivizo' ?>
                                    </button>
                                </form>

                                <form action="<?= e(url('admin/manage_menu.php')) ?>"
                                      method="post"
                                      class="inline-form"
                                      onsubmit="return confirm('A jeni i sigurt që dëshironi ta fshini këtë artikull?');">
                                    <?= csrfField() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="item_id" value="<?= e($item['id']) ?>">
                                    <button type="submit" class="btn btn-danger btn-sm">Fshi</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php include __DIR__ . '/../includes/footer.php'; ?>
