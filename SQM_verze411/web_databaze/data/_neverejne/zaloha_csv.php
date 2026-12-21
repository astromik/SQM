<?php

require_once __DIR__ . '/zaloha_crypto.php';
require_once __DIR__ . '/pcloud.php';


/**
 * Nacte seznam dokoncenych CSV souboru
 * urcenych k archivaci.
 *
 * Pracovni soubory, symbolicke odkazy,
 * adresare a ostatni soubory ignoruje.
 *
 * Pri chybe cteni nektereho CSV souboru
 * vraci neuspech cele operace.
 */
function nactiCsvProArchivaci()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['csv_adresar'];

    if (
        !is_dir($adresar) ||
        !is_readable($adresar)
    ) {
        return array(
            'ok' => false,
            'error' => 'CSV adresar neni dostupny.'
        );
    }

    $polozky = @scandir($adresar);

    if ($polozky === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze nacist obsah CSV adresare.'
        );
    }

    $soubory = array();
    $celkovaVelikost = 0;

    $vzor = '/\A0x[0-9a-fA-F]{24}_[0-9]+'
        . '(?:\[[1-9][0-9]?\])?\.csv\z/';

    foreach ($polozky as $nazev) {

        // Pouze dokoncene CSV soubory
        // s ocekavanym formatem nazvu.
        if (preg_match($vzor, $nazev) !== 1) {
            continue;
        }

        $cesta = $adresar . '/' . $nazev;

        clearstatcache(true, $cesta);

        if (
            is_link($cesta) ||
            !is_file($cesta)
        ) {
            continue;
        }

        if (!is_readable($cesta)) {
            return array(
                'ok' => false,
                'error' => 'CSV soubor nelze cist.',
                'nazev' => $nazev
            );
        }

        $velikost = @filesize($cesta);

        if ($velikost === false) {
            return array(
                'ok' => false,
                'error' => 'Nelze zjistit velikost CSV.',
                'nazev' => $nazev
            );
        }

        $sha256 = @hash_file('sha256', $cesta);

        if ($sha256 === false) {
            return array(
                'ok' => false,
                'error' => 'Nelze vypocitat SHA256 CSV.',
                'nazev' => $nazev
            );
        }

        $soubory[] = array(
            'nazev' => $nazev,
            'cesta' => $cesta,
            'velikost' => $velikost,
            'sha256' => $sha256
        );

        $celkovaVelikost += $velikost;
    }

    return array(
        'ok' => true,
        'pocet' => count($soubory),
        'velikost' => $celkovaVelikost,
        'soubory' => $soubory
    );
}


/**
 * Vytvori ZIP archiv z pripraveneho seznamu CSV.
 *
 * Puvodni CSV soubory nemeni ani nemaze.
 *
 * Vytvoreny archiv musi byt pred dalsim
 * zpracovanim overen.
 */
function vytvorArchivCsv($soubory)
{
    if (!is_array($soubory) || count($soubory) === 0) {
        return array(
            'ok' => false,
            'error' => 'Prazdny nebo neplatny seznam CSV.'
        );
    }

    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    if (
        !is_dir($adresar) ||
        !is_writable($adresar)
    ) {
        return array(
            'ok' => false,
            'error' => 'Pracovni adresar neni dostupny.'
        );
    }

    $vzor = '/\A0x[0-9a-fA-F]{24}_[0-9]+'
        . '(?:\[[1-9][0-9]?\])?\.csv\z/';

    $nazvy = array();

    // Kontrola vstupniho seznamu.
    foreach ($soubory as $soubor) {

        if (
            !is_array($soubor) ||
            !isset(
                $soubor['nazev'],
                $soubor['cesta'],
                $soubor['velikost'],
                $soubor['sha256']
            ) ||
            !is_string($soubor['nazev']) ||
            preg_match($vzor, $soubor['nazev']) !== 1 ||
            $soubor['cesta'] !==
                $konfigurace['csv_adresar']
                . '/' . $soubor['nazev'] ||
            !is_int($soubor['velikost']) ||
            $soubor['velikost'] < 0 ||
            !is_string($soubor['sha256']) ||
            preg_match(
                '/\A[0-9a-f]{64}\z/',
                $soubor['sha256']
            ) !== 1
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna polozka seznamu CSV.'
            );
        }

        $klicNazvu = strtolower($soubor['nazev']);

        if (isset($nazvy[$klicNazvu])) {
            return array(
                'ok' => false,
                'error' => 'Duplicitni nazev CSV.',
                'nazev' => $soubor['nazev']
            );
        }

        $nazvy[$klicNazvu] = true;

        clearstatcache(true, $soubor['cesta']);

        if (
            is_link($soubor['cesta']) ||
            !is_file($soubor['cesta']) ||
            !is_readable($soubor['cesta']) ||
            filesize($soubor['cesta']) !==
                $soubor['velikost']
        ) {
            return array(
                'ok' => false,
                'error' => 'Zdrojovy CSV neni dostupny '
                    . 'nebo se zmenil.',
                'nazev' => $soubor['nazev']
            );
        }
    }


    // Priprava nazvu ZIP archivu.
    $datum = new DateTimeImmutable(
        'now',
        new DateTimeZone(
            $konfigurace['casove_pasmo']
        )
    );

    $nazev = 'csv_'
        . $datum->format('Y-m-d_H-i-s')
        . '.zip';

    $cesta = $adresar . '/' . $nazev;

    // Ochrana pred kolizi s existujicim archivem.
    foreach (array(
        $cesta,
        $cesta . '.enc',
        $cesta . '.enc.part'
    ) as $kontrolovanaCesta) {

        clearstatcache(true, $kontrolovanaCesta);

        if (
            file_exists($kontrolovanaCesta) ||
            is_link($kontrolovanaCesta)
        ) {
            return array(
                'ok' => false,
                'error' => 'Nazev archivu je jiz obsazen.'
            );
        }
    }


    $zip = null;
    $otevreno = false;
    $vytvoreno = false;
    $uspech = false;

    // Nove soubory pouze s pravy vlastnika.
    $puvodniUmask = umask(0077);

    try {

        $zip = new ZipArchive();

        $stav = $zip->open(
            $cesta,
            ZipArchive::CREATE | ZipArchive::EXCL
        );

        if ($stav !== true) {
            return array(
                'ok' => false,
                'error' => 'Nelze vytvorit ZIP archiv.',
                'zip_kod' => $stav
            );
        }

        $otevreno = true;
        $vytvoreno = true;


        // Pridani CSV pod jejich puvodnimi nazvy.
        foreach ($soubory as $soubor) {

            if (!$zip->addFile(
                $soubor['cesta'],
                $soubor['nazev']
            )) {
                return array(
                    'ok' => false,
                    'error' => 'Nelze pridat CSV do ZIP.',
                    'nazev' => $soubor['nazev']
                );
            }
        }


        // Dokonceni zapisu ZIP archivu.
        $uzavreno = $zip->close();
        $otevreno = false;

        if (!$uzavreno) {
            return array(
                'ok' => false,
                'error' => 'Dokonceni ZIP archivu selhalo.'
            );
        }

        if (!@chmod($cesta, 0600)) {
            return array(
                'ok' => false,
                'error' => 'Nelze nastavit prava ZIP.'
            );
        }

        clearstatcache(true, $cesta);

        $velikost = @filesize($cesta);

        if ($velikost === false || $velikost <= 0) {
            return array(
                'ok' => false,
                'error' => 'ZIP archiv je prazdny '
                    . 'nebo nedostupny.'
            );
        }

        $uspech = true;

        return array(
            'ok' => true,
            'nazev' => $nazev,
            'cesta' => $cesta,
            'pocet' => count($soubory),
            'velikost' => $velikost
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => 'Pri vytvareni ZIP nastala chyba.'
        );

    } finally {

        if ($otevreno && $zip instanceof ZipArchive) {
            @$zip->close();
        }

        if ($vytvoreno && !$uspech) {

            clearstatcache(true, $cesta);

            if (
                file_exists($cesta) &&
                !@unlink($cesta)
            ) {
                error_log(
                    'SQM: Nelze odstranit nedokonceny ZIP: '
                    . basename($cesta)
                );
            }
        }

        umask($puvodniUmask);
    }
}



