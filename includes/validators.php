<?php
/**
 * Moduli i filtrimit dhe validimit të të dhënave (PHP Filters & Advanced Filters).
 * Përdor filter_input(), filter_var(), filter_input_array(),
 * FILTER_VALIDATE_EMAIL, FILTER_VALIDATE_INT, FILTER_VALIDATE_FLOAT,
 * FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW,
 * min_range/max_range dhe FILTER_VALIDATE_REGEXP.
 */

/**
 * Pastron një tekst të zakonshëm duke larguar karakteret e kontrollit (STRIP_LOW)
 * dhe duke koduar karakteret speciale HTML.
 */
function sanitizeText(?string $value): string
{
    $cleaned = filter_var(
        trim((string) $value),
        FILTER_SANITIZE_SPECIAL_CHARS,
        FILTER_FLAG_STRIP_LOW
    );

    return $cleaned === false ? '' : $cleaned;
}

/**
 * Validon formatin e email-it me FILTER_VALIDATE_EMAIL.
 */
function validateEmail(?string $email): ?string
{
    $trimmed = trim((string) $email);
    $valid = filter_var($trimmed, FILTER_VALIDATE_EMAIL);

    return $valid === false ? null : strtolower($valid);
}

/**
 * Validon emrin e plotë në gjuhën shqipe me FILTER_VALIDATE_REGEXP
 * duke hequr paraprakisht karakteret e kontrollit me FILTER_FLAG_STRIP_LOW.
 */
function validateAlbanianName(?string $name): ?string
{
    $stripped = filter_var(trim((string) $name), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW);
    if ($stripped === false) {
        return null;
    }

    $valid = filter_var($stripped, FILTER_VALIDATE_REGEXP, [
        'options' => [
            'regexp' => '/^[a-zA-ZëçËÇ\s\.\-\']{2,80}$/u',
        ],
    ]);

    return $valid === false ? null : trim($valid);
}

/**
 * Validon numrin e telefonit (formatet e Kosovës dhe Shqipërisë: +383..., 044..., 049..., +355...).
 */
function validatePhone(?string $phone): ?string
{
    $stripped = filter_var(trim((string) $phone), FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW);
    if ($stripped === false) {
        return null;
    }

    $valid = filter_var($stripped, FILTER_VALIDATE_REGEXP, [
        'options' => [
            'regexp' => '/^(\+?(383|355)|0)[0-9\s\-]{7,14}$/',
        ],
    ]);

    return $valid === false ? null : trim($valid);
}

/**
 * Validon emrin e mbajtësit të kartelës (2–100 karaktere: shkronja Unicode, hapësira, viza, apostrofe dhe pika).
 */
function validateCardholderName(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $collapsed = preg_replace('/\s+/u', ' ', trim($value));
    if ($collapsed === null) {
        return null;
    }

    $collapsed = trim($collapsed);
    $length = mb_strlen($collapsed, 'UTF-8');
    if ($length < 2 || $length > 100) {
        return null;
    }

    if (preg_match('/^[\p{L}\s\-\'.]+$/u', $collapsed) !== 1 || preg_match('/\p{L}/u', $collapsed) !== 1) {
        return null;
    }

    return $collapsed;
}

/**
 * Validon numrin e kartelës (13–19 shifra pas heqjes së hapësirave dhe vizave) me algoritmin Luhn.
 * Kthen vetëm shifrat (për nxjerrjen e 4 shifrave të fundit) ose null nëse është i pavlefshëm.
 */
function validateCardNumber(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $digits = str_replace([' ', '-'], '', $value);
    if (preg_match('/^\d{13,19}$/', $digits) !== 1) {
        return null;
    }

    $sum = 0;
    $shouldDouble = false;
    for ($i = strlen($digits) - 1; $i >= 0; $i--) {
        $digit = (int) $digits[$i];
        if ($shouldDouble) {
            $digit *= 2;
            if ($digit > 9) {
                $digit -= 9;
            }
        }
        $sum += $digit;
        $shouldDouble = !$shouldDouble;
    }

    return ($sum % 10 === 0) ? $digits : null;
}

/**
 * Validon datën e skadimit të kartelës në formatin MM/YY dhe refuzon kartelat e skaduara
 * ose vitet joreale (> viti aktual + 20). Muaji aktual mbetet i vlefshëm.
 */
function validateCardExpiry(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $trimmed = trim($value);
    if (preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $trimmed, $matches) !== 1) {
        return null;
    }

    $month = (int) $matches[1];
    $year = (int) ('20' . $matches[2]);
    $currentYear = (int) date('Y');
    $currentMonth = (int) date('m');

    if ($year > $currentYear + 20) {
        return null;
    }
    if ($year < $currentYear || ($year === $currentYear && $month < $currentMonth)) {
        return null;
    }

    return $matches[1] . '/' . $matches[2];
}

/**
 * Validon kodin e sigurisë CVC/CVV (3 ose 4 shifra).
 */
function validateCardCvc(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $trimmed = trim($value);
    if (preg_match('/^\d{3,4}$/', $trimmed) !== 1) {
        return null;
    }

    return $trimmed;
}

/**
 * Validon sasinë e artikujve në shportë (1 deri në 50) me min_range dhe max_range.
 */
