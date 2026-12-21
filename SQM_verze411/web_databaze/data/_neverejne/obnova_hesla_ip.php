<?php

/**
 * Vytvori binarni HMAC-SHA-256 hash IP adresy.
 *
 * Vraci 32 bajtu pro ulozeni do databaze.
 */
function vytvorHashIpObnovyHesla($ipAdresa)
{
    if (
        !is_string($ipAdresa) ||
        filter_var($ipAdresa, FILTER_VALIDATE_IP) === false
    ) {
        throw new InvalidArgumentException(
            'Neplatna IP adresa.'
        );
    }

    $klice = require __DIR__ . '/tajne/klice.php';

    if (
        !is_array($klice) ||
        !isset($klice['email_hmac_key']) ||
        !is_string($klice['email_hmac_key'])
    ) {
        throw new RuntimeException(
            'Chybi HMAC klic.'
        );
    }

    $hlavniKlic = base64_decode(
        $klice['email_hmac_key'],
        true
    );

    if (
        $hlavniKlic === false ||
        strlen($hlavniKlic) !== 32
    ) {
        throw new RuntimeException(
            'Neplatny HMAC klic.'
        );
    }

    // Odvozeni samostatneho klice pro IP adresy.
    $ipKlic = hash_hmac(
        'sha256',
        'SQM-obnova-hesla-IP-v1',
        $hlavniKlic,
        true
    );

    // Normalizace IPv4 a IPv6 na binarni podobu.
    $ipBinarni = inet_pton($ipAdresa);

    if ($ipBinarni === false) {
        throw new InvalidArgumentException(
            'Neplatna IP adresa.'
        );
    }

    return hash_hmac(
        'sha256',
        $ipBinarni,
        $ipKlic,
        true
    );
}