/**
 * Overi obsah ZIP archivu proti seznamu
 * puvodnich CSV souboru.
 *
 * Kontroluje:
 * - pocet souboru
 * - nazvy souboru
 * - velikosti souboru
 * - kontrolni soucty SHA256
 *
 * Archiv ani puvodni CSV nijak nemeni.
 */
function overArchivCsv($cesta, $soubory)
{
    if (
        !is_string($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta) ||
        substr($cesta, -4) !== '.zip'
    ) {
        return array(
            'ok' => false,
            'error' => 'ZIP archiv neni dostupny.'
        );
    }

    if (!is_array($soubory) || count($soubory) === 0) {
        return array(
            'ok' => false,
            'error' => 'Neplatny seznam CSV souboru.'
        );
    }


    // Priprava seznamu ocekavanych souboru.
    $ocekavane = array();
    $nazvy = array();

    $vzor = '/\A0x[0-9a-fA-F]{24}_[0-9]+'
        . '(?:\[[1-9][0-9]?\])?\.csv\z/';

    foreach ($soubory as $soubor) {

        if (
            !is_array($soubor) ||
            !isset(
                $soubor['nazev'],
                $soubor['velikost'],
                $soubor['sha256']
            ) ||
            !is_string($soubor['nazev']) ||
            preg_match($vzor, $soubor['nazev']) !== 1 ||
            !is_int($soubor['velikost']) ||
            $soubor['velikost'] < 0 ||
            !is_string($soubor['sha256']) ||
            preg_match(
                '/\A[0-9a-f]{64}\z/',
                $soubor['sha256']
            ) !== 1
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna polozka seznamu CSV.'
            );
        }

        $nazev = $soubor['nazev'];
        $klicNazvu = strtolower($nazev);

        if (isset($nazvy[$klicNazvu])) {
            return array(
                'ok' => false,
                'error' => 'Duplicitni nazev CSV.',
                'nazev' => $nazev
            );
        }

        $nazvy[$klicNazvu] = true;
        $ocekavane[$nazev] = $soubor;
    }


    $zip = new ZipArchive();

    $stav = $zip->open(
        $cesta,
        ZipArchive::CHECKCONS
    );

    if ($stav !== true) {
        return array(
            'ok' => false,
            'error' => 'Nelze otevrit ZIP archiv.',
            'zip_kod' => $stav
        );
    }


    try {

        // Kontrola celkoveho poctu souboru.
        if ($zip->numFiles !== count($ocekavane)) {
            return array(
                'ok' => false,
                'error' => 'Nesouhlasi pocet souboru v ZIP.',
                'ocekavano' => count($ocekavane),
                'nalezeno' => $zip->numFiles
            );
        }

        $overeno = array();
        $celkovaVelikost = 0;


        // Kontrola jednotlivych polozek ZIP.
        for ($i = 0; $i < $zip->numFiles; $i++) {

            $polozka = $zip->statIndex($i);

            if (
                $polozka === false ||
                !isset(
                    $polozka['name'],
                    $polozka['size']
                )
            ) {
                return array(
                    'ok' => false,
                    'error' => 'Nelze nacist polozku ZIP.'
                );
            }

            $nazev = $polozka['name'];


            // Kontrola nazvu souboru.
            if (!isset($ocekavane[$nazev])) {
                return array(
                    'ok' => false,
                    'error' => 'Neocekavany soubor v ZIP.',
                    'nazev' => $nazev
                );
            }

            if (isset($overeno[$nazev])) {
                return array(
                    'ok' => false,
                    'error' => 'Duplicitni soubor v ZIP.',
                    'nazev' => $nazev
                );
            }

            $soubor = $ocekavane[$nazev];


            // Kontrola deklarovane velikosti.
            if (
                $polozka['size'] !==
                    $soubor['velikost']
            ) {
                return array(
                    'ok' => false,
                    'error' => 'Nesouhlasi velikost CSV.',
                    'nazev' => $nazev
                );
            }


            // Otevreni obsahu CSV uvnitr ZIP.
            $stream = $zip->getStream($nazev);

            if ($stream === false) {
                return array(
                    'ok' => false,
                    'error' => 'Nelze cist CSV uvnitr ZIP.',
                    'nazev' => $nazev
                );
            }


            // Vypocet SHA256 archivovaneho obsahu.
            try {

                $hash = hash_init('sha256');

                $nacteno = hash_update_stream(
                    $hash,
                    $stream
                );

                $sha256 = hash_final($hash);

            } finally {

                fclose($stream);
            }


            // Kontrola skutecne nactene velikosti.
            if ($nacteno !== $soubor['velikost']) {
                return array(
                    'ok' => false,
                    'error' => 'Nesouhlasi skutecna '
                        . 'velikost CSV.',
                    'nazev' => $nazev
                );
            }


            // Kontrola obsahu CSV.
            if (!hash_equals(
                $soubor['sha256'],
                $sha256
            )) {
                return array(
                    'ok' => false,
                    'error' => 'Nesouhlasi SHA256 CSV.',
                    'nazev' => $nazev,
                    'ocekavany_sha256' => $soubor['sha256'],
                    'skutecny_sha256' => $sha256
                );
            }

            $overeno[$nazev] = true;

            $celkovaVelikost += $nacteno;
        }


        // Zaverecna kontrola uplnosti archivu.
        if (count($overeno) !== count($ocekavane)) {
            return array(
                'ok' => false,
                'error' => 'ZIP archiv neni uplny.'
            );
        }

        return array(
            'ok' => true,
            'pocet' => count($overeno),
            'velikost' => $celkovaVelikost
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => 'Pri kontrole ZIP nastala chyba.'
        );

    } finally {

        $zip->close();
    }
}



