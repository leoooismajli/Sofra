<?php
/**
 * Faqja e regjistrimit të klientëve të rinj.
 * Përdor filter_input_array(), FILTER_VALIDATE_EMAIL, FILTER_VALIDATE_REGEXP,
 * password_hash() dhe prepared statements.
 */

require_once __DIR__ . '/includes/init.php';

if (isLoggedIn()) {
    redirectTo('index.php');
}

$pageTitle = 'Regjistrohu';
$errors = [];
$formData = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $rawInput = filterRegistrationInput();
    $fullName = validateAlbanianName($rawInput['full_name'] ?? '');
    $email = validateEmail($rawInput['email'] ?? '');
    $phone = validatePhone($rawInput['phone'] ?? '');
    $password = (string) ($rawInput['password'] ?? '');
    $passwordConfirm = (string) ($rawInput['password_confirm'] ?? '');

    $formData = [
        'full_name' => trim((string) ($rawInput['full_name'] ?? '')),
        'email'     => trim((string) ($rawInput['email'] ?? '')),
        'phone'     => trim((string) ($rawInput['phone'] ?? '')),
    ];

    if ($fullName === null) {
        $errors[] = 'Emri i plotë duhet të përmbajë vetëm shkronja (2–80 karaktere).';
    }
    if ($email === null) {
        $errors[] = 'Ju lutem shkruani një adresë email të vlefshme.';
    } elseif (mb_strlen($email, 'UTF-8') > 150) {
        $errors[] = 'Adresa email nuk mund të tejkalojë 150 karaktere.';
    }
    if ($phone === null) {
        $errors[] = 'Numri i telefonit nuk është i vlefshëm (p.sh. +383 44 123 456 ose 049 123 456).';
    }
    if (strlen($password) < 6) {
        $errors[] = 'Fjalëkalimi duhet të ketë të paktën 6 karaktere.';
    }
    if ($password !== $passwordConfirm) {
        $errors[] = 'Fjalëkalimet nuk përputhen me njëri-tjetrin.';
    }

    if (empty($errors)) {
        // Kontrollon nëse email-i ekziston tashmë
        $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$email]);

        if ($checkStmt->fetch()) {
            $errors[] = 'Një llogari me këtë adresë email ekziston tashmë.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_BCRYPT);
            $insertStmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, phone, role)
                 VALUES (?, ?, ?, ?, ?)'
            );
            try {
                $insertStmt->execute([$fullName, $email, $passwordHash, $phone, 'customer']);
            } catch (PDOException $e) {
                if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                    $errors[] = 'Një llogari me këtë adresë email ekziston tashmë.';
                } else {
                    throw $e;
                }
            }

            if (empty($errors)) {
                $newUserId = (int) $pdo->lastInsertId();

                session_regenerate_id(true);
                $_SESSION['user_id'] = $newUserId;
                $_SESSION['user_name'] = $fullName;
                $_SESSION['user_email'] = $email;
                $_SESSION['role'] = 'customer';

                setFlash('success', 'Regjistrimi u krye me sukses! Mirë se vini në Restorant "Sofra".');
                redirectTo('menu.php');
            }
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrapper">
    <section class="card auth-card">
        <h1>Krijo Llogari të Re</h1>
        <p class="section-subtitle">Regjistrohuni për të porositur shpejt dhe për të ruajtur historikun e faturave.</p>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul class="error-list">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="<?= e(url('register.php')) ?>" method="post" class="stacked-form">
            <?= csrfField() ?>

            <div class="form-group">
                <label for="full_name">Emri dhe Mbiemri *</label>
                <input type="text"
                       id="full_name"
                       name="full_name"
                       value="<?= e($formData['full_name']) ?>"
                       placeholder="p.sh. Blendon Berisha"
                       required>
            </div>

            <div class="form-group">
                <label for="email">Adresa Email *</label>
                <input type="email"
                       id="email"
                       name="email"
                       value="<?= e($formData['email']) ?>"
                       placeholder="emri@shembull.com"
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
                <label for="password">Fjalëkalimi (min. 6 karaktere) *</label>
                <input type="password"
                       id="password"
                       name="password"
                       minlength="6"
                       required>
            </div>

            <div class="form-group">
                <label for="password_confirm">Konfirmo Fjalëkalimin *</label>
                <input type="password"
                       id="password_confirm"
                       name="password_confirm"
                       minlength="6"
                       required>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Regjistrohu</button>
        </form>

        <p class="auth-switch">
            Keni tashmë llogari? <a href="<?= e(url('login.php')) ?>">Kyçuni këtu</a>
        </p>
    </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
