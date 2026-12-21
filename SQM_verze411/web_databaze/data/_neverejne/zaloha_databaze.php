<?php

require_once __DIR__ . '/zaloha_crypto.php';
require_once __DIR__ . '/mysqldump.php';
require_once __DIR__ . '/pcloud.php';


/**
 * Vytvori komprimovanou zalohu databaze.
 *
 * Pri uspechu vraci:
 *   ok       - true
 *   cesta    - cesta k vytvorenemu souboru
 *   velikost - velikost souboru v bajtech
 *
 * Pri chybe vraci:
 *   ok       - false
 *   error    - popis chyby
 */
function vytvorZalohuDatabaze()
{
    $konfigurace = require __DIR__ . '/zaloha_config.php';

    $db = require __DIR__
        . '/tajne/zaloha_db_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    if (!is_dir($adresar) || !is_writable($adresar)) {
        return array(
            'ok' => false,
            'error' => 'Pracovni adresar neni dostupny.'
        );
    }

    $datum = new DateTimeImmutable(
        'now',
        new DateTimeZone($konfigurace['casove_pasmo'])
    );

    $nazev = 'sqm_'
        . $datum->format('Y-m-d_H-i-s')
        . '.sql.gz';

    $cesta = $adresar . '/' . $nazev;

    // Vyhrazeni vystupniho souboru bez prepsani.
    $soubor = @fopen($cesta, 'xb');

    if ($soubor === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze vytvorit vystupni soubor.'
        );
    }

    fclose($soubor);

    if (!chmod($cesta, 0600)) {

        @unlink($cesta);

        return array(
            'ok' => false,
            'error' => 'Nelze nastavit prava souboru.'
        );
    }

    $nastaveni = array(
        'compress' =>
            Ifsnop\Mysqldump\Mysqldump::GZIP,

        'single-transaction' => true,
        'lock-tables' => false,
        'add-locks' => false,
        'default-character-set' => 'utf8mb4',
        'hex-blob' => true,
        'add-drop-table' => false,
        'reset-auto-increment' => false
    );

    try {

        $dump = new Ifsnop\Mysqldump\Mysqldump(
            $db['dsn'],
            $db['uzivatel'],
            $db['heslo'],
            $nastaveni
        );

        $dump->start($cesta);

        clearstatcache(true, $cesta);

        $velikost = filesize($cesta);

        if ($velikost === false || $velikost === 0) {
            throw new RuntimeException(
                'Vystupni soubor je prazdny nebo nedostupny.'
            );
        }

        return array(
            'ok' => true,
            'cesta' => $cesta,
            'velikost' => $velikost
        );

    } catch (Throwable $e) {

        if (is_file($cesta)) {
            @unlink($cesta);
        }

        return array(
            'ok' => false,
            'error' => 'Vytvoreni databazove zalohy selhalo.'
        );
    }
}



/**
 * Zasifruje komprimovanou databazovou zalohu.
 *
 * Pri uspechu vraci:
 *   ok       - true
 *   cesta    - cesta k zasifrovanemu souboru
 *   velikost - velikost zasifrovaneho souboru
 *
 * Pri chybe vraci:
 *   ok       - false
 *   error    - popis chyby
 *
 * Puvodni soubor tato funkce nemaze.
 */
