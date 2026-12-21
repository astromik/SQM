<?php

/**
 * Vygeneruje nahodily sestimistny overovaci kod.
 * Kod vraci jako retezec, aby zustaly zachovany uvodni nuly.
 */
function vygenerujOverovaciKod()
{
    return str_pad(
        (string) random_int(0, 999999),
        6,
        '0',
        STR_PAD_LEFT
    );
}

/**
 * Vypocita HMAC-SHA-256 z overovaciho kodu.
 * Vraci 64 znaku v hexadecimalnim zapisu.
 */
function vypocitejOverovaciKodHmac($kod)
{
    if (!is_string($kod) || !preg_match('/\A[0-9]{6}\z/', $kod)) {
        throw new InvalidArgumentException('Neplatny format overovaciho kodu.');
    }

    $konfigurace = require __DIR__ . '/tajne/overovaci_kod_klic.php';

    if (
        !is_array($konfigurace) ||
        !isset($konfigurace['verification_code_hmac_key']) ||
        !is_string($konfigurace['verification_code_hmac_key'])
    ) {
        throw new RuntimeException('Neplatna konfigurace overovaciho klice.');
    }

    $klic = hex2bin($konfigurace['verification_code_hmac_key']);

    if ($klic === false || strlen($klic) !== 32) {
        throw new RuntimeException('Neplatny overovaci klic.');
    }

    return hash_hmac('sha256', $kod, $klic);
}
