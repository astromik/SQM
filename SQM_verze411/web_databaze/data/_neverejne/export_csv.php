<?php

/**
 * Zapise jeden radek do CSV souboru.
 *
 * Oddelovac: strednik
 * Uzavreni hodnot: dvojite uvozovky
 * Kodovani: UTF-8
 *
 * Vraci true pri uspechu, jinak false.
 */
function zapisRadekCsv($soubor, $hodnoty)
{
    if (!is_resource($soubor) || !is_array($hodnoty)) {
        return false;
    }

    return fputcsv(
        $soubor,
        $hodnoty,
        ';',
        '"',
        '\\'
    ) !== false;
}



/**
 * Vrati nazvy sloupcu z vysledku databazoveho dotazu.
 *
 * Poradi nazvu odpovida poradi sloupcu ve vysledku.
 *
 * Vraci pole nazvu sloupcu.
 */
function ziskejHlavickuCsv($stmt)
{
    if (!($stmt instanceof mysqli_stmt)) {
        throw new InvalidArgumentException(
            'Neplatny databazovy prikaz.'
        );
    }

    $metadata = $stmt->result_metadata();

    if ($metadata === false) {
        throw new RuntimeException(
            'Nepodarilo se ziskat metadata sloupcu.'
        );
    }

    $hlavicka = array();

    foreach ($metadata->fetch_fields() as $sloupec) {
        $hlavicka[] = $sloupec->name;
    }

    $metadata->free();

    return $hlavicka;
}



/**
 * Pripravi databazovy dotaz pro export mereni.
 *
 * Exportuje vsechny sloupce a vsechna mereni
 * ve vybranem casovem intervalu.
 *
 * Vraci mysqli_stmt.
 */

function pripravDotazExportu(
    $spojeni,
    $casOd,
    $casDo,
    $vlastnikUserId = null
) {
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    // Kontrola identifikatoru vlastnika.
    if (
        $vlastnikUserId !== null &&
        (!is_int($vlastnikUserId) || $vlastnikUserId < 1)
    ) {
        throw new InvalidArgumentException(
            'Neplatny identifikator vlastnika.'
        );
    }

    // Spravce: export vsech mereni.
    if ($vlastnikUserId === null) {

        $stmt = $spojeni->prepare(
            'SELECT *
             FROM SQM_data
             WHERE sek_1970 >= ?
               AND sek_1970 < ?
             ORDER BY sek_1970 ASC, id ASC'
        );

    } else {

        // Bezny uzivatel: pouze jeho zarizeni.
        // Aktivita zarizeni se nekontroluje.
        $stmt = $spojeni->prepare(
            'SELECT d.*
             FROM SQM_data AS d
             INNER JOIN SQM_zarizeni AS z
                 ON d.SQM_id = z.SQM_id
             WHERE d.sek_1970 >= ?
               AND d.sek_1970 < ?
               AND z.USER_id = ?
             ORDER BY d.sek_1970 ASC, d.id ASC'
        );
    }

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit dotaz exportu.'
        );
    }

    if ($vlastnikUserId === null) {

        $vazano = $stmt->bind_param(
            'ii',
            $casOd,
            $casDo
        );

    } else {

        $vazano = $stmt->bind_param(
            'iii',
            $casOd,
            $casDo,
            $vlastnikUserId
        );
    }

    if (!$vazano) {
        $stmt->close();

        throw new RuntimeException(
            'Nepodarilo se predat parametry exportu.'
        );
    }

    return $stmt;
}




/**
 * Provede exportni dotaz a postupne predava
 * jednotlive zaznamy zadane funkci.
 *
 * Pouziva nebufferovany vysledek, aby nebylo
 * nutne nacitat vsechny zaznamy do pameti.
 */
function projdiZaznamyExportu($stmt, $zpracujRadek)
{
    if (!($stmt instanceof mysqli_stmt)) {
        throw new InvalidArgumentException(
            'Neplatny databazovy prikaz.'
        );
    }

    if (!is_callable($zpracujRadek)) {
        throw new InvalidArgumentException(
            'Neplatna funkce pro zpracovani radku.'
        );
    }

    if (!$stmt->execute()) {
        throw new RuntimeException(
            'Nepodarilo se spustit exportni dotaz.'
        );
    }

    $metadata = $stmt->result_metadata();

    if ($metadata === false) {
        throw new RuntimeException(
            'Nepodarilo se ziskat metadata vysledku.'
        );
    }

    $radek = array();
    $vazby = array();

    foreach ($metadata->fetch_fields() as $sloupec) {
        $radek[] = null;
    }

    foreach ($radek as $index => &$hodnota) {
        $vazby[] = &$hodnota;
    }
    unset($hodnota);

    $metadata->free();

    if (!call_user_func_array(
        array($stmt, 'bind_result'),
        $vazby
    )) {
        throw new RuntimeException(
            'Nepodarilo se pripravit cteni zaznamu.'
        );
    }

    while (true) {
        $stav = $stmt->fetch();

        if ($stav === null) {
            break;
        }

        if ($stav !== true) {
            throw new RuntimeException(
                'Chyba pri cteni zaznamu.'
            );
        }

        // Kopie hodnot aktualniho zaznamu.
        $hodnoty = array_values($radek);

        $zpracujRadek($hodnoty);
    }
}