function zasifrujZalohuDatabaze($cesta)
{
    // Kontrola vstupniho souboru.
    if (
        !is_string($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta) ||
        substr($cesta, -7) !== '.sql.gz'
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny soubor databazove zalohy.'
        );
    }

    // Definitivni a docasny nazev vystupniho souboru.
    $vystup = $cesta . '.enc';
    $docasnyVystup = $vystup . '.part';

    // Ochrana pred prepsanim existujicich souboru.
    if (
        file_exists($vystup) ||
        is_link($vystup) ||
        file_exists($docasnyVystup) ||
        is_link($docasnyVystup)
    ) {
        return array(
            'ok' => false,
            'error' => 'Vystupni soubor jiz existuje.'
        );
    }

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
            'error' => 'Chybi sifrovaci klic.'
        );
    }

    $klic = base64_decode(
        $konfigurace['encryption_key'],
        true
    );

    sodium_memzero($konfigurace['encryption_key']);
    unset($konfigurace);

    if (
        $klic === false ||
        strlen($klic) !==
            SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES
    ) {
        if (is_string($klic)) {
            sodium_memzero($klic);
        }

        return array(
            'ok' => false,
            'error' => 'Neplatny sifrovaci klic.'
        );
    }

    // Sifrovani do docasneho souboru.
    try {

        $vysledek = zasifrujSoubor(
            $cesta,
            $docasnyVystup,
            $klic
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' => 'Sifrovani databazove zalohy selhalo.'
        );

    } finally {

        sodium_memzero($klic);
    }

    if (!$vysledek['ok']) {
        return $vysledek;
    }

    // Kontrola dokonceneho docasneho souboru.
    clearstatcache(true, $docasnyVystup);

    $velikost = filesize($docasnyVystup);

    if ($velikost === false || $velikost === 0) {
        return array(
            'ok' => false,
            'error' => 'Zasifrovany soubor je nedostupny.'
        );
    }

    // Opakovana kontrola pred prejmenovanim.
    clearstatcache(true, $vystup);

    if (file_exists($vystup) || is_link($vystup)) {
        return array(
            'ok' => false,
            'error' => 'Definitivni soubor jiz existuje.',
            'docasny_soubor' => $docasnyVystup
        );
    }

    // Prideleni definitivniho nazvu.
    if (!@rename($docasnyVystup, $vystup)) {
        return array(
            'ok' => false,
            'error' => 'Nelze dokoncit mistni zalohu.',
            'docasny_soubor' => $docasnyVystup
        );
    }

    return array(
        'ok' => true,
        'cesta' => $vystup,
        'velikost' => $velikost
    );
}


/**
 * Nahraje zasifrovanou databazovou zalohu na pCloud,
 * overi jeji integritu a prideli ji definitivni nazev.
 *
 * Mistni soubor neodstranuje.
 */
function nahrajZalohuDatabaze($cesta)
{
    // Kontrola vstupniho souboru.
    if (
        !is_string($cesta) ||
        !is_file($cesta) ||
        !is_readable($cesta) ||
        substr($cesta, -11) !== '.sql.gz.enc'
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny soubor zasifrovane zalohy.'
        );
    }

    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $folderId = $konfigurace['pcloud_databaze_id'];

    $velikost = filesize($cesta);

    if ($velikost === false || $velikost === 0) {
        return array(
            'ok' => false,
            'error' => 'Zasifrovana zaloha je prazdna nebo nedostupna.'
        );
    }

    // Definitivni a docasny nazev souboru.
    $nazev = basename($cesta);
    $docasnyNazev = $nazev . '.pending';

    // Kontrola obsahu cilove slozky.
    $slozka = nactiSlozkuPcloud($folderId);

    if (!$slozka['ok']) {
        return $slozka;
    }

    // Ochrana pred konfliktem nazvu.
    foreach ($slozka['metadata']['contents'] as $polozka) {

        if (
            strcasecmp($polozka['name'], $nazev) === 0 ||
            strcasecmp($polozka['name'], $docasnyNazev) === 0
        ) {
            return array(
                'ok' => false,
                'error' => 'Nazev zalohy je na pCloudu jiz obsazen.',
                'konfliktni_nazev' => $polozka['name']
            );
        }
    }

    // Nahrani souboru pod docasnym nazvem.
    $nahrani = nahrajSouborNaPcloud(
        $cesta,
        $folderId,
        $docasnyNazev
    );

    if (!$nahrani['ok']) {
        return $nahrani;
    }

    $metadata = $nahrani['metadata'];

    if (
        !isset($metadata['fileid']) ||
        !isset($metadata['name'])
    ) {
        return array(
            'ok' => false,
            'error' => 'Chybi metadata nahraneho souboru.'
        );
    }

    $fileId = $metadata['fileid'];

    // Kontrola docasneho nazvu.
    if ($metadata['name'] !== $docasnyNazev) {
        return array(
            'ok' => false,
            'error' => 'Neocekavany nazev nahraneho souboru.',
            'fileid' => $fileId,
            'vzdalene_jmeno' => $metadata['name']
        );
    }

    // Overeni integrity nahraneho souboru.
    $overeni = overSouborPcloud(
        $cesta,
        $fileId
    );


    if (!$overeni['ok']) {

        $overeni['error'] =
            'Overeni zalohy na pCloudu selhalo: '
            . $overeni['error'];

        $overeni['fileid'] = $fileId;
        $overeni['vzdalene_jmeno'] = $docasnyNazev;

        return $overeni;
    }

    // Prideleni definitivniho nazvu.
    $prejmenovani = prejmenujSouborPcloud(
        $fileId,
        $folderId,
        $nazev
    );




    if (!$prejmenovani['ok']) {

        $prejmenovani['error'] =
            'Dokonceni zalohy na pCloudu selhalo: '
            . $prejmenovani['error'];

        $prejmenovani['fileid'] = $fileId;

        return $prejmenovani;
    }

    // Uspesne dokonceni vsech operaci.
    return array(
        'ok' => true,
        'fileid' => $fileId,
        'nazev' => $prejmenovani['metadata']['name'],
        'velikost' => $velikost,
        'sha1' => $overeni['sha1']
    );
}