/**
 * Zasifruje ZIP archiv CSV souboru.
 *
 * Nejprve vytvori soubor .zip.enc.part.
 * Po uspesnem dokonceni sifrovani jej
 * prejmenuje na .zip.enc.
 *
 * Puvodni ZIP archiv nemaze.
 */
function zasifrujArchivCsv($cesta)
{
    if (
        !is_string($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta) ||
        substr($cesta, -4) !== '.zip'
    ) {
        return array(
            'ok' => false,
            'error' => 'ZIP archiv neni dostupny.'
        );
    }

    $vystup = $cesta . '.enc';
    $docasnyVystup = $vystup . '.part';


    // Ochrana pred prepsanim existujicich souboru.
    foreach (array(
        $vystup,
        $docasnyVystup
    ) as $kontrolovanaCesta) {

        clearstatcache(true, $kontrolovanaCesta);

        if (
            file_exists($kontrolovanaCesta) ||
            is_link($kontrolovanaCesta)
        ) {
            return array(
                'ok' => false,
                'error' => 'Vystupni soubor jiz existuje.'
            );
        }
    }


    $klic = null;

    try {

        // Nacteni sifrovaciho klice.
        $konfigurace = require __DIR__
            . '/tajne/zaloha_crypto_config.php';

        if (
            !is_array($konfigurace) ||
            !isset($konfigurace['encryption_key']) ||
            !is_string($konfigurace['encryption_key'])
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna konfigurace sifrovani.'
            );
        }

        $klic = base64_decode(
            $konfigurace['encryption_key'],
            true
        );

        sodium_memzero(
            $konfigurace['encryption_key']
        );

        unset($konfigurace);

        if (
            $klic === false ||
            strlen($klic) !==
                SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatny sifrovaci klic.'
            );
        }


        // Sifrovani do pracovniho souboru.
        $vysledek = zasifrujSoubor(
            $cesta,
            $docasnyVystup,
            $klic
        );

        if (!$vysledek['ok']) {
            return $vysledek;
        }


        // Kontrola zasifrovaneho souboru.
        clearstatcache(true, $docasnyVystup);

        $velikost = @filesize($docasnyVystup);

        if ($velikost === false || $velikost <= 0) {
            return array(
                'ok' => false,
                'error' => 'Zasifrovany archiv je nedostupny.',
                'docasny_soubor' => $docasnyVystup
            );
        }


        // Atomicke vytvoreni definitivniho nazvu
        // bez prepsani existujiciho souboru.
        if (!@link($docasnyVystup, $vystup)) {
            return array(
                'ok' => false,
                'error' => 'Nelze dokoncit zasifrovany archiv.',
                'docasny_soubor' => $docasnyVystup
            );
        }


        $vysledek = array(
            'ok' => true,
            'cesta' => $vystup,
            'nazev' => basename($vystup),
            'velikost' => $velikost
        );


        // Odstraneni pracovniho nazvu.
        if (!@unlink($docasnyVystup)) {

            $vysledek['warning'] =
                'Nelze odstranit pracovni nazev archivu.';

            $vysledek['docasny_soubor'] =
                $docasnyVystup;
        }

        return $vysledek;

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => 'Pri sifrovani CSV nastala chyba.'
        );

    } finally {

        if (is_string($klic)) {
            sodium_memzero($klic);
        }
    }
}


/**
 * Nahraje zasifrovany CSV archiv na pCloud.
 *
 * Nejprve pouzije priponu .pending.
 * Po overeni SHA1 archiv prejmenuje
 * na definitivni nazev.
 *
 * Mistni soubory nemaze.
 */
function nahrajArchivCsv($cesta)
{
    if (
        !is_string($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta)
    ) {
        return array(
            'ok' => false,
            'error' => 'Zasifrovany archiv neni dostupny.'
        );
    }

    $nazev = basename($cesta);

    $vzor = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\.enc\z/';

    if (preg_match($vzor, $nazev) !== 1) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev CSV archivu.'
        );
    }

    clearstatcache(true, $cesta);

    $velikost = @filesize($cesta);

    if ($velikost === false || $velikost <= 0) {
        return array(
            'ok' => false,
            'error' => 'Zasifrovany archiv je prazdny.'
        );
    }


    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $folderId = $konfigurace['pcloud_csv_id'];

    $docasnyNazev = $nazev . '.pending';


    // Kontrola cilove slozky na pCloud.
    $seznam = nactiSlozkuPcloud($folderId);

    if (!$seznam['ok']) {

        $seznam['faze'] = 'nacteni_slozky';

        return $seznam;
    }

    if (
        !isset($seznam['metadata']['contents']) ||
        !is_array($seznam['metadata']['contents'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny obsah cilove slozky.',
            'faze' => 'nacteni_slozky'
        );
    }


    // Ochrana pred kolizi nazvu.
    foreach (
        $seznam['metadata']['contents'] as $polozka
    ) {

        if (
            !isset($polozka['name']) ||
            !is_string($polozka['name'])
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna polozka cilove slozky.',
                'faze' => 'nacteni_slozky'
            );
        }

        if (
            strcasecmp(
                $polozka['name'],
                $nazev
            ) === 0 ||
            strcasecmp(
                $polozka['name'],
                $docasnyNazev
            ) === 0
        ) {
            return array(
                'ok' => false,
                'error' => 'Vzdaleny nazev je jiz obsazen.',
                'nazev' => $polozka['name'],
                'faze' => 'kontrola_nazvu'
            );
        }
    }


    // Nahrani archivu s priponou .pending.
    $nahrani = nahrajSouborNaPcloud(
        $cesta,
        $folderId,
        $docasnyNazev
    );

    if (!$nahrani['ok']) {

        $nahrani['faze'] = 'nahrani';

        return $nahrani;
    }


    // Kontrola metadat nahraneho souboru.
    $metadata = $nahrani['metadata'];

    if (
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['isfolder'],
            $metadata['parentfolderid'],
            $metadata['size']
        ) ||
        $metadata['isfolder'] !== false ||
        $metadata['name'] !== $docasnyNazev ||
        (string) $metadata['parentfolderid'] !==
            (string) $folderId ||
        (string) $metadata['size'] !==
            (string) $velikost ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $metadata['fileid']
        )
    ) {
        return array(
            'ok' => false,
            'error' => 'Neocekavana metadata archivu.',
            'faze' => 'kontrola_metadat'
        );
    }

    $fileId = $metadata['fileid'];


    // Overeni SHA1 mistniho a vzdaleneho souboru.
    $overeni = overSouborPcloud(
        $cesta,
        $fileId
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni_sha1';
        $overeni['fileid'] = $fileId;

        return $overeni;
    }


    // Odstraneni pripony .pending prejmenovanim.
    $prejmenovani = prejmenujSouborPcloud(
        $fileId,
        $folderId,
        $nazev
    );

    if (!$prejmenovani['ok']) {

        $prejmenovani['faze'] = 'prejmenovani';
        $prejmenovani['fileid'] = $fileId;

        return $prejmenovani;
    }


    return array(
        'ok' => true,
        'fileid' => $fileId,
        'nazev' => $nazev,
        'velikost' => $velikost,
        'sha1' => $overeni['sha1']
    );
}