/**
 * Exportuje mereni do otevreneho CSV souboru.
 *
 * Zapise hlavicku a vsechny vybrane zaznamy.
 *
 * Vraci pocet exportovanych zaznamu
 * (bez hlavicky).
 */

function exportujMereniCsv(
    $spojeni,
    $casOd,
    $casDo,
    $soubor,
    $desetinnaCarka = false,
    $vlastnikUserId = null
)
{
    if (!is_resource($soubor)) {
        throw new InvalidArgumentException(
            'Neplatny vystupni soubor.'
        );
    }

    $stmt = pripravDotazExportu(
        $spojeni,
        $casOd,
        $casDo,
        $vlastnikUserId
    );

    try {
        // Ziskani nazvu sloupcu.
        $hlavicka = ziskejHlavickuCsv($stmt);

        // Databazove typy pro prevod desetinneho oddelovace.
        $typySloupcu = ziskejTypySloupcuCsv($stmt);


        if (!zapisRadekCsv($soubor, $hlavicka)) {
            throw new RuntimeException(
                'Nepodarilo se zapsat hlavicku CSV.'
            );
        }

        $pocet = 0;

        // Postupne cteni a zapis zaznamu.
        projdiZaznamyExportu(
            $stmt,


            function ($hodnoty) use (
                $soubor,
                &$pocet,
                $desetinnaCarka,
                $typySloupcu
            ) {
                if ($desetinnaCarka) {
                    $hodnoty = upravDesetinneHodnotyCsv(
                        $hodnoty,
                        $typySloupcu
                    );
                }

                if (!zapisRadekCsv($soubor, $hodnoty)) {
                    throw new RuntimeException(
                        'Nepodarilo se zapsat radek CSV.'
                    );
                }

                $pocet++;
            }




        );

        return $pocet;

    } finally {
        $stmt->close();
    }
}



/**
 * Vytvori docasny CSV soubor.
 *
 * Vraci cestu k souboru a otevreny souborovy
 * prostredek pro zapis.
 */
function vytvorDocasnyCsvSoubor()
{
    $adresar = sys_get_temp_dir();

    $cesta = tempnam($adresar, 'sqm_csv_');

    if ($cesta === false) {
        throw new RuntimeException(
            'Nepodarilo se vytvorit docasny soubor.'
        );
    }

    $soubor = fopen($cesta, 'wb');

    if ($soubor === false) {
        unlink($cesta);

        throw new RuntimeException(
            'Nepodarilo se otevrit docasny CSV soubor.'
        );
    }

    return array(
        'cesta' => $cesta,
        'soubor' => $soubor
    );
}




/**
 * Uzavre a odstrani docasny CSV soubor.
 *
 * Lze volat i v pripade, ze soubor
 * byl jiz uzavren nebo odstranen.
 */
function odstranDocasnyCsvSoubor($cesta, $soubor)
{
    // Uzavreni souboru, pokud je stale otevren.
    if (is_resource($soubor)) {
        fclose($soubor);
    }

    // Odstraneni docasneho souboru.
    if (
        is_string($cesta) &&
        $cesta !== '' &&
        is_file($cesta)
    ) {
        if (!unlink($cesta)) {
            error_log(
                'SQM: Nepodarilo se odstranit docasny CSV soubor.'
            );
        }
    }
}




/**
 * Vytvori ZIP archiv obsahujici jeden CSV soubor.
 *
 * $cestaCsv - cesta k existujicimu CSV souboru
 * $cestaZip - cesta k vytvarenemu ZIP archivu
 * $nazevCsv - nazev CSV souboru uvnitr archivu
 */
function vytvorZipExportu($cestaCsv, $cestaZip, $nazevCsv)
{
    if (
        !is_file($cestaCsv) ||
        !is_string($cestaZip) ||
        $cestaZip === '' ||
        !is_string($nazevCsv) ||
        !preg_match('/^[a-zA-Z0-9_.-]+\.csv$/', $nazevCsv)
    ) {
        throw new InvalidArgumentException(
            'Neplatne parametry ZIP exportu.'
        );
    }

    $zip = new ZipArchive();

    $stav = $zip->open(
        $cestaZip,
        ZipArchive::CREATE | ZipArchive::OVERWRITE
    );

    if ($stav !== true) {
        throw new RuntimeException(
            'Nepodarilo se otevrit ZIP archiv.'
        );
    }

    try {
        if (!$zip->addFile($cestaCsv, $nazevCsv)) {
            throw new RuntimeException(
                'Nepodarilo se pridat CSV do ZIP archivu.'
            );
        }
    } finally {
        $uzavreno = $zip->close();
    }

    if (!$uzavreno) {
        throw new RuntimeException(
            'Nepodarilo se dokoncit ZIP archiv.'
        );
    }
}