/**
 * Provede kompletni zalohovani databaze na pCloud.
 *
 * Zajistuje:
 * - export a kompresi databaze
 * - sifrovani zalohy
 * - odstraneni nesifrovaneho exportu
 * - prenos na pCloud
 * - overeni integrity
 * - uklid mistni zasifrovane zalohy
 *
 * Funkce zatim neresi mazani starych zaloh,
 * logovani ani ochranu proti soubeznemu spusteni.
 */
function zalohujDatabazi()
{
    $zacatek = microtime(true);

    // 1. Vytvoreni databazove zalohy.
    $export = vytvorZalohuDatabaze();

    if (!$export['ok']) {
        return array(
            'ok' => false,
            'faze' => 'export',
            'error' => $export['error']
        );
    }

    $cesta = $export['cesta'];

    // 2. Zasifrovani databazove zalohy.
    $sifrovani = zasifrujZalohuDatabaze($cesta);

    if (!$sifrovani['ok']) {

        $vysledek = array(
            'ok' => false,
            'faze' => 'sifrovani',
            'error' => $sifrovani['error']
        );

        if (!@unlink($cesta)) {
            $vysledek['warning'] =
                'Nelze odstranit nesifrovanou zalohu.';

            $vysledek['mistni_soubor'] = $cesta;
        }

        return $vysledek;
    }

    $cestaEnc = $sifrovani['cesta'];

    // 3. Odstraneni nesifrovaneho souboru.
    if (!@unlink($cesta)) {
        return array(
            'ok' => false,
            'faze' => 'uklid_exportu',
            'error' =>
                'Nelze odstranit nesifrovanou zalohu.',
            'mistni_soubor' => $cesta,
            'zasifrovany_soubor' => $cestaEnc
        );
    }

    // 4. Prenos na pCloud a overeni integrity.
    $nahrani = nahrajZalohuDatabaze($cestaEnc);

if (!$nahrani['ok']) {
    $nahrani['faze'] = 'pcloud';
    $nahrani['mistni_soubor'] = $cestaEnc;

    return $nahrani;
}

    // 5. Priprava uspesneho vysledku.
    $vysledek = array(
        'ok' => true,
        'fileid' => $nahrani['fileid'],
        'nazev' => $nahrani['nazev'],
        'velikost_exportu' => $export['velikost'],
        'velikost' => $nahrani['velikost'],
        'sha1' => $nahrani['sha1']
    );

    // 6. Odstraneni mistni zasifrovane zalohy.
    if (!@unlink($cestaEnc)) {

        $vysledek['warning'] =
            'Nelze odstranit mistni zasifrovanou zalohu.';

        $vysledek['mistni_soubor'] = $cestaEnc;
    }

    // 7. Celkova doba zpracovani.
    $vysledek['doba'] = microtime(true) - $zacatek;

    return $vysledek;
}


/**
 * Zpracuje mistni cekajici databazove zalohy.
 *
 * Existujici definitivni zalohy overi.
 * Existujici zalohy .pending overi a prejmenuje.
 * Chybejici zalohy nahraje standardnim postupem.
 *
 * Mistni soubory odstranuje pouze po uspesnem
 * overeni a dokonceni vzdalene zalohy.
 */
