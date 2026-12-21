<?php

/**
 * Overi zakladni vlastnosti nahrane panoramaticke
 * fotografie stanoviste.
 *
 * Zatim neprovadi zadny zapis na disk ani do databaze.
 *
 * Pri uspechu vraci rozmery obrazku.
 * Pri chybe vyvola vyjimku.
 */
function overNahranouFotografiiStanoviste(array $soubor)
{
    // Kontrola povinnych udaju o nahranem souboru.
    foreach (array('error', 'size', 'tmp_name') as $pole) {
        if (!array_key_exists($pole, $soubor)) {
            throw new InvalidArgumentException(
                'Neuplne udaje o nahranem souboru.'
            );
        }
    }

    if (
        !is_int($soubor['error']) ||
        $soubor['error'] !== UPLOAD_ERR_OK
    ) {
        throw new RuntimeException(
            'Nahrani fotografie se nezdarilo.'
        );
    }

    // Maximalni velikost 4 MiB.
    if (
        !is_int($soubor['size']) ||
        $soubor['size'] <= 0 ||
        $soubor['size'] > 4 * 1024 * 1024
    ) {
        throw new InvalidArgumentException(
            'Fotografie prekrocila povolenou velikost (4MiB).'
        );
    }

    $tmp = $soubor['tmp_name'];

    if (
        !is_string($tmp) ||
        $tmp === '' ||
        !is_uploaded_file($tmp)
    ) {
        throw new RuntimeException(
            'Neplatny docasny soubor fotografie.'
        );
    }

    // Kontrola skutecneho obrazoveho formatu.
    $informace = @getimagesize($tmp);

    if (
        $informace === false ||
        !isset($informace[0], $informace[1], $informace[2]) ||
        $informace[2] !== IMAGETYPE_JPEG
    ) {
        throw new InvalidArgumentException(
            'Soubor neni platny obrazek JPEG.'
        );
    }

    $sirka = (int) $informace[0];
    $vyska = (int) $informace[1];

    if (
        $sirka <= 0 ||
        $vyska <= 0 ||
        $sirka > 6000 ||
        $vyska > 500
    ) {
        throw new InvalidArgumentException(
            'Fotografie ma nepovolene rozmery (max. 6000 x 500 px).'
        );
    }

    return array(
        'sirka' => $sirka,
        'vyska' => $vyska
    );
}


/**
 * Bezpecne ulozi nahranou JPEG fotografii stanoviste.
 *
 * Predpoklada, ze opravneni uzivatele ke stanovisti
 * bylo overeno volajicim skriptem.
 *
 * Vraci absolutni URL ulozene fotografie.
 * Databazi nemeni.
 */
function ulozFotografiiStanoviste(array $soubor, $skupina)
{
    if (!is_int($skupina) || $skupina <= 0) {
        throw new InvalidArgumentException(
            'Neplatna skupina stanoviste.'
        );
    }

    // Overeni souboru vcetne velikosti, typu a rozmeru.
    overNahranouFotografiiStanoviste($soubor);

    // Nacteni JPEG pomoci knihovny GD.
    $obrazek = @imagecreatefromjpeg($soubor['tmp_name']);

    if ($obrazek === false) {
        throw new InvalidArgumentException(
            'Fotografii nelze dekodovat jako JPEG.'
        );
    }

    $adresar = dirname(__DIR__) . '/uploads/stanoviste';
    $cil = $adresar . '/' . $skupina . '_foto.jpg';
    $docasny = false;

    try {
        if (!is_dir($adresar) || !is_writable($adresar)) {
            throw new RuntimeException(
                'Adresar pro fotografie neni dostupny.'
            );
        }

        // Docasny soubor ve stejnem adresari.
        $docasny = tempnam($adresar, 'sqm_');

        if ($docasny === false) {
            throw new RuntimeException(
                'Nelze vytvorit docasny soubor.'
            );
        }

        // Opetovne zakodovani odstrani puvodni metadata.
        if (!imagejpeg($obrazek, $docasny, 90)) {
            throw new RuntimeException(
                'Nelze zakodovat fotografii.'
            );
        }

        // Nastaveni prav pro verejne cteni.
        if (!chmod($docasny, 0644)) {
            throw new RuntimeException(
                'Nelze nastavit prava fotografie.'
            );
        }

        // Nahrazeni puvodniho souboru.
        if (!rename($docasny, $cil)) {
            throw new RuntimeException(
                'Nelze ulozit fotografii.'
            );
        }

        $docasny = false;

    } finally {
        imagedestroy($obrazek);

        if ($docasny !== false && is_file($docasny)) {
            unlink($docasny);
        }
    }

    return 'https://sqm.astromik.org/data/uploads/stanoviste/'
        . $skupina . '_foto.jpg';
}