/**
 * Nacte seznam CSV souboru primo ze ZIP archivu.
 *
 * Pro kazdy soubor zjisti:
 * - puvodni nazev
 * - skutecnou velikost
 * - kontrolni soucet SHA256
 *
 * Archiv nerozbaluje na disk.
 * Zadny soubor nemeni ani nemaze.
 */
function nactiObsahArchivuCsv($cesta)
{
    if (
        !is_string($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta) ||
        substr($cesta, -4) !== '.zip'
    ) {
        return array(
            'ok' => false,
            'error' => 'ZIP archiv neni dostupny.'
        );
    }

    $vzor = '/\A0x[0-9a-fA-F]{24}_[0-9]+'
        . '(?:\[[1-9][0-9]?\])?\.csv\z/';

    $zip = new ZipArchive();

    $stav = $zip->open(
        $cesta,
        ZipArchive::CHECKCONS
    );

    if ($stav !== true) {
        return array(
            'ok' => false,
            'error' => 'Nelze otevrit ZIP archiv.',
            'zip_kod' => $stav
        );
    }


    try {

        if ($zip->numFiles === 0) {
            return array(
                'ok' => false,
                'error' => 'ZIP archiv neobsahuje zadne soubory.'
            );
        }

        $soubory = array();
        $nazvy = array();
        $celkovaVelikost = 0;


        // Zpracovani vsech polozek archivu.
        for ($i = 0; $i < $zip->numFiles; $i++) {

            $polozka = $zip->statIndex($i);

            if (
                $polozka === false ||
                !isset(
                    $polozka['name'],
                    $polozka['size']
                ) ||
                !is_string($polozka['name']) ||
                !is_int($polozka['size']) ||
                $polozka['size'] < 0
            ) {
                return array(
                    'ok' => false,
                    'error' => 'Neplatna polozka ZIP.'
                );
            }

            $nazev = $polozka['name'];


            // Povoleny je pouze platny nazev CSV.
            if (preg_match($vzor, $nazev) !== 1) {
                return array(
                    'ok' => false,
                    'error' => 'Neplatny nazev souboru v ZIP.',
                    'nazev' => $nazev
                );
            }


            // Ochrana pred duplicitnimi nazvy.
            $klicNazvu = strtolower($nazev);

            if (isset($nazvy[$klicNazvu])) {
                return array(
                    'ok' => false,
                    'error' => 'Duplicitni nazev souboru v ZIP.',
                    'nazev' => $nazev
                );
            }

            $nazvy[$klicNazvu] = true;


            // Otevreni archivovaneho CSV.
            $stream = $zip->getStream($nazev);

            if ($stream === false) {
                return array(
                    'ok' => false,
                    'error' => 'Nelze cist CSV uvnitr ZIP.',
                    'nazev' => $nazev
                );
            }


            // Vypocet SHA256 a CRC32 archivovaneho obsahu.
            $hashSha256 = hash_init('sha256');
            $hashCrc32 = hash_init('crc32b');

            $nacteno = 0;

            try {

                while (!feof($stream)) {

                    $blok = fread($stream, 1048576);

                    if (
                        $blok === false ||
                        ($blok === '' && !feof($stream))
                    ) {
                        return array(
                            'ok' => false,
                            'error' => 'Chyba pri cteni CSV z ZIP.',
                            'nazev' => $nazev
                        );
                    }

                    hash_update($hashSha256, $blok);
                    hash_update($hashCrc32, $blok);

                    $nacteno += strlen($blok);
                }

                $sha256 = hash_final($hashSha256);
                $crc32 = hash_final($hashCrc32);

            } finally {

                fclose($stream);
            }


            // Kontrola skutecne velikosti CSV.
            if ($nacteno !== $polozka['size']) {
                return array(
                    'ok' => false,
                    'error' => 'Nesouhlasi skutecna velikost CSV.',
                    'nazev' => $nazev
                );
            }


            // Kontrola CRC32 ulozeneho v ZIP.
            if (
                !isset($polozka['crc']) ||
                !is_int($polozka['crc']) ||
                $crc32 !== sprintf(
                    '%08x',
                    $polozka['crc'] & 0xFFFFFFFF
                )
            ) {
                return array(
                    'ok' => false,
                    'error' => 'Nesouhlasi CRC32 souboru v ZIP.',
                    'nazev' => $nazev
                );
            }


            $soubory[] = array(
                'nazev' => $nazev,
                'velikost' => $nacteno,
                'sha256' => $sha256
            );

            $celkovaVelikost += $nacteno;
        }


        return array(
            'ok' => true,
            'pocet' => count($soubory),
            'velikost' => $celkovaVelikost,
            'soubory' => $soubory
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => 'Pri cteni obsahu ZIP nastala chyba.'
        );

    } finally {

        $zip->close();
    }
}

/**
 * Ziska seznam CSV primo ze zasifrovaneho archivu.
 *
 * Docasne desifruje ZIP, nacte jeho obsah
 * a pomocny ZIP nasledne odstrani.
 *
 * Zasifrovany archiv ani zdrojove CSV nemeni.
 */