function odesliCekajiciZalohyDatabaze()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];
    $folderId = $konfigurace['pcloud_databaze_id'];

    // Kontrola pracovniho adresare.
    if (!is_dir($adresar) || !is_readable($adresar)) {
        return array(
            'ok' => false,
            'error' => 'Pracovni adresar neni dostupny.'
        );
    }

    $obsah = scandir($adresar);

    if ($obsah === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze nacist pracovni adresar.'
        );
    }

    // Vyhledani cekajicich databazovych zaloh.
    $soubory = array();

    foreach ($obsah as $nazev) {

        if (!preg_match(
            '/\Asqm_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql\.gz\.enc\z/',
            $nazev
        )) {
            continue;
        }

        $cesta = $adresar . '/' . $nazev;

        if (is_file($cesta) && !is_link($cesta)) {
            $soubory[] = $nazev;
        }
    }

    // Nejstarsi zalohy budou zpracovany jako prvni.
    sort($soubory, SORT_STRING);

    $souhrn = array(
        'ok' => true,
        'nalezeno' => count($soubory),
        'nahrano' => 0,
        'jiz_existovalo' => 0,
        'dokonceno_pending' => 0,
        'odstraneno' => 0,
        'chyb' => 0,
        'vysledky' => array()
    );

    // Pokud neni co zpracovat, pCloud nekontaktujeme.
    if (count($soubory) === 0) {
        return $souhrn;
    }

    // Nacteni obsahu vzdalene slozky.
    $slozka = nactiSlozkuPcloud($folderId);

    if (!$slozka['ok']) {
        $slozka['faze'] = 'nacteni_slozky';
        return $slozka;
    }

    // Vytvoreni seznamu vzdalenych polozek.
    $vzdalene = array();

    foreach ($slozka['metadata']['contents'] as $polozka) {

        if (isset($polozka['name'])) {
            $index = strtolower($polozka['name']);
            $vzdalene[$index][] = $polozka;
        }
    }

    // Postupne zpracovani mistnich zaloh.
    foreach ($soubory as $nazev) {

        $cesta = $adresar . '/' . $nazev;
        $docasnyNazev = $nazev . '.pending';

        $index = strtolower($nazev);
        $docasnyIndex = strtolower($docasnyNazev);

        // 1. Existuje definitivni vzdalena zaloha.
        if (isset($vzdalene[$index])) {

            $polozky = $vzdalene[$index];

            if (
                count($polozky) !== 1 ||
                $polozky[0]['name'] !== $nazev ||
                !isset($polozky[0]['isfolder']) ||
                $polozky[0]['isfolder'] ||
                !isset($polozky[0]['fileid'])
            ) {
                $vysledek = array(
                    'ok' => false,
                    'error' => 'Konflikt nazvu na pCloudu.'
                );

            } else {

                $fileId = $polozky[0]['fileid'];

                $vysledek = overSouborPcloud(
                    $cesta,
                    $fileId
                );

                $vysledek['fileid'] = $fileId;
            }

            $vysledek['operace'] = 'overeni_existujici';

            if ($vysledek['ok']) {
                $souhrn['jiz_existovalo']++;
            }

            // Pripadny soubor .pending ponechame.
            if (isset($vzdalene[$docasnyIndex])) {
                $vysledek['warning'] =
                    'Soucasne existuje take soubor .pending.';
            }

        // 2. Existuje pouze nedokoncena zaloha .pending.
        } elseif (isset($vzdalene[$docasnyIndex])) {

            $polozky = $vzdalene[$docasnyIndex];

            if (
                count($polozky) !== 1 ||
                $polozky[0]['name'] !== $docasnyNazev ||
                !isset($polozky[0]['isfolder']) ||
                $polozky[0]['isfolder'] ||
                !isset($polozky[0]['fileid'])
            ) {
                $vysledek = array(
                    'ok' => false,
                    'error' => 'Konflikt nazvu souboru .pending.'
                );

            } else {

                $fileId = $polozky[0]['fileid'];

                // Overeni obsahu nedokoncene zalohy.
                $vysledek = overSouborPcloud(
                    $cesta,
                    $fileId
                );

                $vysledek['fileid'] = $fileId;

                if ($vysledek['ok']) {

                    // Kontrolni soucty souhlasi.
                    $sha1 = $vysledek['sha1'];

                    $prejmenovani = prejmenujSouborPcloud(
                        $fileId,
                        $folderId,
                        $nazev
                    );

                    if (!$prejmenovani['ok']) {

                        $vysledek = $prejmenovani;

                        $vysledek['error'] =
                            'Dokonceni zalohy selhalo: '
                            . $vysledek['error'];

                        $vysledek['fileid'] = $fileId;

                    } else {

                        $vysledek = array(
                            'ok' => true,
                            'fileid' => $fileId,
                            'sha1' => $sha1
                        );

                        $souhrn['dokonceno_pending']++;
                    }
                }
            }

            $vysledek['operace'] = 'dokonceni_pending';

        // 3. Vzdalena zaloha zatim neexistuje.
        } else {

            $vysledek = nahrajZalohuDatabaze($cesta);

            $vysledek['operace'] = 'nahrani';

            if ($vysledek['ok']) {
                $souhrn['nahrano']++;
            }
        }

        $vysledek['nazev'] = $nazev;

        // Mistni soubor odstranime pouze po uspechu.
        if ($vysledek['ok']) {

            if (@unlink($cesta)) {

                $souhrn['odstraneno']++;
                $vysledek['mistni_odstranen'] = true;

            } else {

                $vysledek['ok'] = false;

                $vysledek['error'] =
                    'Nelze odstranit mistni zalohu.';

                $vysledek['mistni_odstranen'] = false;
            }

        } else {

            $vysledek['mistni_odstranen'] = false;
        }

        // Zaznamenani pripadne chyby.
        if (!$vysledek['ok']) {

            $souhrn['ok'] = false;
            $souhrn['chyb']++;

            $vysledek['mistni_soubor'] = $cesta;
        }

        $souhrn['vysledky'][] = $vysledek;
    }

    return $souhrn;
}


