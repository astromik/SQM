<?php

/**
 * Pripravi logovaci soubor pred zahajenim zalohovani.
 *
 * Pri dosazeni velikosti 1 MiB provede rotaci logu.
 * Funkce musi byt volana po ziskani spolecneho zamku.
 *
 * Vraci true pri uspechu, jinak false.
 */
function pripravLogZalohovani()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $cesta = $konfigurace['log_soubor'];
    $archiv = $cesta . '.1';

    $maxVelikost = 1024 * 1024;

    clearstatcache();

    // Odmitnuti symbolickych odkazu.
    if (is_link($cesta) || is_link($archiv)) {
        return false;
    }

    // Kontrola existujiciho archivovaneho logu.
    if (file_exists($archiv)) {

        if (!is_file($archiv)) {
            return false;
        }

        if (!@chmod($archiv, 0600)) {
            return false;
        }
    }

    // Kontrola existujiciho aktivniho logu.
    if (file_exists($cesta)) {

        if (!is_file($cesta)) {
            return false;
        }

        if (!@chmod($cesta, 0600)) {
            return false;
        }

        $velikost = @filesize($cesta);

        if ($velikost === false) {
            return false;
        }

        // Rotace logu.
        if ($velikost >= $maxVelikost) {

            if (!@rename($cesta, $archiv)) {
                return false;
            }
        }
    }

    // Otevreni nebo vytvoreni aktivniho logu.
    $puvodniUmask = umask(0077);

    try {

        $soubor = @fopen($cesta, 'ab');

    } finally {

        umask($puvodniUmask);
    }

    if ($soubor === false) {
        return false;
    }

    $zavreno = fclose($soubor);

    if (!$zavreno) {
        return false;
    }

    if (!@chmod($cesta, 0600)) {
        return false;
    }

    clearstatcache(true, $cesta);

    return is_file($cesta) && is_writable($cesta);
}


/**
 * Zapise jeden radek do logovaciho souboru.
 *
 * Povolene urovne: INFO, WARNING, ERROR.
 * Povolene kategorie: SYSTEM, DB, CSV, FOTO.
 *
 * Vraci true pri uspechu, jinak false.
 */
function zapisLogZalohovani(
    $uroven,
    $kategorie,
    $zprava
) {
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $povoleneUrovne = array(
        'INFO',
        'WARNING',
        'ERROR'
    );

    $povoleneKategorie = array(
        'SYSTEM',
        'DB',
        'CSV',
        'FOTO'
    );

    if (
        !in_array($uroven, $povoleneUrovne, true) ||
        !in_array($kategorie, $povoleneKategorie, true) ||
        !is_string($zprava) ||
        trim($zprava) === ''
    ) {
        return false;
    }

    // Odstraneni ridicich znaku ze zpravy.
    // Kazda udalost musi zabirat pouze jeden radek.
    $zprava = preg_replace(
        '/[\x00-\x1F\x7F]+/',
        ' ',
        $zprava
    );

    $zprava = trim($zprava);

    if ($zprava === '') {
        return false;
    }

    // Aktualni datum a cas.
    $datum = new DateTimeImmutable(
        'now',
        new DateTimeZone(
            $konfigurace['casove_pasmo']
        )
    );

    // Sestaveni logovaciho radku.
    $radek = $datum->format('Y-m-d H:i:s')
        . ' [' . $uroven . ']'
        . ' [' . $kategorie . '] '
        . $zprava
        . PHP_EOL;

    $cesta = $konfigurace['log_soubor'];

    // Log musi byt predem pripraven.
    if (is_link($cesta) || !is_file($cesta)) {
        return false;
    }

    // Pripojeni radku na konec souboru.
    $zapsano = @file_put_contents(
        $cesta,
        $radek,
        FILE_APPEND | LOCK_EX
    );

    return $zapsano === strlen($radek);
}