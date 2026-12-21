<?php

// Načtení tajných klíčů
$klice = require __DIR__ . '/tajne/klice.php';


/**
 * Zašifruje e-mailovou adresu.
 */
function zasifrujEmail($email)
{
    global $klice;

    $email = normalizujEmail($email);

    $klic = base64_decode($klice['email_encryption_key'], true);

    if ($klic === false || strlen($klic) !== 32) {
        throw new RuntimeException('Neplatný šifrovací klíč.');
    }

    $nonce = random_bytes(12);
    $tag = '';

    $sifrovanyEmail = openssl_encrypt(
        $email,
        'aes-256-gcm',
        $klic,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag
    );

    if ($sifrovanyEmail === false) {
        throw new RuntimeException('Šifrování e-mailu selhalo.');
    }

    return array(
        'email_encrypted' => $sifrovanyEmail . $tag,
        'email_nonce' => $nonce
    );
}



/**
 * Dešifruje e-mailovou adresu.
 */
function desifrujEmail($sifrovanyEmail, $nonce)
{
    global $klice;

    $klic = base64_decode($klice['email_encryption_key'], true);

    if ($klic === false || strlen($klic) !== 32) {
        throw new RuntimeException('Neplatný šifrovací klíč.');
    }

    if (strlen($nonce) !== 12 || strlen($sifrovanyEmail) < 16) {
        throw new RuntimeException('Neplatná šifrovaná data.');
    }

    $tag = substr($sifrovanyEmail, -16);
    $sifrovanaData = substr($sifrovanyEmail, 0, -16);

    $email = openssl_decrypt(
        $sifrovanaData,
        'aes-256-gcm',
        $klic,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag
    );

    if ($email === false) {
        throw new RuntimeException('Dešifrování e-mailu selhalo.');
    }

    return $email;
}




/**
 * Vypočítá HMAC e-mailové adresy pro vyhledávání.
 */
function vypocitejEmailHmac($email)
{
    global $klice;

    $email = normalizujEmail($email);

    $klic = base64_decode($klice['email_hmac_key'], true);

    if ($klic === false || strlen($klic) !== 32) {
        throw new RuntimeException('Neplatný HMAC klíč.');
    }

    return hash_hmac('sha256', $email, $klic);
}




/**
 * Sjednotí zápis e-mailové adresy.
 */
function normalizujEmail($email)
{
    if (!is_string($email)) {
        throw new InvalidArgumentException('E-mail musí být text.');
    }

    $email = trim($email);
    $email = strtolower($email);

    if (
        $email === '' ||
        filter_var($email, FILTER_VALIDATE_EMAIL) === false
    ) {
        throw new InvalidArgumentException('Neplatná e-mailová adresa.');
    }

    return $email;
}