/**
 * Odstrani pozustatky nedokonceneho zalohovani databaze.
 *
 * Odstranuje pouze:
 * - nesifrovane exporty .sql.gz
 * - docasne sifrovane soubory .sql.gz.enc.part
 *
 * Dokoncene zalohy .sql.gz.enc ponechava.
 *
 * Funkci lze v beznem provozu volat pouze
 * po ziskani spolecneho zamku zalohovani.
 */
function uklidNedokonceneZalohyDatabaze()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['docasny_adresar'];

    // Kontrola pracovniho adresare.
    if (!is_dir($adresar) || !is_readable($adresar)) {
        return array(
            'ok' => false,
            'error' => 'Pracovni adresar neni dostupny.'
        );
    }

    $obsah = scandir($adresar);

    if ($obsah === false) {
        return array(
            'ok' => false,
            'error' => 'Nelze nacist pracovni adresar.'
        );
    }

    // Priprava souhrnu operaci.
    $souhrn = array(
        'ok' => true,
        'nalezeno' => 0,
        'odstraneno_exportu' => 0,
        'odstraneno_part' => 0,
        'odstraneno' => 0,
        'chyb' => 0,
        'vysledky' => array()
    );

    foreach ($obsah as $nazev) {

        // Rozpoznani nesifrovaneho exportu.
        if (preg_match(
            '/\Asqm_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql\.gz\z/',
            $nazev
        )) {
            $typ = 'export';

        // Rozpoznani docasneho sifrovaneho souboru.
        } elseif (preg_match(
            '/\Asqm_\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\.sql\.gz\.enc\.part\z/',
            $nazev
        )) {
            $typ = 'part';

        } else {
            continue;
        }

        $cesta = $adresar . '/' . $nazev;

        // Adresare a symbolicke odkazy ignorujeme.
        if (is_link($cesta) || !is_file($cesta)) {
            continue;
        }

        $souhrn['nalezeno']++;

        $vysledek = array(
            'nazev' => $nazev,
            'typ' => $typ
        );

        // Odstraneni nepotrebneho souboru.
        if (@unlink($cesta)) {

            $vysledek['ok'] = true;

            $souhrn['odstraneno']++;

            if ($typ === 'export') {
                $souhrn['odstraneno_exportu']++;
            } else {
                $souhrn['odstraneno_part']++;
            }

        } else {

            $vysledek['ok'] = false;

            $vysledek['error'] =
                'Nelze odstranit nedokoncenou zalohu.';

            $vysledek['mistni_soubor'] = $cesta;

            $souhrn['ok'] = false;
            $souhrn['chyb']++;
        }

        $souhrn['vysledky'][] = $vysledek;
    }

    return $souhrn;
}



