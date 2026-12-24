<?php
/**
 * Funksionet ndihmëse qendrore të aplikacionit Restorant "Sofra".
 * Përfshin: mbrojtjen XSS, CSRF, kontrollin e roleve, cookie të enkriptuara,
 * shportën, orarin javor me Date/Time, dhe leximin/shkrimin/ngarkimin e skedarëve.
 */

/**
 * Kodon tekstin për shfaqje të sigurt në HTML (mbrojtje nga XSS).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', false);
}

/**
 * Ndërton URL-në e plotë relative ndaj BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return (BASE_URL !== '' ? BASE_URL : '') . '/' . $clean;
}

/**
 * Ridrejton shfletuesin te një rrugë brenda aplikacionit dhe ndalon ekzekutimin.
 */
function redirectTo(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Formaton çmimin në Euro (€).
 */
function formatPrice(float|int|string $amount): string
{
    return number_format((float) $amount, 2, '.', ',') . ' €';
}

/**
 * Kthen tekst të pastër UTF-8 nga vlera e pastruar me FILTER_SANITIZE_SPECIAL_CHARS.
 */
function decodeSanitizedText(?string $value): string
{
    return html_entity_decode(trim((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Vendos një mesazh të shkurtër (flash message) në sesion.
 */
function setFlash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type, // 'success', 'error', 'info'
        'message' => $message,
    ];
}

/**
 * Lexon dhe fshin mesazhin e shkurtër nga sesioni.
 */
function getFlash(): ?array
{
    if (empty($_SESSION['flash']) || !is_array($_SESSION['flash'])) {
        return null;
    }

    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/* ============================================================================
 * Mbrojtja CSRF
 * ============================================================================ */

function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(getCsrfToken()) . '">';
}

function verifyCsrfToken(?string $token): bool
{
    if (!is_string($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function requireValidCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!verifyCsrfToken(is_string($token) ? $token : null)) {
        setFlash('error', 'Kërkesa e sigurisë (CSRF) skadoi ose është e pavlefshme. Ju lutem provoni përsëri.');
        $referer = $_SERVER['HTTP_REFERER'] ?? '';
        $parsedPath = parse_url($referer, PHP_URL_PATH) ?? '';
        $parsedQuery = parse_url($referer, PHP_URL_QUERY);
        if (
            $parsedPath !== ''
            && !str_starts_with($parsedPath, '//')
            && !str_contains($parsedPath, '\\')
            && str_starts_with($parsedPath, BASE_URL . '/')
        ) {
            $safeTarget = $parsedPath . ($parsedQuery ? '?' . $parsedQuery : '');
            header('Location: ' . str_replace(["\r", "\n"], '', $safeTarget));
            exit;
        }
        redirectTo('index.php');
    }
}

/* ============================================================================
 * Autentikimi dhe Rolet
 * ============================================================================ */

function isLoggedIn(): bool
{
    return !empty($_SESSION['user_id']);
}

function isAdmin(): bool
{
    return isLoggedIn() && (($_SESSION['role'] ?? '') === 'admin');
}

function currentUser(): ?array
{
    if (!isLoggedIn()) {
        return null;
    }

    return [
        'id'    => (int) $_SESSION['user_id'],
        'name'  => (string) ($_SESSION['user_name'] ?? ''),
        'email' => (string) ($_SESSION['user_email'] ?? ''),
        'role'  => (string) ($_SESSION['role'] ?? 'customer'),
    ];
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        setFlash('error', 'Ju lutem kyçuni në llogarinë tuaj për të vazhduar.');
        redirectTo('login.php');
    }
}

function requireAdmin(): void
{
    if (!isLoggedIn()) {
        setFlash('error', 'Qasja në panelin e administratorit kërkon kyçje.');
        redirectTo('login.php');
    }

    if (!isAdmin()) {
        setFlash('error', 'Nuk keni leje të mjaftueshme për këtë faqe.');
        redirectTo('index.php');
    }

    global $pdo;
    $stmt = $pdo->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $row = $stmt->fetch();

    if (!$row) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['cart'] = [];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        setFlash('error', 'Llogaria juaj nuk u gjet më. Ju lutemi kyçuni përsëri.');
        redirectTo('login.php');
    }

    if (($row['role'] ?? '') !== 'admin') {
        $_SESSION['role'] = (string) $row['role'];
        setFlash('error', 'Nuk keni leje të mjaftueshme për këtë faqe.');
        redirectTo('index.php');
    }
}

/* ============================================================================
 * Cookies të Enkriptuara (me AES-256-CBC nga crypto.php)
 * ============================================================================ */

function getCookiePath(): string
{
    return BASE_URL !== '' ? BASE_URL . '/' : '/';
}

function setEncryptedCookie(string $name, string $plainValue, int $days = 30): void
{
    $encrypted = encryptData($plainValue);
    setcookie($name, $encrypted, [
        'expires'  => time() + ($days * 86400),
        'path'     => getCookiePath(),
        'secure'   => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function getEncryptedCookie(string $name): ?string
{
    if (empty($_COOKIE[$name]) || !is_string($_COOKIE[$name])) {
        return null;
    }
    return decryptData($_COOKIE[$name]);
}

function deleteAppCookie(string $name): void
{
    setcookie($name, '', [
        'expires'  => time() - 3600,
        'path'     => getCookiePath(),
        'secure'   => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[$name]);
}

/* ============================================================================
 * Shporta e Blerjeve (Varg shumëdimensional në $_SESSION['cart'])
 * ============================================================================ */

function getCartItems(): array
{
    return isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? $_SESSION['cart'] : [];
}

function getCartCount(): int
{
    $count = 0;
    foreach (getCartItems() as $item) {
        $count += (int) ($item['qty'] ?? 0);
    }
    return $count;
}

function getCartTotal(): float
{
    $total = 0.0;
    foreach (getCartItems() as $item) {
        $total += ((float) ($item['price'] ?? 0)) * ((int) ($item['qty'] ?? 0));
    }
    return round($total, 2);
}

function addToCart(array $menuItem, int $qty = 1): void
{
    $itemId = (int) $menuItem['id'];
    $existingQty = isset($_SESSION['cart'][$itemId]) ? (int) $_SESSION['cart'][$itemId]['qty'] : 0;
    $newQty = min(50, $existingQty + $qty);

    $_SESSION['cart'][$itemId] = [
        'id'         => $itemId,
        'name'       => (string) $menuItem['name'],
        'price'      => (float) $menuItem['price'],
        'qty'        => $newQty,
        'image_path' => $menuItem['image_path'] ?? null,
    ];
}

function updateCartItem(int $itemId, int $qty): void
{
    if (!isset($_SESSION['cart'][$itemId])) {
        return;
    }

    if ($qty <= 0) {
        unset($_SESSION['cart'][$itemId]);
        return;
    }

    $_SESSION['cart'][$itemId]['qty'] = min(50, $qty);
}

function removeCartItem(int $itemId): void
{
    unset($_SESSION['cart'][$itemId]);
}

function clearCart(): void
{
    $_SESSION['cart'] = [];
}

/* ============================================================================
 * Vargjet Shumëdimensionale: Orari Javor dhe Data/Ora në Shqip
 * ============================================================================ */

/**
 * Kthen orarin javor të restorantit si varg shumëdimensional.
 */
function getWeeklySchedule(): array
{
    return [
        'E Hënë'    => ['hapja' => '08:00', 'mbyllja' => '23:00'],
        'E Martë'   => ['hapja' => '08:00', 'mbyllja' => '23:00'],
        'E Mërkurë' => ['hapja' => '08:00', 'mbyllja' => '23:00'],
        'E Enjte'   => ['hapja' => '08:00', 'mbyllja' => '23:00'],
        'E Premte'  => ['hapja' => '08:00', 'mbyllja' => '23:30'],
        'E Shtunë'  => ['hapja' => '09:00', 'mbyllja' => '23:30'],
        'E Diel'    => ['hapja' => '10:00', 'mbyllja' => '22:00'],
    ];
}

/**
 * Kthen emrin e ditës në shqip bazuar në një timestamp.
 */
function getAlbanianDayName(?int $timestamp = null): string
{
    $days = [
        1 => 'E Hënë',
        2 => 'E Martë',
        3 => 'E Mërkurë',
        4 => 'E Enjte',
        5 => 'E Premte',
        6 => 'E Shtunë',
        7 => 'E Diel',
    ];

    $dayNumber = (int) date('N', $timestamp ?? time());
    return $days[$dayNumber] ?? 'E Hënë';
}

/**
 * Kontrollon nëse restoranti është aktualisht "Hapur tani" apo "Mbyllur"
 * duke përdorur DateTime, strtotime() dhe orarin javor.
 */
function isRestaurantOpen(): array
{
    $orariJavor = getWeeklySchedule();
    $todayName = getAlbanianDayName();
    $todayHours = $orariJavor[$todayName];

    $now = new DateTime();
    $todayDate = $now->format('Y-m-d');

    $openTimestamp = strtotime($todayDate . ' ' . $todayHours['hapja']);
    $closeTimestamp = strtotime($todayDate . ' ' . $todayHours['mbyllja']);
    $currentTimestamp = $now->getTimestamp();

    $isOpen = ($currentTimestamp >= $openTimestamp && $currentTimestamp <= $closeTimestamp);

    return [
        'is_open'      => $isOpen,
        'status_label' => $isOpen ? 'Hapur tani' : 'Mbyllur',
        'today_name'   => $todayName,
        'today_hours'  => $todayHours,
    ];
}

/**
 * Formaton një datë/orë nga MySQL ose timestamp në formatin shqip (p.sh. 16 Dhjetor 2026, 14:30).
 */
function formatAlbanianDateTime(string $dateTimeStr): string
{
    $months = [
        1  => 'Janar',
        2  => 'Shkurt',
        3  => 'Mars',
        4  => 'Prill',
        5  => 'Maj',
        6  => 'Qershor',
        7  => 'Korrik',
        8  => 'Gusht',
        9  => 'Shtator',
        10 => 'Tetor',
        11 => 'Nëntor',
        12 => 'Dhjetor',
    ];

    try {
        $dt = new DateTime($dateTimeStr);
    } catch (Exception) {
        return $dateTimeStr;
    }

    $day = $dt->format('d');
    $month = $months[(int) $dt->format('n')] ?? $dt->format('m');
    $year = $dt->format('Y');
    $time = $dt->format('H:i');

    return "{$day} {$month} {$year}, {$time}";
}

/**
 * Kthen datën dhe orën aktuale të formatuar plotësisht në shqip.
 */
function formatCurrentAlbanianDateTime(): string
{
    $dayName = getAlbanianDayName();
    return $dayName . ', ' . formatAlbanianDateTime(date('Y-m-d H:i:s'));
}

/**
 * Llogarit kohën e parashikuar të dërgesës (+35 minuta) me strtotime() dhe DateTime.
 */
function getEstimatedDeliveryTime(int $minutes = 35): string
{
    $estimatedTs = strtotime("+{$minutes} minutes");
    $dt = new DateTime();
    $dt->setTimestamp($estimatedTs);

    return $dt->format('H:i');
}

/* ============================================================================
 * Puna me Skedarë (File Handling: Lexim, Shkrim, Log dhe Ngarkim Fotosh)
 * ============================================================================ */

/**
 * Lexon njoftimin ditor nga data/njoftime.txt me file_exists(), fopen(), fgets(), fclose().
 */
function readDailyNotice(): string
{
    if (!file_exists(NOTICE_FILE)) {
        return 'Mirë se vini në Restorant "Sofra"! Sot ju shërbejmë ushqime të freskëta tradicionale dhe pica nga furra e drurit.';
    }

    $handle = fopen(NOTICE_FILE, 'r');
    if ($handle === false) {
        return '';
    }

    $lines = [];
    try {
        if (!flock($handle, LOCK_SH)) {
            return '';
        }
        while (($line = fgets($handle)) !== false) {
            $lines[] = $line;
        }
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    return trim(implode('', $lines));
}

/**
 * Ruan njoftimin ditor në data/njoftime.txt nga paneli i administratorit.
 */
function saveDailyNotice(string $content): bool
{
    if (!is_dir(DATA_DIR)) {
        mkdir(DATA_DIR, 0755, true);
    }

    $handle = fopen(NOTICE_FILE, 'c');
    if ($handle === false) {
        return false;
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            return false;
        }
        ftruncate($handle, 0);
        rewind($handle);
        $written = fwrite($handle, trim($content) . PHP_EOL);
        fflush($handle);
        return $written !== false;
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Krijon skedarin e faturës në receipts/porosia_<order_id>.txt me fopen/fwrite/fclose.
 *
 * @throws OrderException nëse krijimi i skedarit dështon
 */
function createOrderReceipt(array $orderData, array $items, ?string $cardLast4 = null): string
{
    if (!is_dir(RECEIPTS_DIR)) {
        mkdir(RECEIPTS_DIR, 0755, true);
    }

    $orderId = (int) $orderData['id'];
    $filename = "porosia_{$orderId}.txt";
    $filePath = RECEIPTS_DIR . '/' . $filename;

    $handle = fopen($filePath, 'c');
    if ($handle === false) {
        throw new OrderException('Nuk u arrit të krijohet skedari i faturës.');
    }

    try {
        if (!flock($handle, LOCK_EX)) {
            throw new OrderException('Nuk u arrit të merret kyçi për shkrimin e faturës.');
        }
        $sep = str_repeat('=', 56) . PHP_EOL;
        $line = str_repeat('-', 56) . PHP_EOL;

        $content  = $sep;
        $content .= "               RESTORANT \"SOFRA\" - FATURA               " . PHP_EOL;
        $content .= $sep;
        $content .= "Nr. i Porosisë : #" . $orderId . PHP_EOL;
        $content .= "Data & Ora     : " . formatAlbanianDateTime((string) $orderData['created_at']) . PHP_EOL;
        $content .= "Statusi        : " . (string) $orderData['status'] . PHP_EOL;
        $content .= "Klienti        : " . decodeSanitizedText((string) $orderData['customer_name']) . PHP_EOL;
        $content .= "Telefoni       : " . (string) $orderData['phone'] . PHP_EOL;
        $content .= "Adresa         : " . decodeSanitizedText((string) $orderData['delivery_address']) . PHP_EOL;

        if (!empty($orderData['notes'])) {
            $content .= "Shënime        : " . decodeSanitizedText((string) $orderData['notes']) . PHP_EOL;
        }

        $content .= "Dërgesa rreth  : " . getEstimatedDeliveryTime(35) . " (+35 minuta)" . PHP_EOL;
        if ($cardLast4 !== null && preg_match('/^\d{4}$/', $cardLast4) === 1) {
            $content .= "Pagesa: Kartelë (**** {$cardLast4})" . PHP_EOL;
        }
        $content .= $line;
        $content .= sprintf("%-28s %5s %9s %11s\n", "Artikulli", "Sasia", "Çmimi", "Nëntotali");
        $content .= $line;

        foreach ($items as $item) {
            $name = decodeSanitizedText((string) $item['name']);
            if (mb_strlen($name) > 26) {
                $name = mb_substr($name, 0, 25) . '…';
            }
            $qty = (int) $item['qty'];
            $price = (float) $item['price'];
            $sub = $price * $qty;
            $content .= sprintf("%-28s %5d %7.2f € %9.2f €\n", $name, $qty, $price, $sub);
        }

        $content .= $line;
        $content .= sprintf("TOTALI PËR PAGESË: %35.2f €\n", (float) $orderData['total_price']);
        $content .= $sep;
        $content .= "Ju faleminderit që zgjodhët Restorant \"Sofra\"! Ju bëftë mirë!" . PHP_EOL;

        ftruncate($handle, 0);
        rewind($handle);
        if (fwrite($handle, $content) === false) {
            throw new OrderException('Gabim gjatë shkrimit të përmbajtjes së faturës.');
        }
        fflush($handle);
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    return $filename;
}

/**
 * Shton një rresht përmbledhës për porosinë në logs/orders.log.
 */
function appendOrderLog(int $orderId, string $customerName, float $totalPrice, string $status): void
{
    if (!is_dir(LOGS_DIR)) {
        mkdir(LOGS_DIR, 0755, true);
    }

    $handle = fopen(ORDERS_LOG_FILE, 'a');
    if ($handle === false) {
        return;
    }

    $cleanCustomer = str_replace(["\r", "\n"], ' ', decodeSanitizedText($customerName));
    $logLine = sprintf(
        "[%s] Porosia #%d | Klienti: %s | Totali: %.2f EUR | Statusi: %s%s",
        date('Y-m-d H:i:s'),
        $orderId,
        $cleanCustomer,
        $totalPrice,
        $status,
        PHP_EOL
    );

    try {
        if (flock($handle, LOCK_EX)) {
            fwrite($handle, $logLine);
            fflush($handle);
        }
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

/**
 * Validon dhe ngarkon foton e artikullit të menysë në uploads/menu/.
 *
 * @throws UploadException nëse skedari nuk përmbush kriteret e sigurisë
 */
function handleMenuImageUpload(array $file): ?string
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new UploadException('Ngarkimi i fotografisë dështoi (kodi i gabimit: ' . (int) $file['error'] . ').');
    }

    if (!is_uploaded_file($file['tmp_name'])) {
        throw new UploadException('Skedari i ngarkuar nuk është i vlefshëm.');
    }

    if ((int) $file['size'] > MAX_UPLOAD_SIZE) {
        throw new UploadException('Madhësia e fotos tejkalon kufirin maksimal prej 2 MB.');
    }

    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_IMAGE_EXTENSIONS, true)) {
        throw new UploadException('Formati i fotos nuk lejohet. Lejohen vetëm: JPG, JPEG, PNG dhe WEBP.');
    }

    // Kontroll i dyfishtë i llojit real MIME përmes finfo dhe getimagesize()
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $realMime = $finfo !== false ? finfo_file($finfo, $file['tmp_name']) : false;

    if ($realMime === false || !in_array($realMime, ALLOWED_IMAGE_MIMES, true)) {
        throw new UploadException('Përmbajtja reale e skedarit nuk korrespondon me një imazh të lejuar.');
    }

    $imageInfo = @getimagesize($file['tmp_name']);
    if ($imageInfo === false || empty($imageInfo['mime']) || !in_array($imageInfo['mime'], ALLOWED_IMAGE_MIMES, true)) {
        throw new UploadException('Skedari i zgjedhur nuk është një imazh valid.');
    }

    if (!is_dir(UPLOAD_MENU_DIR)) {
        mkdir(UPLOAD_MENU_DIR, 0755, true);
    }

    $safeFilename = uniqid('menu_', true) . '.' . $extension;
    $destination = UPLOAD_MENU_DIR . '/' . $safeFilename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        throw new UploadException('Nuk u arrit të ruhet fotografia në server.');
    }

    return $safeFilename;
}

/**
 * Fshin foton ekzistuese të menysë nëse ndodhet në dosjen uploads/menu/.
 */
function deleteMenuImage(?string $filename): void
{
    if (empty($filename)) {
        return;
    }

    $safeName = basename($filename);
    $fullPath = UPLOAD_MENU_DIR . '/' . $safeName;
    if (is_file($fullPath)) {
        @unlink($fullPath);
    }
}

/**
 * Kthen URL-në e fotos së artikullit ose imazhin default placeholder nëse mungon.
 */
function getMenuImageUrl(?string $imagePath): string
{
    if (!empty($imagePath)) {
        $safeName = basename($imagePath);
        if (is_file(UPLOAD_MENU_DIR . '/' . $safeName)) {
            return url('uploads/menu/' . rawurlencode($safeName));
        }
    }

    return url('assets/img/placeholder.svg');
}

/**
 * Kthen klasën CSS për shfaqjen e statusit të porosisë.
 */
function getStatusBadgeClass(string $status): string
{
    return match ($status) {
        'Në pritje'     => 'badge-pending',
        'Në përgatitje' => 'badge-preparing',
        'E dorëzuar'    => 'badge-delivered',
        'E anuluar'     => 'badge-cancelled',
        default         => 'badge-neutral',
    };
}
