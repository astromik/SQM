<?php

/**
 * Vytvori hash hesla pomoci Argon2id.
 */
function vytvorHashHesla($heslo)
{
    if (!is_string($heslo) || $heslo === '') {
        throw new InvalidArgumentException('Neplatne heslo.');
    }

    if (!defined('PASSWORD_ARGON2ID')) {
        throw new RuntimeException('Argon2id neni dostupny.');
    }

    $hash = password_hash($heslo, PASSWORD_ARGON2ID);

    if ($hash === false) {
        throw new RuntimeException('Hashovani hesla selhalo.');
    }

    return $hash;
}

/**
 * Vytvori hash registracniho klice zarizeni.
 */
function vytvorHashRegistracnihoKlice($regKlic)
{
    if (
        !is_string($regKlic) ||
        preg_match('/\A[A-Za-z0-9]{8}\z/', $regKlic) !== 1
    ) {
        throw new InvalidArgumentException(
            'Neplatny registracni klic.'
        );
    }

    if (!defined('PASSWORD_ARGON2ID')) {
        throw new RuntimeException('Argon2id neni dostupny.');
    }

    $hash = password_hash($regKlic, PASSWORD_ARGON2ID);

    if ($hash === false) {
        throw new RuntimeException(
            'Hashovani registracniho klice selhalo.'
        );
    }

    return $hash;
}

/**
 * Vypocita HMAC identifikatoru session.
 */
function vypocitejSessionHmac($sessionId)
{
    if (
        !is_string($sessionId) ||
        $sessionId === ''
    ) {
        throw new InvalidArgumentException(
            'Neplatny identifikator session.'
        );
    }

    $konfigurace = require __DIR__ . '/tajne/session_hmac_klic.php';

    if (
        !is_array($konfigurace) ||
        !isset($konfigurace['session_hmac_key']) ||
        !is_string($konfigurace['session_hmac_key'])
    ) {
        throw new RuntimeException(
            'Neplatna konfigurace session HMAC klice.'
        );
    }

    $klic = hex2bin($konfigurace['session_hmac_key']);

    if ($klic === false || strlen($klic) !== 32) {
        throw new RuntimeException(
            'Session HMAC klic musi mit 32 bajtu.'
        );
    }

    return hash_hmac('sha256', $sessionId, $klic);
}