/**
 * Pripravi docasny soubor pro ZIP archiv.
 *
 * Vraci uplnou cestu k souboru.
 */
function pripravDocasnyZipSoubor()
{
    $cesta = tempnam(
        sys_get_temp_dir(),
        'sqm_zip_'
    );

    if ($cesta === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit docasny ZIP soubor.'
        );
    }

    return $cesta;
}



/**
 * Odstrani docasny ZIP soubor.
 *
 * Lze volat i v pripade, ze soubor
 * jiz neexistuje.
 */
function odstranDocasnyZipSoubor($cesta)
{
    if (
        is_string($cesta) &&
        $cesta !== '' &&
        is_file($cesta)
    ) {
        if (!unlink($cesta)) {
            error_log(
                'SQM: Nepodarilo se odstranit docasny ZIP soubor.'
            );
        }
    }
}




/**
 * Vytvori ZIP archiv s exportem mereni.
 *
 * Vraci cestu k ZIP souboru a pocet
 * exportovanych zaznamu.
 *
 * Volajici odpovida za odstraneni ZIP souboru.
 */
function pripravZipExportMereni(
    $spojeni,
    $casOd,
    $casDo,
    $desetinnaCarka = false,
    $vlastnikUserId = null
    )
{
    $cestaCsv = null;
    $souborCsv = null;
    $cestaZip = null;

    try {
        // Vytvoreni docasneho CSV souboru.
        $docasnyCsv = vytvorDocasnyCsvSoubor();

        $cestaCsv = $docasnyCsv['cesta'];
        $souborCsv = $docasnyCsv['soubor'];

        // Zapis mereni do CSV.
        $pocet = exportujMereniCsv(
            $spojeni,
            $casOd,
            $casDo,
            $souborCsv,
            $desetinnaCarka,
            $vlastnikUserId
        );

        // Uzavreni CSV pred vytvorenim ZIP.
        if (!fclose($souborCsv)) {
            throw new RuntimeException(
                'Nepodarilo se uzavrit CSV soubor.'
            );
        }
        $souborCsv = null;

        // Priprava docasneho ZIP souboru.
        $cestaZip = pripravDocasnyZipSoubor();

        // Nazev CSV uvnitr ZIP archivu.
        $nazevCsv = 'sqm_export.csv';

        vytvorZipExportu(
            $cestaCsv,
            $cestaZip,
            $nazevCsv
        );

        return array(
            'cesta_zip' => $cestaZip,
            'pocet' => $pocet
        );

    } catch (Throwable $e) {

        // Pri chybe odstranime i pripadny ZIP.
        odstranDocasnyZipSoubor($cestaZip);

        throw $e;

    } finally {

        // CSV uz po vytvoreni ZIP nepotrebujeme.
        odstranDocasnyCsvSoubor(
            $cestaCsv,
            $souborCsv
        );
    }
}



/**
 * Upravi desetinne hodnoty pro CSV export.
 *
 * Prevadi pouze sloupce databazoveho typu
 * DECIMAL nebo FLOAT/DOUBLE.
 *
 * Ostatni hodnoty ponecha beze zmeny.
 */
function upravDesetinneHodnotyCsv($hodnoty, $typySloupcu)
{
    if (
        !is_array($hodnoty) ||
        !is_array($typySloupcu) ||
        count($hodnoty) !== count($typySloupcu)
    ) {
        throw new InvalidArgumentException(
            'Neplatne hodnoty nebo typy sloupcu.'
        );
    }

    foreach ($hodnoty as $index => $hodnota) {

        if ($hodnota === null) {
            continue;
        }

        $typ = $typySloupcu[$index];

        if (
            $typ === MYSQLI_TYPE_DECIMAL ||
            $typ === MYSQLI_TYPE_NEWDECIMAL ||
            $typ === MYSQLI_TYPE_FLOAT ||
            $typ === MYSQLI_TYPE_DOUBLE
        ) {
            $hodnoty[$index] = str_replace(
                '.',
                ',',
                (string)$hodnota
            );
        }
    }

    return $hodnoty;
}




/**
 * Vrati databazove typy sloupcu z vysledku
 * pripraveneho SQL dotazu.
 *
 * Poradi typu odpovida poradi sloupcu
 * ve vysledku dotazu.
 */
function ziskejTypySloupcuCsv($stmt)
{
    if (!($stmt instanceof mysqli_stmt)) {
        throw new InvalidArgumentException(
            'Neplatny databazovy prikaz.'
        );
    }

    $metadata = $stmt->result_metadata();

    if ($metadata === false) {
        throw new RuntimeException(
            'Nepodarilo se ziskat metadata sloupcu.'
        );
    }

    $typy = array();

    foreach ($metadata->fetch_fields() as $sloupec) {
        $typy[] = $sloupec->type;
    }

    $metadata->free();

    return $typy;
}