function nactiObsahSifrovanehoArchivuCsv($cesta)
{
    if (
        !is_string($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta)
    ) {
        return array(
            'ok' => false,
            'error' => 'Zasifrovany archiv neni dostupny.'
        );
    }

    $vzor = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\.enc\z/';

    if (preg_match($vzor, basename($cesta)) !== 1) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev CSV archivu.'
        );
    }


    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    if (
        !is_dir($adresar) ||
        !is_writable($adresar)
    ) {
        return array(
            'ok' => false,
            'error' => 'Pracovni adresar neni dostupny.'
        );
    }


    $klic = null;
    $pomocnyZip = null;
    $pomocnyVytvoren = false;

    $vysledek = array(
        'ok' => false,
        'error' => 'Nacteni sifrovaneho archivu selhalo.'
    );

    try {

        // Jedinecny nazev pomocneho ZIP.
        $pomocnyZip = $adresar
            . '/csv_obnova_'
            . bin2hex(random_bytes(16))
            . '.zip';


        // Nacteni sifrovaciho klice.
        $cryptoKonfigurace = require __DIR__
            . '/tajne/zaloha_crypto_config.php';

        if (
            !is_array($cryptoKonfigurace) ||
            !isset($cryptoKonfigurace['encryption_key']) ||
            !is_string(
                $cryptoKonfigurace['encryption_key']
            )
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna konfigurace sifrovani.'
            );
        }

        $klic = base64_decode(
            $cryptoKonfigurace['encryption_key'],
            true
        );

        sodium_memzero(
            $cryptoKonfigurace['encryption_key']
        );

        unset($cryptoKonfigurace);

        if (
            $klic === false ||
            strlen($klic) !==
                SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatny sifrovaci klic.'
            );
        }


        // Desifrovani do pomocneho ZIP.
        $desifrovani = desifrujSoubor(
            $cesta,
            $pomocnyZip,
            $klic
        );

        sodium_memzero($klic);
        $klic = null;

        if (!$desifrovani['ok']) {

            $vysledek = $desifrovani;

            $vysledek['faze'] = 'desifrovani';

        } else {

            $pomocnyVytvoren = true;


            // Nacteni seznamu primo z obnoveneho ZIP.
            $vysledek = nactiObsahArchivuCsv(
                $pomocnyZip
            );

            if (!$vysledek['ok']) {
                $vysledek['faze'] = 'cteni_zip';
            }
        }

    } catch (Throwable $e) {

        $vysledek = array(
            'ok' => false,
            'error' => 'Pri cteni sifrovaneho archivu '
                . 'nastala chyba.'
        );

    } finally {

        // Odstraneni klice z pameti.
        if (is_string($klic)) {
            sodium_memzero($klic);
        }


        // Odstraneni pomocneho nesifrovaneho ZIP.
        if ($pomocnyVytvoren) {

            if (!@unlink($pomocnyZip)) {

                $vysledek['ok'] = false;

                $vysledek['warning'] =
                    'Nelze odstranit pomocny ZIP.';

                $vysledek['docasny_soubor'] =
                    $pomocnyZip;

                if (!isset($vysledek['error'])) {

                    $vysledek['error'] =
                        'Uklid pomocneho ZIP selhal.';
                }
            }
        }
    }

    return $vysledek;
}

/**
 * Odstrani puvodni CSV, jejichz obsah odpovida archivu.
 *
 * POZOR:
 * Volajici musi predem overit ulozeni archivu
 * na pCloudu a drzet spolecny zamek zalohovani.
 *
 * Soubory s odlisnym obsahem ponechava.
 * Soubory mimo predany seznam nijak nemeni.
 */
function odstranArchivovaneCsv($adresar, $soubory)
{
    if (
        !is_string($adresar) ||
        $adresar === '' ||
        is_link($adresar) ||
        !is_dir($adresar) ||
        !is_readable($adresar) ||
        !is_writable($adresar)
    ) {
        return array(
            'ok' => false,
            'error' => 'Adresar CSV neni dostupny.'
        );
    }

    if (
        !is_array($soubory) ||
        count($soubory) === 0
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny seznam archivovanych CSV.'
        );
    }

    $vzor = '/\A0x[0-9a-fA-F]{24}_[0-9]+'
        . '(?:\[[1-9][0-9]?\])?\.csv\z/';

    $nazvy = array();


    // Nejprve kontrola celeho seznamu.
    // V teto fazi se jeste nic nemaze.
    foreach ($soubory as $soubor) {

        if (
            !is_array($soubor) ||
            !isset(
                $soubor['nazev'],
                $soubor['velikost'],
                $soubor['sha256']
            ) ||
            !is_string($soubor['nazev']) ||
            preg_match(
                $vzor,
                $soubor['nazev']
            ) !== 1 ||
            !is_int($soubor['velikost']) ||
            $soubor['velikost'] < 0 ||
            !is_string($soubor['sha256']) ||
            preg_match(
                '/\A[0-9a-f]{64}\z/',
                $soubor['sha256']
            ) !== 1
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna polozka seznamu CSV.'
            );
        }

        $klicNazvu = strtolower($soubor['nazev']);

        if (isset($nazvy[$klicNazvu])) {
            return array(
                'ok' => false,
                'error' => 'Duplicitni nazev v seznamu CSV.'
            );
        }

        $nazvy[$klicNazvu] = true;
    }


    // Priprava souhrnu.
    $souhrn = array(
        'ok' => true,
        'pocet' => count($soubory),
        'odstraneno' => 0,
        'jiz_odstraneno' => 0,
        'zmeneno' => 0,
        'chyb' => 0,
        'vysledky' => array()
    );


    // Zpracovani jednotlivych CSV.
    foreach ($soubory as $soubor) {

        $nazev = $soubor['nazev'];

        $cesta = $adresar . '/' . $nazev;

        $vysledek = array(
            'nazev' => $nazev,
            'ok' => true
        );

        clearstatcache(true, $cesta);


        // Symbolicke odkazy nikdy nemazeme.
        if (is_link($cesta)) {

            $vysledek['ok'] = false;

            $vysledek['error'] =
                'CSV je symbolicky odkaz.';

        } elseif (!file_exists($cesta)) {

            // Overeni, ze soubor skutecne chybi.
            $obsah = @scandir($adresar);

            if (
                $obsah === false ||
                in_array($nazev, $obsah, true)
            ) {
                $vysledek['ok'] = false;

                $vysledek['error'] =
                    'Nelze overit neexistenci CSV.';

            } else {

                $vysledek['stav'] = 'jiz_odstraneno';

                $souhrn['jiz_odstraneno']++;
            }

        } elseif (
            !is_file($cesta) ||
            !is_readable($cesta)
        ) {
            $vysledek['ok'] = false;

            $vysledek['error'] =
                'CSV neni dostupny jako bezny soubor.';

        } else {

            $velikost = @filesize($cesta);

            if ($velikost === false) {

                $vysledek['ok'] = false;

                $vysledek['error'] =
                    'Nelze zjistit velikost CSV.';

            } elseif (
                $velikost !== $soubor['velikost']
            ) {
                // Velikost nesouhlasi.
                // Soubor zustane pro dalsi archivaci.
                $vysledek['stav'] = 'zmeneno';

                $vysledek['duvod'] =
                    'Nesouhlasi velikost.';

                $souhrn['zmeneno']++;

            } else {

                // Velikost souhlasi, overime obsah.
                $sha256 = @hash_file(
                    'sha256',
                    $cesta
                );

                if ($sha256 === false) {

                    $vysledek['ok'] = false;

                    $vysledek['error'] =
                        'Nelze vypocitat SHA256 CSV.';

                } elseif (
                    !hash_equals(
                        $soubor['sha256'],
                        $sha256
                    )
                ) {
                    // Obsah nesouhlasi.
                    $vysledek['stav'] = 'zmeneno';

                    $vysledek['duvod'] =
                        'Nesouhlasi SHA256.';

                    $souhrn['zmeneno']++;

                } else {

                    // Velikost i SHA256 souhlasi.
                    if (@unlink($cesta)) {

                        $vysledek['stav'] =
                            'odstraneno';

                        $souhrn['odstraneno']++;

                    } else {

                        $vysledek['ok'] = false;

                        $vysledek['error'] =
                            'Nelze odstranit CSV.';
                    }
                }
            }
        }


        // Evidujeme pripadnou chybu.
        if (!$vysledek['ok']) {

            $vysledek['stav'] = 'error';

            $souhrn['ok'] = false;

            $souhrn['chyb']++;
        }

        $souhrn['vysledky'][] = $vysledek;
    }

    return $souhrn;
}