/**
 * Vyhodnoti pravidla retence databazovych zaloh.
 *
 * Funkce nekomunikuje s pCloudem a nemaze soubory.
 * Pouze rozdeluje predane polozky podle pravidel retence.
 */
function vyhodnotRetenciDatabaze(
    $polozky,
    $referencniDatum,
    $pocetDni
) {
    // Kontrola vstupnich parametru.
    if (
        !is_array($polozky) ||
        !($referencniDatum instanceof DateTimeImmutable) ||
        !is_int($pocetDni) ||
        $pocetDni < 1
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatne parametry retence.'
        );
    }

    $casovePasmo = $referencniDatum->getTimezone();

    // Hranice uchovavani vcetne aktualniho dne.
    $hranice = $referencniDatum
        ->setTime(0, 0, 0)
        ->sub(new DateInterval(
            'P' . ($pocetDni - 1) . 'D'
        ));

    $platne = array();

    $souhrn = array(
        'ok' => true,
        'hranice' => $hranice->format('Y-m-d H:i:s'),
        'zachovat' => array(),
        'odstranit' => array(),
        'ignorovat' => array(),
        'varovani' => array()
    );

    // Rozpoznani platnych databazovych zaloh.
    foreach ($polozky as $polozka) {

        if (
            !is_array($polozka) ||
            !isset($polozka['name']) ||
            !is_string($polozka['name']) ||
            !isset($polozka['isfolder']) ||
            $polozka['isfolder'] !== false
        ) {
            $souhrn['ignorovat'][] = array(
                'polozka' => $polozka,
                'duvod' => 'Nejedna se o bezny soubor.'
            );

            continue;
        }

        $nazev = $polozka['name'];

        // Kontrola formatu nazvu.
        if (!preg_match(
            '/\Asqm_(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.sql\.gz\.enc\z/',
            $nazev,
            $shoda
        )) {
            $souhrn['ignorovat'][] = array(
                'nazev' => $nazev,
                'duvod' => 'Neodpovidajici nazev.'
            );

            continue;
        }

        // Kontrola identifikatoru souboru.
        if (
            !isset($polozka['fileid']) ||
            (
                !is_int($polozka['fileid']) &&
                !is_string($polozka['fileid'])
            ) ||
            !preg_match(
                '/\A[1-9][0-9]*\z/',
                (string) $polozka['fileid']
            )
        ) {
            $souhrn['ignorovat'][] = array(
                'nazev' => $nazev,
                'duvod' => 'Neplatny identifikator souboru.'
            );

            continue;
        }

        // Prevod data a casu z nazvu souboru.
        $datum = DateTimeImmutable::createFromFormat(
            '!Y-m-d_H-i-s',
            $shoda[1],
            $casovePasmo
        );

        // Odmitnuti neplatnych a normalizovanych dat.
        if (
            $datum === false ||
            $datum->format('Y-m-d_H-i-s') !== $shoda[1]
        ) {
            $souhrn['ignorovat'][] = array(
                'nazev' => $nazev,
                'duvod' => 'Neplatne datum nebo cas.'
            );

            continue;
        }

        // Zalohy z budoucnosti nebudeme mazat.
        if ($datum > $referencniDatum) {

            $souhrn['ignorovat'][] = array(
                'nazev' => $nazev,
                'duvod' => 'Datum zalohy je v budoucnosti.'
            );

            $souhrn['varovani'][] =
                'Datum zalohy je v budoucnosti: ' . $nazev;

            continue;
        }

        // Zarazeni platne zalohy.
        $platne[] = array(
            'fileid' => $polozka['fileid'],
            'nazev' => $nazev,
            'datum' => $datum,
            'mesic' => $datum->format('Y-m')
        );
    }

    // Pokud neexistuje zadna platna zaloha,
    // neni co vyhodnocovat.
    if (count($platne) === 0) {
        return $souhrn;
    }

    // Chronologicke serazeni od nejstarsi zalohy.
    usort($platne, function ($a, $b) {
        return strcmp($a['nazev'], $b['nazev']);
    });

    // Kontrola duplicitnich nazvu a identifikatoru.
    $nazvy = array();
    $identifikatory = array();

    foreach ($platne as $zaloha) {

        $nazev = $zaloha['nazev'];
        $fileId = (string) $zaloha['fileid'];

        if (
            isset($nazvy[$nazev]) ||
            isset($identifikatory[$fileId])
        ) {
            return array(
                'ok' => false,
                'error' => 'Duplicitni nazev nebo identifikator zalohy.'
            );
        }

        $nazvy[$nazev] = true;
        $identifikatory[$fileId] = true;
    }

    // Identifikace nejnovejsi zalohy.
    $nejnovejsiNazev =
        $platne[count($platne) - 1]['nazev'];

    // Evidence jiz nalezenych mesicnich zaloh.
    $mesicniZalohy = array();

    // Vyhodnoceni jednotlivych zaloh.
    foreach ($platne as $zaloha) {

        $duvody = array();

        // Prvni dostupna zaloha kazdeho mesice.
        if (!isset($mesicniZalohy[$zaloha['mesic']])) {

            $mesicniZalohy[$zaloha['mesic']] = true;

            $duvody[] = 'mesicni_zaloha';
        }

        // Zaloha patri do uchovavaneho obdobi.
        if ($zaloha['datum'] >= $hranice) {

            $duvody[] = 'denni_retence';
        }

        // Dodatecna ochrana nejnovejsi zalohy.
        if ($zaloha['nazev'] === $nejnovejsiNazev) {

            $duvody[] = 'nejnovejsi_zaloha';
        }

        // Priprava vystupni polozky.
        $vysledek = array(
            'fileid' => $zaloha['fileid'],
            'nazev' => $zaloha['nazev'],
            'datum' => $zaloha['datum']
                ->format('Y-m-d H:i:s'),
            'mesic' => $zaloha['mesic']
        );

        if (count($duvody) > 0) {

            $vysledek['duvody'] = $duvody;

            $souhrn['zachovat'][] = $vysledek;

        } else {

            $vysledek['duvod'] =
                'Mimo obdobi retence.';

            $souhrn['odstranit'][] = $vysledek;
        }
    }

    return $souhrn;
}



