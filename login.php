<?php
/**
 * Faqja e kyçjes së përdoruesve (Login).
 * Përdor password_verify(), session_regenerate_id(true), CSRF token dhe
 * cookie të enkriptuar "Mbaj mend" me AES-256-CBC.
 */

require_once __DIR__ . '/includes/init.php';

if (isLoggedIn()) {
    redirectTo(isAdmin() ? 'admin/dashboard.php' : 'index.php');
}

$pageTitle = 'Kyçu';
$errors = [];

$isLoggedOut = isset($_GET['logged_out']);

// Lexon cookie-n e enkriptuar "Mbaj mend" nëse përdoruesi nuk sapo është çkyçur
if ($isLoggedOut) {
    $emailValue = '';
    $rememberChecked = false;
} else {
    $rememberedEmail = getEncryptedCookie('remember_email');
    $emailValue = $rememberedEmail ?? '';
    $rememberChecked = ($rememberedEmail !== null);
}

if (filter_input(INPUT_GET, 'logged_out', FILTER_VALIDATE_INT) === 1) {
    $infoLogout = 'Jeni çkyçur me sukses nga llogaria juaj.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();

    $rawEmail = filter_input(INPUT_POST, 'email', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW);
    $email = validateEmail($rawEmail);
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $rememberMe = isset($_POST['remember_me']);

    $emailValue = trim((string) $rawEmail);
    $rememberChecked = $rememberMe;

    if ($email === null) {
        $errors[] = 'Ju lutem shkruani një adresë email të vlefshme.';
    }
    if ($password === '') {
        $errors[] = 'Ju lutem shkruani fjalëkalimin.';
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id, full_name, email, password_hash, role FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, (string) $user['password_hash'])) {
            // Rigjeneron ID-në e sesionit për parandalimin e Session Fixation
            session_regenerate_id(true);

            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['user_name'] = (string) $user['full_name'];
            $_SESSION['user_email'] = (string) $user['email'];
            $_SESSION['role'] = (string) $user['role'];

            // Ruan ose fshin cookie-n e enkriptuar "Mbaj mend"
            if ($rememberMe) {
                setEncryptedCookie('remember_email', (string) $user['email'], 30);
            } else {
                deleteAppCookie('remember_email');
            }

            setFlash('success', 'Mirë se u kthyet, ' . $user['full_name'] . '!');
            redirectTo($user['role'] === 'admin' ? 'admin/dashboard.php' : 'menu.php');
        } else {
            $errors[] = 'Email-i ose fjalëkalimi nuk janë të saktë.';
        }
    }
}

include __DIR__ . '/includes/header.php';
?>

<div class="auth-wrapper">
    <section class="card auth-card">
        <h1>Kyçu në Llogari</h1>
        <p class="section-subtitle">Hyni për të përfunduar porosinë dhe për të parë faturat tuaja.</p>

        <?php if (!empty($infoLogout)): ?>
            <div class="alert alert-info"><?= e($infoLogout) ?></div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <ul class="error-list">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="<?= e(url('login.php')) ?>" method="post" class="stacked-form" autocomplete="off">
            <?= csrfField() ?>

            <div class="form-group">
                <label for="email">Adresa Email</label>
                <input type="email"
                       id="email"
                       name="email"
                       value="<?= e($emailValue) ?>"
                       placeholder="shembull@sofra.ks"
                       autocomplete="off"
                       required>
            </div>

            <div class="form-group">
                <label for="password">Fjalëkalimi</label>
                <input type="password"
                       id="password"
                       name="password"
                       value=""
                       autocomplete="<?= $isLoggedOut ? 'new-password' : 'off' ?>"
                       required>
            </div>

            <div class="form-check">
                <input type="checkbox"
                       id="remember_me"
                       name="remember_me"
                       value="1"
                       <?= $rememberChecked ? 'checked' : '' ?>>
                <label for="remember_me">Mbaj mend email-in tim (ruhet në cookie të enkriptuar)</label>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Kyçu</button>
        </form>

        <p class="auth-switch">
            Nuk keni llogari? <a href="<?= e(url('register.php')) ?>">Regjistrohuni këtu</a>
        </p>
    </section>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