/**
 * Odstrani nedokoncene pracovni soubory CSV archivace.
 *
 * Definitivni zasifrovane archivy zachovava.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function uklidNedokonceneArchivyCsv()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    if (
        is_link($adresar) ||
        !is_dir($adresar) ||
        !is_readable($adresar) ||
        !is_writable($adresar)
    ) {
        return array(
            'ok' => false,
            'error' => 'Pracovni adresar neni dostupny.'
        );
    }

    $polozky = @scandir($adresar);

    if ($polozky === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze nacist pracovni adresar.'
        );
    }


    // Presne vzory pracovnich souboru.
    $vzorZip = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\z/';

    $vzorPart = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\.enc\.part\z/';

    $vzorObnova = '/\Acsv_obnova_'
        . '[0-9a-f]{32}\.zip\z/';


    $souhrn = array(
        'ok' => true,
        'nalezeno' => 0,
        'odstraneno_zip' => 0,
        'odstraneno_part' => 0,
        'odstraneno_obnova' => 0,
        'odstraneno' => 0,
        'chyb' => 0,
        'vysledky' => array()
    );


    foreach ($polozky as $nazev) {

        // Rozpoznani typu pracovniho souboru.
        if (preg_match($vzorZip, $nazev) === 1) {

            $typ = 'zip';

        } elseif (
            preg_match($vzorPart, $nazev) === 1
        ) {
            $typ = 'part';

        } elseif (
            preg_match($vzorObnova, $nazev) === 1
        ) {
            $typ = 'obnova';

        } else {

            continue;
        }


        $cesta = $adresar . '/' . $nazev;

        clearstatcache(true, $cesta);


        // Zpracovavame pouze bezne soubory.
        if (
            is_link($cesta) ||
            !is_file($cesta)
        ) {
            continue;
        }


        $souhrn['nalezeno']++;

        $vysledek = array(
            'nazev' => $nazev,
            'typ' => $typ,
            'ok' => true
        );


        if (@unlink($cesta)) {

            $souhrn['odstraneno']++;

            $souhrn['odstraneno_' . $typ]++;

        } else {

            $vysledek['ok'] = false;

            $vysledek['error'] =
                'Nelze odstranit pracovni soubor.';

            $vysledek['mistni_soubor'] = $cesta;

            $souhrn['ok'] = false;

            $souhrn['chyb']++;
        }

        $souhrn['vysledky'][] = $vysledek;
    }

    return $souhrn;
}


/**
 * Zajisti existenci overene definitivni kopie
 * CSV archivu na pCloudu.
 *
 * Umoznuje pokracovat po preruseni archivace.
 *
 * Nemaze mistni archiv ani puvodni CSV.
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function zajistiArchivCsvNaPcloud($cesta)
{
    if (
        !is_string($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta)
    ) {
        return array(
            'ok' => false,
            'error' => 'Mistni archiv neni dostupny.'
        );
    }

    $nazev = basename($cesta);

    $vzor = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\.enc\z/';

    if (preg_match($vzor, $nazev) !== 1) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev CSV archivu.'
        );
    }

    $velikost = filesize($cesta);

    if ($velikost === false || $velikost <= 0) {
        return array(
            'ok' => false,
            'error' => 'Neplatna velikost CSV archivu.'
        );
    }


    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $folderId = $konfigurace['pcloud_csv_id'];

    $pendingNazev = $nazev . '.pending';


    // Nacteni aktualniho obsahu vzdalene slozky.
    $slozka = nactiSlozkuPcloud($folderId);

    if (!$slozka['ok']) {

        $slozka['faze'] = 'nacteni_slozky';

        return $slozka;
    }

    if (
        !isset(
            $slozka['metadata']['folderid'],
            $slozka['metadata']['isfolder'],
            $slozka['metadata']['contents']
        ) ||
        (string) $slozka['metadata']['folderid']
            !== (string) $folderId ||
        $slozka['metadata']['isfolder'] !== true ||
        !is_array(
            $slozka['metadata']['contents']
        )
    ) {
        return array(
            'ok' => false,
            'faze' => 'nacteni_slozky',
            'error' => 'Neplatna metadata slozky.'
        );
    }


    // Vyhledani definitivniho a pending archivu.
    $definitivni = array();
    $pending = array();

    foreach (
        $slozka['metadata']['contents'] as $polozka
    ) {

        if (
            !is_array($polozka) ||
            !isset($polozka['name']) ||
            !is_string($polozka['name'])
        ) {
            return array(
                'ok' => false,
                'error' => 'Neplatna polozka slozky.'
            );
        }

        if (
            strcasecmp(
                $polozka['name'],
                $nazev
            ) === 0
        ) {
            $definitivni[] = $polozka;

        } elseif (
            strcasecmp(
                $polozka['name'],
                $pendingNazev
            ) === 0
        ) {
            $pending[] = $polozka;
        }
    }


    // Odmitnuti nejednoznacneho stavu.
    if (
        count($definitivni) + count($pending) > 1
    ) {
        return array(
            'ok' => false,
            'faze' => 'kontrola_nazvu',
            'error' => 'Konflikt vzdalenych CSV archivu.'
        );
    }


    // VARIANTA 1:
    // Archiv na pCloudu jeste neexistuje.
    if (
        count($definitivni) === 0 &&
        count($pending) === 0
    ) {

        $vysledek = nahrajArchivCsv($cesta);

        $vysledek['operace'] = 'nahrani';

        return $vysledek;
    }


    // VARIANTA 2 nebo 3:
    // Existuje definitivni nebo pending archiv.
    if (count($definitivni) === 1) {

        $metadata = $definitivni[0];

        $ocekavanyNazev = $nazev;

        $operace = 'overeni_existujici';

    } else {

        $metadata = $pending[0];

        $ocekavanyNazev = $pendingNazev;

        $operace = 'dokonceni_pending';
    }


    // Kontrola metadat existujiciho archivu.
    if (
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['isfolder'],
            $metadata['parentfolderid'],
            $metadata['size']
        ) ||
        $metadata['isfolder'] !== false ||
        $metadata['name'] !== $ocekavanyNazev ||
        (string) $metadata['parentfolderid']
            !== (string) $folderId ||
        (
            !is_int($metadata['fileid']) &&
            !is_string($metadata['fileid'])
        ) ||
        preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $metadata['fileid']
        ) !== 1 ||
        (string) $metadata['size']
            !== (string) $velikost
    ) {
        return array(
            'ok' => false,
            'faze' => 'kontrola_metadat',
            'operace' => $operace,
            'error' => 'Neplatna metadata archivu.'
        );
    }

    $fileId = $metadata['fileid'];


    // Overeni obsahu vzdaleneho archivu.
    $overeni = overSouborPcloud(
        $cesta,
        $fileId
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni_sha1';

        $overeni['operace'] = $operace;

        return $overeni;
    }


    // Dokonceni pripadneho pending archivu.
    if ($operace === 'dokonceni_pending') {

        $prejmenovani = prejmenujSouborPcloud(
            $fileId,
            $folderId,
            $nazev
        );

        if (!$prejmenovani['ok']) {

            $prejmenovani['faze'] = 'prejmenovani';

            $prejmenovani['operace'] = $operace;

            return $prejmenovani;
        }
    }


    return array(
        'ok' => true,
        'operace' => $operace,
        'fileid' => $fileId,
        'nazev' => $nazev,
        'velikost' => $velikost,
        'sha1' => $overeni['sha1']
    );
}

/**
 * Dokonci archivaci jednoho zasifrovaneho CSV archivu.
 *
 * 1. Nacte seznam archivovanych CSV.
 * 2. Zajisti overenou kopii na pCloudu.
 * 3. Odstrani odpovidajici puvodni CSV.
 * 4. Odstrani mistni zasifrovany archiv.
 *
 * Pri chybe zachovava mistni zasifrovany archiv.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function dokonciArchivCsv($cesta)
{
//    $zacatek = microtime(true);

    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    $csvAdresar = $konfigurace['csv_adresar'];


    // Kontrola umisteni mistniho archivu.
    if (
        !is_string($cesta) ||
        $cesta !== $adresar . '/' . basename($cesta) ||
        is_link($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta)
    ) {
        return array(
            'ok' => false,
            'faze' => 'kontrola_vstupu',
            'error' => 'Mistni CSV archiv neni dostupny.'
        );
    }

    $nazev = basename($cesta);

    $vzor = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\.enc\z/';

    if (preg_match($vzor, $nazev) !== 1) {
        return array(
            'ok' => false,
            'faze' => 'kontrola_vstupu',
            'error' => 'Neplatny nazev CSV archivu.'
        );
    }


    $souhrn = array(
        'ok' => false,
        'nazev' => $nazev,
        'mistni_soubor' => $cesta,
        'obsah' => null,
        'pcloud' => null,
        'odstraneni_csv' => null,
        'mistni_archiv_odstranen' => false
    );

    $faze = 'cteni_archivu';

    try {

        // FAZE 1 - Nacteni obsahu sifrovaneho archivu.
        $obsah = nactiObsahSifrovanehoArchivuCsv(
            $cesta
        );

        if (!$obsah['ok']) {

            $souhrn['obsah'] = $obsah;

            $souhrn['faze'] = $faze;

            $souhrn['error'] = $obsah['error'];

            return $souhrn;
        }

        $souhrn['obsah'] = array(
            'ok' => true,
            'pocet' => $obsah['pocet'],
            'velikost' => $obsah['velikost']
        );


        // FAZE 2 - Zajisteni vzdalene kopie.
        $faze = 'pcloud';

        $pcloud = zajistiArchivCsvNaPcloud(
            $cesta
        );

        $souhrn['pcloud'] = $pcloud;

        if (!$pcloud['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] = $pcloud['error'];

            return $souhrn;
        }


        // FAZE 3 - Odstraneni archivovanych CSV.
        $faze = 'odstraneni_csv';

        $odstraneni = odstranArchivovaneCsv(
            $csvAdresar,
            $obsah['soubory']
        );

        $souhrn['odstraneni_csv'] = $odstraneni;

        if (!$odstraneni['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] =
                $odstraneni['error']
                ?? 'Nektere CSV nelze odstranit.';

            return $souhrn;
        }


        // FAZE 4 - Odstraneni mistniho archivu.
        $faze = 'odstraneni_archivu';

        if (!@unlink($cesta)) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] =
                'Nelze odstranit mistni CSV archiv.';

            return $souhrn;
        }


        // Vsechny faze byly uspesne dokonceny.
        $souhrn['mistni_archiv_odstranen'] = true;

        unset($souhrn['mistni_soubor']);

        $souhrn['ok'] = true;

        return $souhrn;

    } catch (Throwable $e) {

        $souhrn['faze'] = $faze;

        $souhrn['error'] =
            'Pri dokoncovani CSV archivu nastala chyba.';

        return $souhrn;
    }
}


/**
 * Vyhleda a dokonci vsechny cekajici CSV archivy.
 *
 * Archivy zpracovava od nejstarsiho.
 * Pri chybe jednoho pokracuje dalsim archivem.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function dokonciCekajiciArchivyCsv()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    $souhrn = array(
        'ok' => true,
        'nalezeno' => 0,
        'dokonceno' => 0,
        'chyb' => 0,
        'vysledky' => array()
    );


    // Kontrola pracovniho adresare.
    if (
        is_link($adresar) ||
        !is_dir($adresar) ||
        !is_readable($adresar) ||
        !is_writable($adresar)
    ) {
        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Pracovni adresar neni dostupny.';

        return $souhrn;
    }


    // Nacteni obsahu pracovniho adresare.
    $polozky = scandir($adresar);

    if ($polozky === false) {

        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Nelze nacist pracovni adresar.';

        return $souhrn;
    }


    // Vyhledani definitivnich sifrovanych archivu.
    $vzor = '/\Acsv_\d{4}-\d{2}-\d{2}'
        . '_\d{2}-\d{2}-\d{2}\.zip\.enc\z/';

    $archivy = array();

    foreach ($polozky as $nazev) {

        if (preg_match($vzor, $nazev) !== 1) {
            continue;
        }

        $cesta = $adresar . '/' . $nazev;

        clearstatcache(true, $cesta);

        if (
            is_link($cesta) ||
            !is_file($cesta)
        ) {
            continue;
        }

        $archivy[] = $nazev;
    }


    // Serazeni od nejstarsiho archivu.
    sort($archivy, SORT_STRING);

    $souhrn['nalezeno'] = count($archivy);


    // Dokonceni jednotlivych archivu.
    foreach ($archivy as $nazev) {

        $cesta = $adresar . '/' . $nazev;

        try {

            $vysledek = dokonciArchivCsv(
                $cesta
            );

        } catch (Throwable $e) {

            $vysledek = array(
                'ok' => false,
                'error' =>
                    'Pri dokoncovani archivu nastala chyba.'
            );
        }

        $vysledek['nazev'] = $nazev;

        if ($vysledek['ok']) {

            $souhrn['dokonceno']++;

        } else {

            $souhrn['ok'] = false;

            $souhrn['chyb']++;

            $vysledek['mistni_soubor'] = $cesta;
        }

        $souhrn['vysledky'][] = $vysledek;
    }

    return $souhrn;
}


/**
 * Vytvori a dokonci novy CSV archiv.
 *
 * Pokud nejsou zadne CSV, skonci uspesne
 * bez vytvareni archivu.
 *
 * Volajici musi drzet spolecny zamek
 * a predem uspesne dokoncit cekajici archivy.
 */
