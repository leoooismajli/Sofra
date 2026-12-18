<?php
/**
 * Moduli i enkriptimit dhe dekriptimit (AES-256-CBC).
 * Përdoret për mbrojtjen e të dhënave sensitive në Cookies
 * (p.sh. "Mbaj mend" dhe adresa e fundit e dërgesës).
 */

const SOFRA_CIPHER_METHOD = 'AES-256-CBC';

/**
 * Gjeneron çelësin binar 256-bit nga çelësi sekret i konfigurimit.
 */
function getCryptoBinaryKey(): string
{
    return hash('sha256', APP_SECRET_KEY, true);
}

/**
 * Enkripton një tekst me AES-256-CBC, IV të rastësishëm (random_bytes),
 * verifikim integriteti HMAC-SHA256 dhe kodim Base64.
 */
function encryptData(string $plainText): string
{
    $key = getCryptoBinaryKey();
    $ivLength = openssl_cipher_iv_length(SOFRA_CIPHER_METHOD);
    $iv = random_bytes($ivLength);

    $cipherRaw = openssl_encrypt(
        $plainText,
        SOFRA_CIPHER_METHOD,
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    if ($cipherRaw === false) {
        throw new RuntimeException('Enkriptimi i të dhënave dështoi.');
    }

    // Shton nënshkrim HMAC për të parandaluar manipulimin e cookie-t
    $hmac = hash_hmac('sha256', $iv . $cipherRaw, $key, true);

    return base64_encode($iv . $hmac . $cipherRaw);
}

/**
 * Dekripton të dhënat e enkriptuara me encryptData().
 * Kthen null nëse teksti është i pavlefshëm ose i manipuluar.
 */
function decryptData(string $cipherText): ?string
{
    if ($cipherText === '') {
        return null;
    }

    $decoded = base64_decode($cipherText, true);
    if ($decoded === false) {
        return null;
    }

    $ivLength = openssl_cipher_iv_length(SOFRA_CIPHER_METHOD);
    $hmacLength = 32; // SHA-256 në format binar

    if (strlen($decoded) <= ($ivLength + $hmacLength)) {
        return null;
    }

    $iv = substr($decoded, 0, $ivLength);
    $hmac = substr($decoded, $ivLength, $hmacLength);
    $cipherRaw = substr($decoded, $ivLength + $hmacLength);

    $key = getCryptoBinaryKey();
    $expectedHmac = hash_hmac('sha256', $iv . $cipherRaw, $key, true);

    if (!hash_equals($hmac, $expectedHmac)) {
        return null;
    }

    $plainText = openssl_decrypt(
        $cipherRaw,
        SOFRA_CIPHER_METHOD,
        $key,
        OPENSSL_RAW_DATA,
        $iv
    );

    return $plainText === false ? null : $plainText;
}