/**
 * Nacte skutecny seznam databazovych zaloh z pCloudu
 * a vyhodnoti pravidla retence.
 *
 * Funkce zadne soubory nemaze.
 */
function nactiRetenciDatabaze()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    // Kontrola konfigurace retence.
    if (
        !isset($konfigurace['databaze_pocet_dni']) ||
        !is_int($konfigurace['databaze_pocet_dni']) ||
        $konfigurace['databaze_pocet_dni'] < 1 ||
        !isset($konfigurace['databaze_mesicni_zalohy']) ||
        $konfigurace['databaze_mesicni_zalohy'] !== true
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatna konfigurace retence.'
        );
    }

    $folderId = $konfigurace['pcloud_databaze_id'];

    // Nacteni skutecneho obsahu slozky na pCloudu.
    $slozka = nactiSlozkuPcloud($folderId);

    if (!$slozka['ok']) {

        $slozka['faze'] = 'nacteni_slozky';

        return $slozka;
    }

    // Kontrola prijatych metadat.
    if (
        !isset($slozka['metadata']['folderid']) ||
        (string) $slozka['metadata']['folderid']
            !== (string) $folderId ||
        !isset($slozka['metadata']['isfolder']) ||
        $slozka['metadata']['isfolder'] !== true ||
        !isset($slozka['metadata']['contents']) ||
        !is_array($slozka['metadata']['contents'])
    ) {
        return array(
            'ok' => false,
            'faze' => 'kontrola_slozky',
            'error' => 'Neocekavana metadata slozky.'
        );
    }

    // Aktualni datum a cas.
    $referencniDatum = new DateTimeImmutable(
        'now',
        new DateTimeZone(
            $konfigurace['casove_pasmo']
        )
    );

    // Vyhodnoceni pravidel retence.
    $vysledek = vyhodnotRetenciDatabaze(
        $slozka['metadata']['contents'],
        $referencniDatum,
        $konfigurace['databaze_pocet_dni']
    );

    if (!$vysledek['ok']) {

        $vysledek['faze'] = 'vyhodnoceni_retence';

        return $vysledek;
    }

    // Doplneni informaci o provedene kontrole.
    $vysledek['folderid'] = $folderId;

    $vysledek['referencni_datum'] =
        $referencniDatum->format('Y-m-d H:i:s');

    $vysledek['pocet_polozek'] =
        count($slozka['metadata']['contents']);

    return $vysledek;
}