function zalohujCsv()
{
    $zacatek = microtime(true);

    $souhrn = array(
        'ok' => false,
        'prazdno' => false,
        'pocet' => 0,
        'velikost_csv' => 0,
        'velikost_zip' => 0,
        'velikost_enc' => 0,
        'nazev' => null,
        'dokonceni' => null
    );

    $zipCesta = null;

    $faze = 'nacteni_csv';

    try {

        // FAZE 1 - Nacteni seznamu CSV.
        $zdroj = nactiCsvProArchivaci();

        if (!$zdroj['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] = $zdroj['error'];

            return $souhrn;
        }

        $souhrn['pocet'] = $zdroj['pocet'];

        $souhrn['velikost_csv'] =
            $zdroj['velikost'];


        // Zadna data k archivaci.
        if ($zdroj['pocet'] === 0) {

            $souhrn['ok'] = true;

            $souhrn['prazdno'] = true;

            return $souhrn;
        }


        // FAZE 2 - Vytvoreni ZIP archivu.
        $faze = 'vytvoreni_zip';

        $zip = vytvorArchivCsv(
            $zdroj['soubory']
        );

        if (!$zip['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] = $zip['error'];

            return $souhrn;
        }

        $zipCesta = $zip['cesta'];

        $souhrn['velikost_zip'] =
            $zip['velikost'];


        // FAZE 3 - Overeni obsahu ZIP.
        $faze = 'overeni_zip';

        $overeni = overArchivCsv(
            $zipCesta,
            $zdroj['soubory']
        );

        if (!$overeni['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] = $overeni['error'];

            return $souhrn;
        }


        // FAZE 4 - Zasifrovani ZIP.
        $faze = 'sifrovani';

        $enc = zasifrujArchivCsv(
            $zipCesta
        );

        if (!$enc['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] = $enc['error'];

            if (isset($enc['docasny_soubor'])) {

                $souhrn['docasny_soubor'] =
                    $enc['docasny_soubor'];
            }

            return $souhrn;
        }

        $souhrn['nazev'] = $enc['nazev'];

        $souhrn['velikost_enc'] =
            $enc['velikost'];

        $souhrn['mistni_soubor'] =
            $enc['cesta'];

        if (isset($enc['varovani'])) {

            $souhrn['varovani'] =
                $enc['varovani'];
        }

        if (isset($enc['docasny_soubor'])) {

            $souhrn['docasny_soubor'] =
                $enc['docasny_soubor'];
        }


        // FAZE 5 - Odstraneni nesifrovaneho ZIP.
        $faze = 'odstraneni_zip';

        if (!@unlink($zipCesta)) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] =
                'Nelze odstranit nesifrovany ZIP.';

            return $souhrn;
        }

        $zipCesta = null;


        // FAZE 6 - Dokonceni archivace.
        $faze = 'dokonceni';

        $dokonceni = dokonciArchivCsv(
            $enc['cesta']
        );

        $souhrn['dokonceni'] = $dokonceni;

        if (!$dokonceni['ok']) {

            $souhrn['faze'] = $faze;

            $souhrn['error'] =
                $dokonceni['error'];

            return $souhrn;
        }


        // Archivace byla uspesne dokoncena.
        unset($souhrn['mistni_soubor']);

        $souhrn['ok'] = true;

        return $souhrn;

    } catch (Throwable $e) {

        $souhrn['faze'] = $faze;

        $souhrn['error'] =
            'Pri archivaci CSV nastala chyba.';

        return $souhrn;

    } finally {

        // Uklid pripadneho nesifrovaneho ZIP.
        if ($zipCesta !== null) {

            clearstatcache(true, $zipCesta);

            if (
                file_exists($zipCesta) ||
                is_link($zipCesta)
            ) {

                if (!@unlink($zipCesta)) {

                    error_log(
                        'SQM: Nelze odstranit '
                        . 'pracovni ZIP archiv CSV.'
                    );
                }
            }
        }
    }
}