function validateQuantity(mixed $qty): ?int
{
    $valid = filter_var($qty, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => 50,
        ],
    ]);

    return $valid === false ? null : $valid;
}

/**
 * Validon çmimin e artikullit (0.50 € deri në 500.00 €) me FILTER_VALIDATE_FLOAT dhe diapazon.
 */
function validatePrice(mixed $price): ?float
{
    $normalized = str_replace(',', '.', trim((string) $price));
    $valid = filter_var($normalized, FILTER_VALIDATE_FLOAT, [
        'options' => [
            'min_range' => 0.50,
            'max_range' => 500.00,
        ],
    ]);

    return $valid === false ? null : round((float) $valid, 2);
}

/**
 * Validon një ID pozitive (> 0) me FILTER_VALIDATE_INT.
 */
function validatePositiveInt(mixed $id): ?int
{
    if (!is_int($id) && !is_string($id)) {
        return null;
    }

    $value = is_string($id) ? trim($id) : $id;
    $valid = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
        ],
    ]);

    return $valid === false ? null : $valid;
}

/**
 * Validon sasinë e pranimit të mallit / furnizimit (1 deri në 1000 copë).
 */
function validateStockRestockQty(mixed $qty): ?int
{
    if (!is_int($qty) && !is_string($qty)) {
        return null;
    }

    $value = is_string($qty) ? trim($qty) : $qty;
    $valid = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 1,
            'max_range' => 1000,
        ],
    ]);

    return $valid === false ? null : $valid;
}

/**
 * Validon gjendjen e stokut (për stok fillestar ose rregullim manual: 0 deri në 10000 copë).
 */
function validateStockLevel(mixed $stock): ?int
{
    if (!is_int($stock) && !is_string($stock)) {
        return null;
    }

    $value = is_string($stock) ? trim($stock) : $stock;
    $valid = filter_var($value, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => 0,
            'max_range' => 10000,
        ],
    ]);

    return $valid === false ? null : $valid;
}

/**
 * Validon emrin opsional të furnitorit (maks. 120 karaktere pas pastrimit).
 * Kthen '' nëse lihet bosh, ose null nëse është i pavlefshëm.
 */
function validateSupplierName(mixed $value): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    if ($cleaned === null) {
        return null;
    }

    $cleaned = trim($cleaned);
    if (mb_strlen($cleaned, 'UTF-8') > 120) {
        return null;
    }

    return $cleaned;
}

/**
 * Validon shënimin / arsyen e lëvizjes së stokut (maks. 255 karaktere).
 * Kur $required është true, kërkon së paku $minLength karaktere.
 */
function validateStockNote(mixed $value, bool $required = false, int $minLength = 3, int $maxLength = 255): ?string
{
    if (!is_string($value)) {
        return null;
    }

    $cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $value);
    if ($cleaned === null) {
        return null;
    }

    $cleaned = trim($cleaned);
    $length = mb_strlen($cleaned, 'UTF-8');

    if ($length > $maxLength) {
        return null;
    }
    if ($required && $length < $minLength) {
        return null;
    }

    return $cleaned;
}

/**
 * Lexon dhe filtron në grup fushat e formularit të regjistrimit (filter_input_array).
 */
function filterRegistrationInput(): array
{
    $args = [
        'full_name' => [
            'filter' => FILTER_UNSAFE_RAW,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'email' => [
            'filter' => FILTER_UNSAFE_RAW,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'phone' => [
            'filter' => FILTER_UNSAFE_RAW,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'password' => FILTER_UNSAFE_RAW,
        'password_confirm' => FILTER_UNSAFE_RAW,
    ];

    $data = filter_input_array(INPUT_POST, $args);
    return is_array($data) ? $data : [];
}

/**
 * Lexon dhe filtron në grup fushat e formularit të porosisë (checkout) me filter_input_array.
 */
function filterCheckoutInput(): array
{
    $args = [
        'customer_name' => [
            'filter' => FILTER_UNSAFE_RAW,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'phone' => [
            'filter' => FILTER_UNSAFE_RAW,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'delivery_address' => [
            'filter' => FILTER_SANITIZE_SPECIAL_CHARS,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'notes' => [
            'filter' => FILTER_SANITIZE_SPECIAL_CHARS,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
    ];

    $data = filter_input_array(INPUT_POST, $args);
    return is_array($data) ? $data : [];
}

/**
 * Lexon dhe filtron në grup fushat e formularit të menysë në panelin admin.
 */
function filterMenuItemInput(): array
{
    $args = [
        'category_id' => [
            'filter'  => FILTER_VALIDATE_INT,
            'options' => ['min_range' => 1],
        ],
        'name' => [
            'filter' => FILTER_SANITIZE_SPECIAL_CHARS,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'description' => [
            'filter' => FILTER_SANITIZE_SPECIAL_CHARS,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'price' => [
            'filter' => FILTER_UNSAFE_RAW,
            'flags'  => FILTER_FLAG_STRIP_LOW,
        ],
        'is_available' => FILTER_VALIDATE_INT,
    ];

    $data = filter_input_array(INPUT_POST, $args);
    return is_array($data) ? $data : [];
}