/**
 * Provede retenci databazovych zaloh na pCloudu.
 *
 * Vychozim rezimem je pouze simulace.
 *
 * Pri skutecnem mazani musi byt predan identifikator
 * nove vytvorene a overene databazove zalohy.
 *
 * Skutecne mazani smi probihat pouze pod spolecnym
 * zamkem zalohovaciho procesu.
 */
function promazStareZalohyDatabaze(
    $pouzeSimulace = true,
    $novaZalohaId = null
) {
    // Kontrola rezimu provozu.
    if (!is_bool($pouzeSimulace)) {
        return array(
            'ok' => false,
            'error' => 'Neplatny rezim retence.'
        );
    }

    // Pri skutecnem mazani je identifikator povinny.
    if (!$pouzeSimulace) {

        if (
            (
                !is_int($novaZalohaId) &&
                !is_string($novaZalohaId)
            ) ||
            !preg_match(
                '/\A[1-9][0-9]*\z/',
                (string) $novaZalohaId
            )
        ) {
            return array(
                'ok' => false,
                'error' => 'Chybi platny identifikator nove zalohy.'
            );
        }
    }

    // Nacteni aktualniho stavu retence.
    $retence = nactiRetenciDatabaze();

    if (!$retence['ok']) {
        return $retence;
    }

    // Priprava souhrnu operaci.
    $souhrn = array(
        'ok' => true,
        'simulace' => $pouzeSimulace,
        'folderid' => $retence['folderid'],
        'referencni_datum' => $retence['referencni_datum'],
        'hranice' => $retence['hranice'],
        'zachovano' => count($retence['zachovat']),
        'planovano' => count($retence['odstranit']),
        'ignorovano' => count($retence['ignorovat']),
        'odstraneno' => 0,
        'chyb' => 0,
        'varovani' => $retence['varovani'],
        'plan' => $retence['odstranit'],
        'vysledky' => array()
    );

    // V rezimu simulace se zadne mazani neprovadi.
    if ($pouzeSimulace) {
        return $souhrn;
    }

    // Musi existovat alespon jedna zachovana zaloha.
    if (count($retence['zachovat']) === 0) {

        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Neexistuje zadna zaloha urcena k zachovani.';

        return $souhrn;
    }

    // Pri nestandardnim datu zalohy mazani zakazeme.
    if (count($retence['varovani']) !== 0) {

        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Mazani bylo zastaveno kvuli varovani retence.';

        return $souhrn;
    }

    // Overeni pritomnosti nove zalohy.
    $novaZalohaNalezena = false;

    foreach ($retence['zachovat'] as $zaloha) {

        if (
            (string) $zaloha['fileid']
                === (string) $novaZalohaId &&
            in_array(
                'denni_retence',
                $zaloha['duvody'],
                true
            )
        ) {
            $novaZalohaNalezena = true;
            break;
        }
    }

    if (!$novaZalohaNalezena) {

        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Nova zaloha nebyla nalezena mezi aktualnimi zachovanymi zalohami.';

        return $souhrn;
    }

    // Dodatecna ochrana zachovavanych identifikatoru.
    $chraneneIdentifikatory = array();

    foreach ($retence['zachovat'] as $zaloha) {

        $chraneneIdentifikatory[
            (string) $zaloha['fileid']
        ] = true;
    }

    // Kontrola celeho planu pred prvnim mazanim.
    foreach ($retence['odstranit'] as $zaloha) {

        $fileId = (string) $zaloha['fileid'];

        if (
            isset($chraneneIdentifikatory[$fileId]) ||
            $fileId === (string) $novaZalohaId
        ) {
            $souhrn['ok'] = false;

            $souhrn['error'] =
                'Plan mazani obsahuje chranenou zalohu.';

            return $souhrn;
        }
    }

    // Skutecne odstraneni vybranych zaloh.
    foreach ($retence['odstranit'] as $zaloha) {

        $vysledek = smazSouborPcloud(
            $zaloha['fileid']
        );

        $vysledek['fileid'] = $zaloha['fileid'];
        $vysledek['nazev'] = $zaloha['nazev'];

        if ($vysledek['ok']) {

            $souhrn['odstraneno']++;

        } else {

            $souhrn['ok'] = false;
            $souhrn['chyb']++;
        }

        $souhrn['vysledky'][] = $vysledek;
    }

    return $souhrn;
}


