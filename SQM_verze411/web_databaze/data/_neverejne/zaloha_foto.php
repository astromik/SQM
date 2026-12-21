<?php

require_once __DIR__ . '/pcloud.php';


/**
 * Nacte seznam zdrojovych fotografii stanovist.
 *
 * Prijima pouze soubory ve formatu:
 * cislo_foto.jpg
 *
 * Neprovadi zadne zmeny souboru.
 */
function nactiFotografieProZalohovani()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresar = $konfigurace['stanoviste_adresar'];

    if (
        is_link($adresar) ||
        !is_dir($adresar) ||
        !is_readable($adresar)
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Zdrojovy adresar fotografii neni dostupny.'
        );
    }

    $polozky = @scandir($adresar);

    if ($polozky === false) {

        return array(
            'ok' => false,
            'error' =>
                'Nelze nacist obsah adresare fotografii.'
        );
    }

    $soubory = array();

    $chyby = array();

    foreach ($polozky as $nazev) {

        // Kontrola nazvu fotografie.
        if (
            !preg_match(
                '/\A([1-9][0-9]*)_foto\.jpg\z/',
                $nazev,
                $shoda
            )
        ) {
            continue;
        }

        $cesta = $adresar . '/' . $nazev;

        clearstatcache(true, $cesta);

        // Ignorovani odkazu a podadresaru.
        if (
            is_link($cesta) ||
            !is_file($cesta)
        ) {
            continue;
        }

        // Kontrola citelnosti fotografie.
        if (!is_readable($cesta)) {

            $chyby[] = array(
                'nazev' => $nazev,
                'error' =>
                    'Zdrojovou fotografii nelze cist.'
            );

            continue;
        }

        $soubory[] = array(
            'nazev' => $nazev,
            'skupina' => $shoda[1],
            'cesta' => $cesta
        );
    }

    return array(
        'ok' => count($chyby) === 0,
        'pocet' => count($soubory),
        'chyb' => count($chyby),
        'soubory' => $soubory,
        'chyby' => $chyby
    );
}





/**
 * Vytvori nemennou pracovni kopii fotografie.
 *
 * Zdrojovy soubor otevre pouze jednou.
 * Vypocita SHA1 z dokoncene pracovni kopie.
 *
 * Pri uspechu ponecha pracovni kopii na disku.
 * Pri chybe ji odstrani.
 */
function vytvorPracovniKopiiFotografie($nazev)
{
    if (
        !is_string($nazev) ||
        !preg_match(
            '/\A[1-9][0-9]*_foto\.jpg\z/',
            $nazev
        )
    ) {
        return array(
            'ok' => false,
            'error' => 'Neplatny nazev fotografie.'
        );
    }

    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $zdrojovyAdresar =
        $konfigurace['stanoviste_adresar'];

    $docasnyAdresar =
        $konfigurace['docasny_adresar'];

    $zdroj = $zdrojovyAdresar . '/' . $nazev;

    if (
        is_link($zdroj) ||
        !is_file($zdroj) ||
        !is_readable($zdroj)
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Zdrojova fotografie neni dostupna.'
        );
    }

    if (
        is_link($docasnyAdresar) ||
        !is_dir($docasnyAdresar) ||
        !is_writable($docasnyAdresar)
    ) {
        return array(
            'ok' => false,
            'error' =>
                'Docasny adresar neni dostupny.'
        );
    }

    $vstup = null;
    $vystup = null;

    $pracovniCesta = null;

    $vytvoreno = false;
    $uspech = false;

    $puvodniUmask = umask(0077);

    try {

        // Otevreni konkretni verze fotografie.
        $vstup = @fopen($zdroj, 'rb');

        if ($vstup === false) {

            throw new RuntimeException(
                'Nelze otevrit zdrojovou fotografii.'
            );
        }

        // Velikost zjistime z otevreneho souboru,
        // nikoliv z jeho nazvu na disku.
        $stat = fstat($vstup);

        if (
            $stat === false ||
            $stat['size'] <= 0 ||
            ($stat['mode'] & 0170000) !== 0100000
        ) {
            throw new RuntimeException(
                'Neplatny zdrojovy soubor fotografie.'
            );
        }

        $velikost = $stat['size'];

        // Vytvoreni jedinecne pracovni kopie.
        $pracovniCesta = $docasnyAdresar
            . '/foto_pracovni_'
            . bin2hex(random_bytes(16))
            . '.jpg';

        $vystup = @fopen($pracovniCesta, 'xb');

        if ($vystup === false) {

            throw new RuntimeException(
                'Nelze vytvorit pracovni kopii.'
            );
        }

        $vytvoreno = true;

        if (!@chmod($pracovniCesta, 0600)) {

            throw new RuntimeException(
                'Nelze nastavit prava pracovni kopie.'
            );
        }

        // Kopirovani bez nacitani celeho
        // souboru do pameti.
        $zkopirovano = stream_copy_to_stream(
            $vstup,
            $vystup
        );

        if ($zkopirovano !== $velikost) {

            throw new RuntimeException(
                'Fotografie nebyla zkopirovana cela.'
            );
        }

        if (!fflush($vystup)) {

            throw new RuntimeException(
                'Nelze dokoncit zapis pracovni kopie.'
            );
        }

        $uzavreno = fclose($vystup);

        $vystup = null;

        if (!$uzavreno) {

            throw new RuntimeException(
                'Nelze uzavrit pracovni kopii.'
            );
        }

        fclose($vstup);

        $vstup = null;

        // Kontrola skutecne velikosti kopie.
        clearstatcache(true, $pracovniCesta);

        if (filesize($pracovniCesta) !== $velikost) {

            throw new RuntimeException(
                'Nesouhlasi velikost pracovni kopie.'
            );
        }

        // SHA1 dokoncene pracovni kopie.
        $sha1 = sha1_file($pracovniCesta);

        if ($sha1 === false) {

            throw new RuntimeException(
                'Nelze vypocitat SHA1 fotografie.'
            );
        }

        $uspech = true;

        return array(
            'ok' => true,
            'nazev' => $nazev,
            'cesta' => $pracovniCesta,
            'velikost' => $velikost,
            'sha1' => $sha1
        );

    } catch (RuntimeException $e) {

        return array(
            'ok' => false,
            'error' => $e->getMessage()
        );

    } catch (Throwable $e) {

        return array(
            'ok' => false,
            'error' =>
                'Neocekavana chyba pri kopirovani fotografie.'
        );

    } finally {

        if (is_resource($vstup)) {
            fclose($vstup);
        }

        if (is_resource($vystup)) {
            fclose($vystup);
        }

        if (
            !$uspech &&
            $vytvoreno &&
            !@unlink($pracovniCesta)
        ) {
            error_log(
                'SQM: Nelze odstranit pracovni kopii fotografie.'
            );
        }

        umask($puvodniUmask);
    }
}


/**
 * Odstrani pracovni kopie fotografii,
 * ktere zustaly po prerusenem zalohovani.
 *
 * Funkce musi byt volana po ziskani
 * spolecneho zamku zalohovani.
 */
function uklidPracovniKopieFotografii()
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
            'error' =>
                'Docasny adresar neni dostupny.'
        );
    }

    $polozky = @scandir($adresar);

    if ($polozky === false) {

        return array(
            'ok' => false,
            'error' =>
                'Nelze nacist docasny adresar.'
        );
    }

    $souhrn = array(
        'ok' => true,
        'nalezeno' => 0,
        'odstraneno' => 0,
        'chyb' => 0,
        'vysledky' => array()
    );

    foreach ($polozky as $nazev) {

        // Pouze pracovni kopie fotografii.
        if (
            !preg_match(
                '/\Afoto_pracovni_[0-9a-f]{32}\.jpg\z/',
                $nazev
            )
        ) {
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

        $souhrn['nalezeno']++;

        if (@unlink($cesta)) {

            $souhrn['odstraneno']++;

            $souhrn['vysledky'][] = array(
                'ok' => true,
                'nazev' => $nazev
            );

        } else {

            $souhrn['ok'] = false;

            $souhrn['chyb']++;

            $souhrn['vysledky'][] = array(
                'ok' => false,
                'nazev' => $nazev,
                'error' =>
                    'Nelze odstranit pracovni kopii.'
            );
        }
    }

    return $souhrn;
}

/**
 * Nacte aktualni a historicke fotografie z pCloud.
 *
 * Rozdeli definitivni a nedokoncene soubory.
 * Historii seradi od nejnovejsi po nejstarsi.
 *
 * Neprovadi zadne zmeny na pCloud.
 */
function nactiFotografiePcloud()
{
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $adresare = array(
        'aktualni' =>
            $konfigurace['pcloud_stanoviste_aktualni_id'],

        'historie' =>
            $konfigurace['pcloud_stanoviste_historie_id']
    );

    $casovePasmo = new DateTimeZone(
        $konfigurace['casove_pasmo']
    );

    $souhrn = array(
        'ok' => true,
        'aktualni' => array(),
        'aktualni_pending' => array(),
        'historie' => array(),
        'historie_pending' => array(),
        'ignorovano' => array()
    );

    $pouzitaId = array();

    foreach ($adresare as $typ => $folderId) {

        $seznam = nactiSlozkuPcloud($folderId);

        if (!$seznam['ok']) {

            $seznam['adresar'] = $typ;

            return $seznam;
        }

        // Kontrola metadat adresare.
        if (
            ($seznam['metadata']['isfolder'] ?? null)
                !== true ||
            !isset(
                $seznam['metadata']['folderid'],
                $seznam['metadata']['contents']
            ) ||
            (string) $seznam['metadata']['folderid']
                !== (string) $folderId ||
            !is_array(
                $seznam['metadata']['contents']
            )
        ) {
            return array(
                'ok' => false,
                'error' =>
                    'Neplatna metadata adresare fotografii.',
                'adresar' => $typ
            );
        }

        $pouziteNazvy = array();

        foreach (
            $seznam['metadata']['contents']
            as $polozka
        ) {

            if (
                !isset($polozka['name']) ||
                !is_string($polozka['name'])
            ) {
                return array(
                    'ok' => false,
                    'error' =>
                        'Neplatny nazev polozky pCloud.',
                    'adresar' => $typ
                );
            }

            $nazev = $polozka['name'];

            $datum = null;

            // Rozpoznani aktualni fotografie.
            if ($typ === 'aktualni') {

                $odpovida = preg_match(
                    '/\A([1-9][0-9]*)_foto\.jpg(\.pending)?\z/',
                    $nazev,
                    $shoda
                );

                if ($odpovida) {

                    $puvodniNazev =
                        $shoda[1] . '_foto.jpg';

                    $pending = !empty($shoda[2]);
                }

            } else {

                // Rozpoznani historicke fotografie.
                $odpovida = preg_match(
                    '/\A([1-9][0-9]*)_foto-(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.jpg(\.pending)?\z/',
                    $nazev,
                    $shoda
                );

                if ($odpovida) {

                    $puvodniNazev =
                        $shoda[1] . '_foto.jpg';

                    $pending = !empty($shoda[3]);

                    $datum = $shoda[2];
                }
            }

            // Ignorovani nesouvisejicich polozek.
            if (!$odpovida) {

                $souhrn['ignorovano'][] = array(
                    'adresar' => $typ,
                    'nazev' => $nazev,
                    'duvod' => 'Neodpovidajici nazev.'
                );

                continue;
            }

            // Kontrola platnosti historickeho data.
            if ($datum !== null) {

                $cas = DateTimeImmutable::createFromFormat(
                    '!Y-m-d_H-i-s',
                    $datum,
                    $casovePasmo
                );

                if (
                    $cas === false ||
                    $cas->format('Y-m-d_H-i-s')
                        !== $datum
                ) {
                    return array(
                        'ok' => false,
                        'error' =>
                            'Neplatne datum historicke fotografie.',
                        'nazev' => $nazev
                    );
                }
            }

            // Kontrola metadat fotografie.
            if (
                ($polozka['isfolder'] ?? null)
                    !== false ||
                !isset(
                    $polozka['fileid'],
                    $polozka['size'],
                    $polozka['parentfolderid']
                ) ||
                !preg_match(
                    '/\A[1-9][0-9]*\z/',
                    (string) $polozka['fileid']
                ) ||
                !preg_match(
                    '/\A[1-9][0-9]*\z/',
                    (string) $polozka['size']
                ) ||
                (string) $polozka['parentfolderid']
                    !== (string) $folderId
            ) {
                return array(
                    'ok' => false,
                    'error' =>
                        'Neplatna metadata fotografie.',
                    'adresar' => $typ,
                    'nazev' => $nazev
                );
            }

            // Ochrana proti duplicitnim nazvum a ID.
            $klicNazvu = strtolower($nazev);

            $klicId = 'f' . $polozka['fileid'];

            if (
                isset($pouziteNazvy[$klicNazvu]) ||
                isset($pouzitaId[$klicId])
            ) {
                return array(
                    'ok' => false,
                    'error' =>
                        'Duplicitni nazev nebo ID fotografie.',
                    'adresar' => $typ,
                    'nazev' => $nazev
                );
            }

            $pouziteNazvy[$klicNazvu] = true;

            $pouzitaId[$klicId] = true;

            // Zjednodusena metadata fotografie.
            $fotografie = array(
                'nazev' => $nazev,
                'puvodni_nazev' => $puvodniNazev,
                'skupina' => $shoda[1],
                'fileid' => $polozka['fileid'],
                'folderid' => $folderId,
                'velikost' => $polozka['size']
            );

            if ($datum !== null) {

                $fotografie['datum'] = $datum;
            }

            $kategorie = $typ;

            if ($pending) {

                $kategorie .= '_pending';
            }

            // Aktualni fotografie je pouze jedna.
            if ($typ === 'aktualni') {

                $souhrn[$kategorie][$puvodniNazev] =
                    $fotografie;

            } else {

                // Historickych fotografii muze byt vice.
                $souhrn[$kategorie][$puvodniNazev][] =
                    $fotografie;
            }
        }
    }

    // Serazeni historickych fotografii.
    foreach (
        array('historie', 'historie_pending')
        as $kategorie
    ) {

        foreach (
            $souhrn[$kategorie]
            as $nazev => $fotografie
        ) {

            usort(
                $fotografie,
                function ($a, $b) {

                    return strcmp(
                        $b['datum'],
                        $a['datum']
                    );
                }
            );

            $souhrn[$kategorie][$nazev] =
                $fotografie;
        }
    }

    return $souhrn;
}

/**
 * Porovna pracovni kopii fotografie
 * se vzdalenou fotografii na pCloud.
 *
 * Mozne vysledky:
 *
 * shodne   - obsah fotografii je shodny
 * rozdilne - obsah fotografii se lisi
 * chyba    - porovnani nelze provest
 */
function porovnejFotografiiPcloud(
    $pracovni,
    $vzdalena
) {
    // Kontrola udaju pracovni kopie.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset(
            $pracovni['cesta'],
            $pracovni['velikost'],
            $pracovni['sha1']
        ) ||
        !is_string($pracovni['cesta']) ||
        !is_int($pracovni['velikost']) ||
        $pracovni['velikost'] <= 0 ||
        !is_string($pracovni['sha1']) ||
        !preg_match(
            '/\A[0-9a-f]{40}\z/',
            $pracovni['sha1']
        ) ||
        is_link($pracovni['cesta']) ||
        !is_file($pracovni['cesta']) ||
        !is_readable($pracovni['cesta'])
    ) {
        return array(
            'ok' => false,
            'stav' => 'chyba',
            'error' => 'Neplatna pracovni kopie fotografie.'
        );
    }

    // Kontrola udaju vzdalene fotografie.
    if (
        !is_array($vzdalena) ||
        !isset(
            $vzdalena['fileid'],
            $vzdalena['velikost']
        ) ||
        (
            !is_int($vzdalena['fileid']) &&
            !is_string($vzdalena['fileid'])
        ) ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $vzdalena['fileid']
        ) ||
        (
            !is_int($vzdalena['velikost']) &&
            !is_string($vzdalena['velikost'])
        ) ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $vzdalena['velikost']
        )
    ) {
        return array(
            'ok' => false,
            'stav' => 'chyba',
            'error' => 'Neplatna metadata vzdalene fotografie.'
        );
    }

    // Kontrola velikosti pracovni kopie.
    clearstatcache(true, $pracovni['cesta']);

    if (
        filesize($pracovni['cesta']) !==
            $pracovni['velikost']
    ) {
        return array(
            'ok' => false,
            'stav' => 'chyba',
            'error' => 'Zmenila se velikost pracovni kopie.'
        );
    }

    // Rozdilna velikost znamena rozdilny obsah.
    if (
        (string) $pracovni['velikost'] !==
        (string) $vzdalena['velikost']
    ) {
        return array(
            'ok' => true,
            'stav' => 'rozdilne',
            'duvod' => 'velikost'
        );
    }

    // Pri stejne velikosti porovname SHA1.
    $overeni = overSouborPcloud(
        $pracovni['cesta'],
        $vzdalena['fileid']
    );

    if ($overeni['ok']) {

        if (
            ($overeni['sha1'] ?? null) !==
                $pracovni['sha1']
        ) {
            return array(
                'ok' => false,
                'stav' => 'chyba',
                'error' =>
                    'Zmenil se SHA1 pracovni kopie.'
            );
        }

        return array(
            'ok' => true,
            'stav' => 'shodne',
            'sha1' => $overeni['sha1']
        );
    }

    // Rozpoznani skutecneho rozdilu SHA1.
    if (
        isset(
            $overeni['lokalni_sha1'],
            $overeni['vzdaleny_sha1']
        ) &&
        $overeni['lokalni_sha1'] ===
            $pracovni['sha1'] &&
        is_string($overeni['vzdaleny_sha1']) &&
        preg_match(
            '/\A[0-9a-f]{40}\z/',
            $overeni['vzdaleny_sha1']
        ) &&
        $overeni['lokalni_sha1'] !==
            $overeni['vzdaleny_sha1']
    ) {
        return array(
            'ok' => true,
            'stav' => 'rozdilne',
            'duvod' => 'sha1',
            'lokalni_sha1' =>
                $overeni['lokalni_sha1'],
            'vzdaleny_sha1' =>
                $overeni['vzdaleny_sha1']
        );
    }

    // Ostatni vysledky znamenaji chybu porovnani.
    $overeni['ok'] = false;

    $overeni['stav'] = 'chyba';

    return $overeni;
}

/**
 * Vytvori novou historickou zalohu fotografie.
 *
 * Pracovni kopii neodstranuje.
 * Aktualni fotografii na pCloud nemeni.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function vytvorHistorickouZalohuFotografie(
    $pracovni
) {
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $folderId =
        $konfigurace['pcloud_stanoviste_historie_id'];

    // Kontrola pracovni kopie.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset(
            $pracovni['nazev'],
            $pracovni['cesta'],
            $pracovni['velikost'],
            $pracovni['sha1']
        ) ||
        !is_string($pracovni['nazev']) ||
        !preg_match(
            '/\A([1-9][0-9]*)_foto\.jpg\z/',
            $pracovni['nazev'],
            $shoda
        ) ||
        !is_string($pracovni['cesta']) ||
        is_link($pracovni['cesta']) ||
        !is_file($pracovni['cesta']) ||
        !is_readable($pracovni['cesta']) ||
        !is_int($pracovni['velikost']) ||
        $pracovni['velikost'] <= 0 ||
        !is_string($pracovni['sha1']) ||
        !preg_match(
            '/\A[0-9a-f]{40}\z/',
            $pracovni['sha1']
        )
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' => 'Neplatna pracovni kopie fotografie.'
        );
    }

    $skupina = $shoda[1];

    clearstatcache(true, $pracovni['cesta']);

    if (
        filesize($pracovni['cesta']) !==
            $pracovni['velikost'] ||
        sha1_file($pracovni['cesta']) !==
            $pracovni['sha1']
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' => 'Obsah pracovni kopie se zmenil.'
        );
    }


    // Sestaveni historickeho nazvu.
    $cas = new DateTimeImmutable(
        'now',
        new DateTimeZone(
            $konfigurace['casove_pasmo']
        )
    );

    $datum = $cas->format('Y-m-d_H-i-s');

    $nazev = $skupina
        . '_foto-'
        . $datum
        . '.jpg';

    $docasnyNazev = $nazev . '.pending';


    // Kontrola obsazenosti nazvu.
    $seznam = nactiSlozkuPcloud($folderId);

    if (!$seznam['ok']) {

        $seznam['faze'] = 'seznam';

        return $seznam;
    }

    if (
        ($seznam['metadata']['isfolder'] ?? null)
            !== true ||
        !isset(
            $seznam['metadata']['folderid'],
            $seznam['metadata']['contents']
        ) ||
        (string) $seznam['metadata']['folderid']
            !== (string) $folderId ||
        !is_array(
            $seznam['metadata']['contents']
        )
    ) {
        return array(
            'ok' => false,
            'faze' => 'seznam',
            'error' => 'Neplatna metadata historie.'
        );
    }

    foreach (
        $seznam['metadata']['contents']
        as $polozka
    ) {

        if (
            !isset($polozka['name']) ||
            !is_string($polozka['name'])
        ) {
            return array(
                'ok' => false,
                'faze' => 'seznam',
                'error' => 'Neplatny nazev polozky historie.'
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
                'faze' => 'nazev',
                'nazev' => $nazev,
                'error' => 'Historicky nazev je jiz obsazen.'
            );
        }
    }


    // Nahrani fotografie pod docasnym nazvem.
    $nahrani = nahrajSouborNaPcloud(
        $pracovni['cesta'],
        $folderId,
        $docasnyNazev
    );

    if (!$nahrani['ok']) {

        $nahrani['faze'] = 'nahrani';

        $nahrani['nazev'] = $docasnyNazev;

        return $nahrani;
    }

    $metadata = $nahrani['metadata'];

    // Kontrola metadat nahraneho souboru.
    if (
        ($metadata['isfolder'] ?? null) !== false ||
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['size'],
            $metadata['parentfolderid']
        ) ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $metadata['fileid']
        ) ||
        $metadata['name'] !== $docasnyNazev ||
        (string) $metadata['size'] !==
            (string) $pracovni['velikost'] ||
        (string) $metadata['parentfolderid'] !==
            (string) $folderId
    ) {
        return array(
            'ok' => false,
            'faze' => 'metadata',
            'error' => 'Neocekavana metadata nahrane fotografie.',
            'nazev' => $docasnyNazev
        );
    }

    $fileId = $metadata['fileid'];


    // Overeni obsahu nahrane fotografie.
    $overeni = overSouborPcloud(
        $pracovni['cesta'],
        $fileId
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni';

        $overeni['nazev'] = $docasnyNazev;

        $overeni['fileid'] = $fileId;

        return $overeni;
    }

    if (
        ($overeni['sha1'] ?? null) !==
            $pracovni['sha1']
    ) {
        return array(
            'ok' => false,
            'faze' => 'overeni',
            'error' => 'Neocekavany SHA1 fotografie.',
            'nazev' => $docasnyNazev,
            'fileid' => $fileId
        );
    }


    // Prejmenovani overene fotografie.
    $prejmenovani = prejmenujSouborPcloud(
        $fileId,
        $folderId,
        $nazev
    );

    if (!$prejmenovani['ok']) {

        $prejmenovani['faze'] = 'prejmenovani';

        $prejmenovani['nazev'] = $docasnyNazev;

        $prejmenovani['fileid'] = $fileId;

        return $prejmenovani;
    }


    // Vysledek uspesne historicke zalohy.
    return array(
        'ok' => true,
        'nazev' => $nazev,
        'puvodni_nazev' => $pracovni['nazev'],
        'skupina' => $skupina,
        'datum' => $datum,
        'fileid' => $fileId,
        'folderid' => $folderId,
        'velikost' => $pracovni['velikost'],
        'sha1' => $pracovni['sha1']
    );
}



/**
 * Dokonci drive nahranou historickou fotografii.
 *
 * Pri rozdilnem obsahu ponecha pending soubor
 * beze zmeny.
 *
 * Pracovni kopii neodstranuje.
 * Aktualni fotografii nemeni.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function dokonciHistorickouZalohuFotografie(
    $pracovni,
    $pending
) {
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $folderId =
        $konfigurace['pcloud_stanoviste_historie_id'];


    // Kontrola vstupnich udaju.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset($pracovni['nazev']) ||
        !is_string($pracovni['nazev']) ||
        !is_array($pending) ||
        !isset(
            $pending['nazev'],
            $pending['puvodni_nazev'],
            $pending['skupina'],
            $pending['datum'],
            $pending['fileid'],
            $pending['folderid'],
            $pending['velikost']
        ) ||
        !is_string($pending['nazev']) ||
        !preg_match(
            '/\A([1-9][0-9]*)_foto-(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.jpg\.pending\z/',
            $pending['nazev'],
            $shoda
        ) ||
        $pending['puvodni_nazev'] !==
            $pracovni['nazev'] ||
        $pracovni['nazev'] !==
            $shoda[1] . '_foto.jpg' ||
        $pending['skupina'] !== $shoda[1] ||
        $pending['datum'] !== $shoda[2] ||
        (string) $pending['folderid'] !==
            (string) $folderId
    ) {
        return array(
            'ok' => false,
            'stav' => 'chyba',
            'faze' => 'vstup',
            'error' =>
                'Neplatne udaje historicke pending fotografie.'
        );
    }


    // Kontrola platnosti data.
    $cas = DateTimeImmutable::createFromFormat(
        '!Y-m-d_H-i-s',
        $pending['datum'],
        new DateTimeZone(
            $konfigurace['casove_pasmo']
        )
    );

    if (
        $cas === false ||
        $cas->format('Y-m-d_H-i-s') !==
            $pending['datum']
    ) {
        return array(
            'ok' => false,
            'stav' => 'chyba',
            'faze' => 'vstup',
            'error' =>
                'Neplatne datum pending fotografie.'
        );
    }


    // Porovnani obsahu fotografii.
    $porovnani = porovnejFotografiiPcloud(
        $pracovni,
        $pending
    );

    if (!$porovnani['ok']) {

        $porovnani['faze'] = 'porovnani';

        $porovnani['nazev'] = $pending['nazev'];

        return $porovnani;
    }

    // Rozdilny obsah neni chyba porovnani.
    // Pending soubor ponechame beze zmeny.
    if ($porovnani['stav'] === 'rozdilne') {

        $porovnani['dokonceno'] = false;

        $porovnani['nazev'] = $pending['nazev'];

        $porovnani['fileid'] = $pending['fileid'];

        return $porovnani;
    }

    if ($porovnani['stav'] !== 'shodne') {

        return array(
            'ok' => false,
            'stav' => 'chyba',
            'faze' => 'porovnani',
            'error' =>
                'Neocekavany vysledek porovnani.'
        );
    }


    // Sestaveni definitivniho nazvu.
    $nazev = substr(
        $pending['nazev'],
        0,
        -strlen('.pending')
    );


    // Kontrola skutecneho stavu na pCloud.
    $seznam = nactiSlozkuPcloud($folderId);

    if (!$seznam['ok']) {

        $seznam['stav'] = 'chyba';

        $seznam['faze'] = 'seznam';

        return $seznam;
    }

    if (
        ($seznam['metadata']['isfolder'] ?? null)
            !== true ||
        !isset(
            $seznam['metadata']['folderid'],
            $seznam['metadata']['contents']
        ) ||
        (string) $seznam['metadata']['folderid']
            !== (string) $folderId ||
        !is_array(
            $seznam['metadata']['contents']
        )
    ) {
        return array(
            'ok' => false,
            'stav' => 'chyba',
            'faze' => 'seznam',
            'error' => 'Neplatna metadata historie.'
        );
    }

    $nalezeno = 0;

    foreach (
        $seznam['metadata']['contents']
        as $polozka
    ) {

        if (
            !isset($polozka['name']) ||
            !is_string($polozka['name'])
        ) {
            return array(
                'ok' => false,
                'stav' => 'chyba',
                'faze' => 'seznam',
                'error' => 'Neplatny nazev polozky historie.'
            );
        }

        // Definitivni nazev nesmi byt obsazen.
        if (
            strcasecmp(
                $polozka['name'],
                $nazev
            ) === 0
        ) {
            return array(
                'ok' => false,
                'stav' => 'chyba',
                'faze' => 'nazev',
                'nazev' => $nazev,
                'error' =>
                    'Definitivni historicky nazev je jiz obsazen.'
            );
        }

        // Kontrola existence spravneho pending souboru.
        if (
            strcasecmp(
                $polozka['name'],
                $pending['nazev']
            ) === 0
        ) {

            if (
                $polozka['name'] !==
                    $pending['nazev'] ||
                ($polozka['isfolder'] ?? null)
                    !== false ||
                !isset(
                    $polozka['fileid'],
                    $polozka['size'],
                    $polozka['parentfolderid']
                ) ||
                (string) $polozka['fileid'] !==
                    (string) $pending['fileid'] ||
                (string) $polozka['size'] !==
                    (string) $pracovni['velikost'] ||
                (string) $polozka['parentfolderid'] !==
                    (string) $folderId
            ) {
                return array(
                    'ok' => false,
                    'stav' => 'chyba',
                    'faze' => 'metadata',
                    'error' =>
                        'Metadata pending fotografie se zmenila.'
                );
            }

            $nalezeno++;
        }
    }

    if ($nalezeno !== 1) {

        return array(
            'ok' => false,
            'stav' => 'chyba',
            'faze' => 'seznam',
            'error' =>
                'Pending fotografie nebyla jednoznacne nalezena.'
        );
    }


    // Dokonceni historicke zalohy.
    $prejmenovani = prejmenujSouborPcloud(
        $pending['fileid'],
        $folderId,
        $nazev
    );

    if (!$prejmenovani['ok']) {

        $prejmenovani['stav'] = 'chyba';

        $prejmenovani['faze'] = 'prejmenovani';

        $prejmenovani['nazev'] = $pending['nazev'];

        $prejmenovani['fileid'] = $pending['fileid'];

        return $prejmenovani;
    }


    // Vysledek dokoncene historicke zalohy.
    return array(
        'ok' => true,
        'stav' => 'shodne',
        'dokonceno' => true,
        'nazev' => $nazev,
        'puvodni_nazev' => $pracovni['nazev'],
        'skupina' => $pending['skupina'],
        'datum' => $pending['datum'],
        'fileid' => $pending['fileid'],
        'folderid' => $folderId,
        'velikost' => $pracovni['velikost'],
        'sha1' => $pracovni['sha1']
    );
}



/**
 * Vytvori docasnou aktualni fotografii kopirovanim
 * z overene historicke zalohy primo na pCloud.
 *
 * Existujici aktualni fotografii nemeni.
 * Historickou fotografii nemeni.
 * Pracovni kopii neodstranuje.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function vytvorDocasnouAktualniFotografii(
    $pracovni,
    $historicka
) {
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $historieId =
        $konfigurace['pcloud_stanoviste_historie_id'];

    $aktualniId =
        $konfigurace['pcloud_stanoviste_aktualni_id'];


    // Kontrola vstupnich udaju.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset($pracovni['nazev']) ||
        !is_string($pracovni['nazev']) ||
        !is_array($historicka) ||
        !isset(
            $historicka['nazev'],
            $historicka['puvodni_nazev'],
            $historicka['skupina'],
            $historicka['datum'],
            $historicka['fileid'],
            $historicka['folderid'],
            $historicka['velikost']
        ) ||
        !is_string($historicka['nazev']) ||
        !preg_match(
            '/\A([1-9][0-9]*)_foto-(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.jpg\z/',
            $historicka['nazev'],
            $shoda
        ) ||
        $historicka['puvodni_nazev'] !==
            $pracovni['nazev'] ||
        $pracovni['nazev'] !==
            $shoda[1] . '_foto.jpg' ||
        $historicka['skupina'] !== $shoda[1] ||
        $historicka['datum'] !== $shoda[2] ||
        (string) $historicka['folderid'] !==
            (string) $historieId
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' =>
                'Neplatne udaje historicke fotografie.'
        );
    }


    // Kontrola shody historicke fotografie
    // s mistni pracovni kopii.
    $porovnani = porovnejFotografiiPcloud(
        $pracovni,
        $historicka
    );

    if (!$porovnani['ok']) {

        $porovnani['faze'] = 'overeni_historie';

        return $porovnani;
    }

    if ($porovnani['stav'] !== 'shodne') {

        return array(
            'ok' => false,
            'faze' => 'overeni_historie',
            'error' =>
                'Historicka fotografie nema shodny obsah.'
        );
    }


    // Sestaveni docasneho nazvu.
    $docasnyNazev =
        $pracovni['nazev'] . '.pending';


    // Kontrola ciloveho adresare.
    $seznam = nactiSlozkuPcloud($aktualniId);

    if (!$seznam['ok']) {

        $seznam['faze'] = 'seznam';

        return $seznam;
    }

    if (
        ($seznam['metadata']['isfolder'] ?? null)
            !== true ||
        !isset(
            $seznam['metadata']['folderid'],
            $seznam['metadata']['contents']
        ) ||
        (string) $seznam['metadata']['folderid']
            !== (string) $aktualniId ||
        !is_array(
            $seznam['metadata']['contents']
        )
    ) {
        return array(
            'ok' => false,
            'faze' => 'seznam',
            'error' =>
                'Neplatna metadata aktualniho adresare.'
        );
    }

    foreach (
        $seznam['metadata']['contents']
        as $polozka
    ) {

        if (
            !isset($polozka['name']) ||
            !is_string($polozka['name'])
        ) {
            return array(
                'ok' => false,
                'faze' => 'seznam',
                'error' =>
                    'Neplatny nazev polozky adresare.'
            );
        }

        if (
            strcasecmp(
                $polozka['name'],
                $docasnyNazev
            ) === 0
        ) {
            return array(
                'ok' => false,
                'faze' => 'nazev',
                'nazev' => $docasnyNazev,
                'error' =>
                    'Docasny aktualni nazev je jiz obsazen.'
            );
        }
    }


    // Interni kopirovani na pCloud.
    $kopirovani = kopirujSouborPcloud(
        $historicka['fileid'],
        $aktualniId,
        $docasnyNazev
    );

    if (!$kopirovani['ok']) {

        $kopirovani['faze'] = 'kopirovani';

        $kopirovani['nazev'] = $docasnyNazev;

        return $kopirovani;
    }

    $metadata = $kopirovani['metadata'];


    // Kontrola metadat nove kopie.
    if (
        ($metadata['isfolder'] ?? null) !== false ||
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['size'],
            $metadata['parentfolderid']
        ) ||
        !preg_match(
            '/\A[1-9][0-9]*\z/',
            (string) $metadata['fileid']
        ) ||
        (string) $metadata['fileid'] ===
            (string) $historicka['fileid'] ||
        $metadata['name'] !== $docasnyNazev ||
        (string) $metadata['size'] !==
            (string) $pracovni['velikost'] ||
        (string) $metadata['parentfolderid'] !==
            (string) $aktualniId
    ) {
        return array(
            'ok' => false,
            'faze' => 'metadata',
            'nazev' => $docasnyNazev,
            'error' =>
                'Neocekavana metadata aktualni kopie.'
        );
    }

    $fileId = $metadata['fileid'];


    // Overeni obsahu nove aktualni kopie.
    $overeni = overSouborPcloud(
        $pracovni['cesta'],
        $fileId
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni_kopie';

        $overeni['nazev'] = $docasnyNazev;

        $overeni['fileid'] = $fileId;

        return $overeni;
    }

    if (
        ($overeni['sha1'] ?? null) !==
            $pracovni['sha1']
    ) {
        return array(
            'ok' => false,
            'faze' => 'overeni_kopie',
            'nazev' => $docasnyNazev,
            'fileid' => $fileId,
            'error' =>
                'Neocekavany SHA1 aktualni kopie.'
        );
    }


    // Vysledek uspesneho kopirovani.
    return array(
        'ok' => true,
        'nazev' => $docasnyNazev,
        'puvodni_nazev' => $pracovni['nazev'],
        'skupina' => $historicka['skupina'],
        'fileid' => $fileId,
        'folderid' => $aktualniId,
        'velikost' => $pracovni['velikost'],
        'sha1' => $pracovni['sha1'],
        'historicke_fileid' =>
            $historicka['fileid']
    );
}


/**
 * Dokonci aktualni zalohu fotografie.
 *
 * Pokud aktualni fotografie neexistuje,
 * prejmenuje docasnou fotografii.
 *
 * Pokud aktualni fotografie existuje,
 * nahradi ji overenou docasnou fotografii.
 *
 * Historickou fotografii nemeni.
 * Pracovni kopii neodstranuje.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function dokonciAktualniZalohuFotografie(
    $pracovni,
    $historicka,
    $pending
) {
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $historieId =
        $konfigurace['pcloud_stanoviste_historie_id'];

    $aktualniId =
        $konfigurace['pcloud_stanoviste_aktualni_id'];


    // Kontrola zakladnich vstupnich udaju.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset($pracovni['nazev']) ||
        !is_string($pracovni['nazev']) ||
        !preg_match(
            '/\A([1-9][0-9]*)_foto\.jpg\z/',
            $pracovni['nazev'],
            $shoda
        ) ||
        !is_array($historicka) ||
        !is_array($pending)
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' => 'Neplatne vstupni udaje fotografie.'
        );
    }

    $nazev = $pracovni['nazev'];

    $skupina = $shoda[1];

    $docasnyNazev = $nazev . '.pending';


    // Kontrola metadat historicke fotografie.
    if (
        !isset(
            $historicka['nazev'],
            $historicka['puvodni_nazev'],
            $historicka['skupina'],
            $historicka['datum'],
            $historicka['fileid'],
            $historicka['folderid'],
            $historicka['velikost']
        ) ||
        !is_string($historicka['datum']) ||
        !preg_match(
            '/\A\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\z/',
            $historicka['datum']
        ) ||
        $historicka['nazev'] !==
            $skupina . '_foto-'
            . $historicka['datum'] . '.jpg' ||
        $historicka['puvodni_nazev'] !== $nazev ||
        $historicka['skupina'] !== $skupina ||
        (string) $historicka['folderid'] !==
            (string) $historieId
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' => 'Neplatne udaje historicke fotografie.'
        );
    }


    // Kontrola metadat docasne aktualni fotografie.
    if (
        !isset(
            $pending['nazev'],
            $pending['puvodni_nazev'],
            $pending['skupina'],
            $pending['fileid'],
            $pending['folderid'],
            $pending['velikost']
        ) ||
        $pending['nazev'] !== $docasnyNazev ||
        $pending['puvodni_nazev'] !== $nazev ||
        $pending['skupina'] !== $skupina ||
        (string) $pending['folderid'] !==
            (string) $aktualniId ||
        (string) $pending['fileid'] ===
            (string) $historicka['fileid']
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' => 'Neplatne udaje docasne aktualni fotografie.'
        );
    }


    // Nacteni skutecneho stavu vzdalenych adresaru.
    $seznam = nactiFotografiePcloud();

    if (!$seznam['ok']) {

        $seznam['faze'] = 'seznam';

        return $seznam;
    }


    // Overeni existence definitivni historicke zalohy.
    $nalezenaHistorie = null;

    foreach (
        $seznam['historie'][$nazev] ?? array()
        as $polozka
    ) {

        if (
            $polozka['nazev'] ===
                $historicka['nazev'] &&
            (string) $polozka['fileid'] ===
                (string) $historicka['fileid'] &&
            (string) $polozka['velikost'] ===
                (string) $historicka['velikost']
        ) {
            $nalezenaHistorie = $polozka;

            break;
        }
    }

    if ($nalezenaHistorie === null) {

        return array(
            'ok' => false,
            'faze' => 'seznam',
            'error' => 'Historicka fotografie nebyla nalezena.'
        );
    }


    // Overeni existence docasne aktualni fotografie.
    $nalezenyPending =
        $seznam['aktualni_pending'][$nazev] ?? null;

    if (
        $nalezenyPending === null ||
        $nalezenyPending['nazev'] !== $docasnyNazev ||
        (string) $nalezenyPending['fileid'] !==
            (string) $pending['fileid'] ||
        (string) $nalezenyPending['velikost'] !==
            (string) $pending['velikost']
    ) {
        return array(
            'ok' => false,
            'faze' => 'seznam',
            'error' => 'Docasna aktualni fotografie nebyla nalezena.'
        );
    }


    // Overeni obsahu historicke fotografie.
    $overeni = porovnejFotografiiPcloud(
        $pracovni,
        $nalezenaHistorie
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni_historie';

        return $overeni;
    }

    if ($overeni['stav'] !== 'shodne') {

        return array(
            'ok' => false,
            'faze' => 'overeni_historie',
            'error' => 'Historicka fotografie nema shodny obsah.'
        );
    }


    // Overeni obsahu docasne aktualni fotografie.
    $overeni = porovnejFotografiiPcloud(
        $pracovni,
        $nalezenyPending
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni_pending';

        return $overeni;
    }

    if ($overeni['stav'] !== 'shodne') {

        return array(
            'ok' => false,
            'faze' => 'overeni_pending',
            'error' => 'Docasna aktualni fotografie nema shodny obsah.'
        );
    }


    // Zjisteni existence puvodni aktualni fotografie.
    $aktualni =
        $seznam['aktualni'][$nazev] ?? null;

    $nahrazeneId = null;


    if ($aktualni === null) {

        // Prvni aktualni zaloha fotografie.
        $operace = 'vytvoreni';

        $prejmenovani = prejmenujSouborPcloud(
            $pending['fileid'],
            $aktualniId,
            $nazev
        );

    } else {

        // Nahrazeni existujici aktualni fotografie.
        $operace = 'nahrazeni';

        $nahrazeneId = $aktualni['fileid'];

        $prejmenovani = nahradSouborPcloud(
            $pending['fileid'],
            $aktualniId,
            $nazev,
            $nahrazeneId
        );
    }


    if (!$prejmenovani['ok']) {

        $prejmenovani['faze'] = 'prejmenovani';

        $prejmenovani['operace'] = $operace;

        $prejmenovani['nazev'] = $nazev;

        $prejmenovani['fileid'] = $pending['fileid'];

        return $prejmenovani;
    }


    // Kontrola metadat definitivni fotografie.
    $metadata = $prejmenovani['metadata'] ?? array();

    if (
        ($metadata['isfolder'] ?? null) !== false ||
        !isset(
            $metadata['fileid'],
            $metadata['name'],
            $metadata['size'],
            $metadata['parentfolderid']
        ) ||
        (string) $metadata['fileid'] !==
            (string) $pending['fileid'] ||
        $metadata['name'] !== $nazev ||
        (string) $metadata['size'] !==
            (string) $pracovni['velikost'] ||
        (string) $metadata['parentfolderid'] !==
            (string) $aktualniId
    ) {
        return array(
            'ok' => false,
            'faze' => 'metadata',
            'operace' => $operace,
            'nazev' => $nazev,
            'fileid' => $pending['fileid'],
            'error' => 'Neocekavana metadata definitivni fotografie.'
        );
    }


    // Zaverecne overeni obsahu definitivni fotografie.
    $overeni = overSouborPcloud(
        $pracovni['cesta'],
        $pending['fileid']
    );

    if (!$overeni['ok']) {

        $overeni['faze'] = 'overeni_vysledku';

        $overeni['operace'] = $operace;

        $overeni['nazev'] = $nazev;

        $overeni['fileid'] = $pending['fileid'];

        return $overeni;
    }

    if (
        ($overeni['sha1'] ?? null) !==
            $pracovni['sha1']
    ) {
        return array(
            'ok' => false,
            'faze' => 'overeni_vysledku',
            'operace' => $operace,
            'nazev' => $nazev,
            'fileid' => $pending['fileid'],
            'error' => 'Neocekavany SHA1 definitivni fotografie.'
        );
    }


    // Vysledek dokoncene aktualni zalohy.
    return array(
        'ok' => true,
        'operace' => $operace,
        'nazev' => $nazev,
        'puvodni_nazev' => $nazev,
        'skupina' => $skupina,
        'fileid' => $pending['fileid'],
        'folderid' => $aktualniId,
        'velikost' => $pracovni['velikost'],
        'sha1' => $pracovni['sha1'],
        'historicke_fileid' =>
            $historicka['fileid'],
        'nahrazene_fileid' => $nahrazeneId
    );
}


/**
 * Zajisti existenci historicke zalohy odpovidajici
 * mistni pracovni kopii fotografie.
 *
 * Vyuzije nejnovější dokoncenou historii,
 * dokonci vhodny pending soubor nebo vytvori
 * novou historickou zalohu.
 *
 * Zadnou historickou fotografii neodstranuje.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function zajistiHistorickouZalohuFotografie(
    $pracovni,
    $seznam
) {
    // Kontrola vstupnich udaju.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset($pracovni['nazev']) ||
        !is_string($pracovni['nazev']) ||
        !preg_match(
            '/\A[1-9][0-9]*_foto\.jpg\z/',
            $pracovni['nazev']
        ) ||
        !is_array($seznam) ||
        ($seznam['ok'] ?? false) !== true ||
        !isset(
            $seznam['historie'],
            $seznam['historie_pending']
        ) ||
        !is_array($seznam['historie']) ||
        !is_array($seznam['historie_pending'])
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' => 'Neplatne vstupni udaje historie.'
        );
    }

    $nazev = $pracovni['nazev'];

    $historie =
        $seznam['historie'][$nazev] ?? array();

    $pending =
        $seznam['historie_pending'][$nazev] ?? array();

    $nejnovejsi = $historie[0] ?? null;

    $varovani = array();


    // Kontrola nejnovější dokoncene historie.
    if ($nejnovejsi !== null) {

        $porovnani = porovnejFotografiiPcloud(
            $pracovni,
            $nejnovejsi
        );

        if (!$porovnani['ok']) {

            $porovnani['faze'] =
                'porovnani_historie';

            return $porovnani;
        }

        if ($porovnani['stav'] === 'shodne') {

            $nejnovejsi['ok'] = true;

            $nejnovejsi['sha1'] =
                $pracovni['sha1'];

            $nejnovejsi['operace'] =
                'existujici_historie';

            foreach ($pending as $polozka) {

                $varovani[] =
                    'Ponechana nedokoncena historie: '
                    . $polozka['nazev'];
            }

            $nejnovejsi['varovani'] = $varovani;

            return $nejnovejsi;
        }

        if ($porovnani['stav'] !== 'rozdilne') {

            return array(
                'ok' => false,
                'faze' => 'porovnani_historie',
                'error' =>
                    'Neocekavany vysledek porovnani historie.'
            );
        }
    }


    // Hledani vhodne nedokoncene historie.
    // Seznam pending souboru je serazen
    // od nejnovějšího po nejstarsi.
    foreach ($pending as $polozka) {

        // Starsi nebo stejne stara pending verze
        // nesmi nahradit novejsi historii.
        if (
            $nejnovejsi !== null &&
            strcmp(
                $polozka['datum'],
                $nejnovejsi['datum']
            ) <= 0
        ) {
            $varovani[] =
                'Ponechana starsi nedokoncena historie: '
                . $polozka['nazev'];

            continue;
        }

        $vysledek =
            dokonciHistorickouZalohuFotografie(
                $pracovni,
                $polozka
            );

        if (!$vysledek['ok']) {

            $vysledek['varovani'] = $varovani;

            return $vysledek;
        }

        if (
            $vysledek['stav'] === 'shodne' &&
            $vysledek['dokonceno'] === true
        ) {
            $vysledek['operace'] =
                'dokonceni_historie';

            // Ostatni pending soubory ponechame.
            foreach ($pending as $ostatni) {

                if (
                    (string) $ostatni['fileid'] !==
                    (string) $vysledek['fileid']
                ) {
                    $zprava =
                        'Ponechana nedokoncena historie: '
                        . $ostatni['nazev'];

                    if (!in_array(
                        $zprava,
                        $varovani,
                        true
                    )) {
                        $varovani[] = $zprava;
                    }
                }
            }

            $vysledek['varovani'] = $varovani;

            return $vysledek;
        }

        if (
            $vysledek['stav'] === 'rozdilne' &&
            $vysledek['dokonceno'] === false
        ) {
            $varovani[] =
                'Ponechana nedokoncena historie '
                . 's rozdilnym obsahem: '
                . $polozka['nazev'];

            // Novejsi pending verze ma jiny obsah.
            // Starsi pending verze uz nepouzijeme.
            // Vytvorime novou historickou zalohu.
            break;
        }

        return array(
            'ok' => false,
            'faze' => 'dokonceni_historie',
            'error' =>
                'Neocekavany vysledek dokonceni historie.',
            'varovani' => $varovani
        );
    }


    // Vytvoreni nove historicke zalohy.
    $vysledek =
        vytvorHistorickouZalohuFotografie(
            $pracovni
        );

    if ($vysledek['ok']) {

        $vysledek['operace'] =
            'nova_historie';
    }

    $vysledek['varovani'] = $varovani;

    return $vysledek;
}

/**
 * Zajisti docasnou aktualni fotografii odpovidajici
 * mistni pracovni kopii.
 *
 * Vyuzije existujici pending soubor nebo vytvori
 * novou kopii z overene historicke zalohy.
 *
 * Zastaraly aktualni pending soubor muze odstranit.
 * Definitivni aktualni ani historicke fotografie
 * neodstranuje.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function zajistiDocasnouAktualniFotografii(
    $pracovni,
    $historicka,
    $seznam
) {
    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $aktualniId =
        $konfigurace['pcloud_stanoviste_aktualni_id'];

    $historieId =
        $konfigurace['pcloud_stanoviste_historie_id'];


    // Kontrola vstupnich udaju.
    if (
        !is_array($pracovni) ||
        ($pracovni['ok'] ?? false) !== true ||
        !isset($pracovni['nazev']) ||
        !is_string($pracovni['nazev']) ||
        !preg_match(
            '/\A([1-9][0-9]*)_foto\.jpg\z/',
            $pracovni['nazev'],
            $shoda
        ) ||
        !is_array($historicka) ||
        !isset(
            $historicka['nazev'],
            $historicka['puvodni_nazev'],
            $historicka['skupina'],
            $historicka['datum'],
            $historicka['fileid'],
            $historicka['folderid'],
            $historicka['velikost']
        ) ||
        !is_string($historicka['datum']) ||
        !preg_match(
            '/\A\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2}\z/',
            $historicka['datum']
        ) ||
        $historicka['nazev'] !==
            $shoda[1] . '_foto-'
            . $historicka['datum'] . '.jpg' ||
        $historicka['puvodni_nazev'] !==
            $pracovni['nazev'] ||
        $historicka['skupina'] !== $shoda[1] ||
        (string) $historicka['folderid'] !==
            (string) $historieId ||
        !is_array($seznam) ||
        ($seznam['ok'] ?? false) !== true ||
        !isset($seznam['aktualni_pending']) ||
        !is_array($seznam['aktualni_pending'])
    ) {
        return array(
            'ok' => false,
            'faze' => 'vstup',
            'error' =>
                'Neplatne vstupni udaje aktualni fotografie.'
        );
    }

    $nazev = $pracovni['nazev'];

    $docasnyNazev = $nazev . '.pending';

    $pending =
        $seznam['aktualni_pending'][$nazev] ?? null;

    $odstraneneId = null;


    // Pokud pending soubor existuje,
    // nejprve zkontrolujeme jeho metadata.
    if ($pending !== null) {

        if (
            !is_array($pending) ||
            !isset(
                $pending['nazev'],
                $pending['puvodni_nazev'],
                $pending['skupina'],
                $pending['fileid'],
                $pending['folderid'],
                $pending['velikost']
            ) ||
            $pending['nazev'] !== $docasnyNazev ||
            $pending['puvodni_nazev'] !== $nazev ||
            $pending['skupina'] !== $shoda[1] ||
            (string) $pending['folderid'] !==
                (string) $aktualniId ||
            (string) $pending['fileid'] ===
                (string) $historicka['fileid']
        ) {
            return array(
                'ok' => false,
                'faze' => 'vstup',
                'error' =>
                    'Neplatna metadata aktualniho pending souboru.'
            );
        }


        // Porovnani existujiciho pending souboru.
        $porovnani = porovnejFotografiiPcloud(
            $pracovni,
            $pending
        );

        if (!$porovnani['ok']) {

            $porovnani['faze'] =
                'porovnani_pending';

            return $porovnani;
        }


        // Existujici pending ma spravny obsah.
        if ($porovnani['stav'] === 'shodne') {

            $pending['ok'] = true;

            $pending['sha1'] =
                $pracovni['sha1'];

            $pending['historicke_fileid'] =
                $historicka['fileid'];

            $pending['operace'] =
                'existujici_pending';

            $pending['odstranene_fileid'] = null;

            return $pending;
        }

        if ($porovnani['stav'] !== 'rozdilne') {

            return array(
                'ok' => false,
                'faze' => 'porovnani_pending',
                'error' =>
                    'Neocekavany vysledek porovnani pending.'
            );
        }


        // Pending obsahuje zastaralou fotografii.
        // Pred odstranenim overime novou historii.
        $novySeznam = nactiFotografiePcloud();

        if (!$novySeznam['ok']) {

            $novySeznam['faze'] =
                'kontrola_pred_smazanim';

            return $novySeznam;
        }

        $nalezenaHistorie = null;

        foreach (
            $novySeznam['historie'][$nazev]
                ?? array()
            as $polozka
        ) {

            if (
                $polozka['nazev'] ===
                    $historicka['nazev'] &&
                (string) $polozka['fileid'] ===
                    (string) $historicka['fileid'] &&
                (string) $polozka['velikost'] ===
                    (string) $historicka['velikost']
            ) {
                $nalezenaHistorie = $polozka;

                break;
            }
        }

        if ($nalezenaHistorie === null) {

            return array(
                'ok' => false,
                'faze' => 'overeni_historie',
                'error' =>
                    'Definitivni historicka zaloha nebyla nalezena.'
            );
        }

        $overeni = porovnejFotografiiPcloud(
            $pracovni,
            $nalezenaHistorie
        );

        if (!$overeni['ok']) {

            $overeni['faze'] =
                'overeni_historie';

            return $overeni;
        }

        if ($overeni['stav'] !== 'shodne') {

            return array(
                'ok' => false,
                'faze' => 'overeni_historie',
                'error' =>
                    'Historicka zaloha nema shodny obsah.'
            );
        }


        // Kontrola identity mazaneho souboru.
        $nalezenyPending =
            $novySeznam['aktualni_pending'][$nazev]
                ?? null;

        if (
            $nalezenyPending === null ||
            $nalezenyPending['nazev'] !==
                $docasnyNazev ||
            (string) $nalezenyPending['fileid'] !==
                (string) $pending['fileid'] ||
            (string) $nalezenyPending['velikost'] !==
                (string) $pending['velikost'] ||
            (string) $nalezenyPending['folderid'] !==
                (string) $aktualniId
        ) {
            return array(
                'ok' => false,
                'faze' => 'kontrola_pred_smazanim',
                'error' =>
                    'Metadata mazaneho pending souboru se zmenila.'
            );
        }


        // Dodatecna ochrana definitivni fotografie.
        $aktualni =
            $novySeznam['aktualni'][$nazev] ?? null;

        if (
            $aktualni !== null &&
            (string) $aktualni['fileid'] ===
                (string) $nalezenyPending['fileid']
        ) {
            return array(
                'ok' => false,
                'faze' => 'kontrola_pred_smazanim',
                'error' =>
                    'Pending a definitivni fotografie maji stejne ID.'
            );
        }


        // Odstraneni zastaraleho pending souboru.
        $smazani = smazSouborPcloud(
            $nalezenyPending['fileid']
        );

        if (!$smazani['ok']) {

            $smazani['faze'] = 'smazani_pending';

            $smazani['nazev'] = $docasnyNazev;

            $smazani['fileid'] =
                $nalezenyPending['fileid'];

            return $smazani;
        }

        $odstraneneId =
            $nalezenyPending['fileid'];
    }


    // Vytvoreni nove docasne aktualni fotografie.
    $vysledek = vytvorDocasnouAktualniFotografii(
        $pracovni,
        $historicka
    );

    $vysledek['odstranene_fileid'] =
        $odstraneneId;

    if ($vysledek['ok']) {

        $vysledek['operace'] =
            $odstraneneId === null
                ? 'novy_pending'
                : 'nahrazeni_pending';
    }

    return $vysledek;
}


/**
 * Provede kompletni zalohovani jedne fotografie.
 *
 * Pri shodnem obsahu aktualni fotografie
 * neprovadi zadne zmeny na pCloudu.
 *
 * Pri zmene zajisti historickou zalohu
 * a nasledne aktualni fotografii.
 *
 * Volajici musi drzet spolecny zamek zalohovani.
 */
function zalohujFotografii($nazev)
{
    $zacatek = microtime(true);

    $pracovni = null;

    $souhrn = array(
        'ok' => false,
        'nazev' => $nazev,
        'operace' => null,
        'velikost' => null,
        'sha1' => null,
        'porovnani' => null,
        'historie' => null,
        'pending' => null,
        'aktualni' => null,
        'pracovni_kopie_odstranena' => null,
        'varovani' => array()
    );


    try {

        do {

            // 1. Vytvoreni mistni pracovni kopie.
            $souhrn['faze'] = 'pracovni_kopie';

            $pracovni =
                vytvorPracovniKopiiFotografie(
                    $nazev
                );

            if (!$pracovni['ok']) {

                $souhrn['error'] =
                    $pracovni['error'];

                break;
            }

            $souhrn['velikost'] =
                $pracovni['velikost'];

            $souhrn['sha1'] =
                $pracovni['sha1'];

            $souhrn['pracovni_kopie_odstranena'] =
                false;


            // 2. Nacteni stavu vzdalenych adresaru.
            $souhrn['faze'] = 'seznam';

            $seznam = nactiFotografiePcloud();

            if (!$seznam['ok']) {

                $souhrn['error'] =
                    $seznam['error'];

                $souhrn['podrobnosti'] = $seznam;

                break;
            }

            $aktualni =
                $seznam['aktualni'][$nazev]
                    ?? null;


            // 3. Porovnani aktualni fotografie.
            if ($aktualni !== null) {

                $souhrn['faze'] =
                    'porovnani_aktualni';

                $porovnani =
                    porovnejFotografiiPcloud(
                        $pracovni,
                        $aktualni
                    );

                $souhrn['porovnani'] =
                    $porovnani;

                if (!$porovnani['ok']) {

                    $souhrn['error'] =
                        $porovnani['error'];

                    break;
                }


                // Fotografie se nezmenila.
                if (
                    $porovnani['stav'] === 'shodne'
                ) {

                    $souhrn['ok'] = true;

                    $souhrn['operace'] =
                        'beze_zmeny';

                    $souhrn['aktualni'] =
                        $aktualni;

                    // Pripadne nedokoncene soubory
                    // pouze zaznamename.
                    if (isset(
                        $seznam['aktualni_pending']
                            [$nazev]
                    )) {

                        $souhrn['varovani'][] =
                            'Ponechana nedokoncena '
                            . 'aktualni fotografie: '
                            . $nazev . '.pending';
                    }

                    foreach (
                        $seznam['historie_pending']
                            [$nazev] ?? array()
                        as $polozka
                    ) {

                        $souhrn['varovani'][] =
                            'Ponechana nedokoncena '
                            . 'historie: '
                            . $polozka['nazev'];
                    }

                    break;
                }

                if (
                    $porovnani['stav'] !== 'rozdilne'
                ) {

                    $souhrn['error'] =
                        'Neocekavany vysledek '
                        . 'porovnani fotografie.';

                    break;
                }
            }


            // 4. Zajisteni historicke zalohy.
            $souhrn['faze'] = 'historie';

            $historicka =
                zajistiHistorickouZalohuFotografie(
                    $pracovni,
                    $seznam
                );

            $souhrn['historie'] = $historicka;

            foreach (
                $historicka['varovani'] ?? array()
                as $varovani
            ) {

                $souhrn['varovani'][] = $varovani;
            }

            if (!$historicka['ok']) {

                $souhrn['error'] =
                    $historicka['error'];

                break;
            }


            // 5. Zajisteni docasne aktualni fotografie.
            $souhrn['faze'] = 'pending';

            $pending =
                zajistiDocasnouAktualniFotografii(
                    $pracovni,
                    $historicka,
                    $seznam
                );

            $souhrn['pending'] = $pending;

            if (!$pending['ok']) {

                $souhrn['error'] =
                    $pending['error'];

                break;
            }


            // 6. Dokonceni aktualni fotografie.
            $souhrn['faze'] = 'aktualni';

            $vysledek =
                dokonciAktualniZalohuFotografie(
                    $pracovni,
                    $historicka,
                    $pending
                );

            $souhrn['aktualni'] = $vysledek;

            if (!$vysledek['ok']) {

                $souhrn['error'] =
                    $vysledek['error'];

                break;
            }

            $souhrn['ok'] = true;

            $souhrn['operace'] =
                $vysledek['operace'];

        } while (false);

    } catch (Throwable $e) {

        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Neocekavana chyba zalohovani fotografie.';

        // Technicke udaje bez obsahu vyjimky.
        $souhrn['vyjimka'] = array(
            'typ' => get_class($e),
            'soubor' => basename($e->getFile()),
            'radek' => $e->getLine()
        );

    } finally {

        // 7. Odstraneni vlastni pracovni kopie.
        if (
            is_array($pracovni) &&
            ($pracovni['ok'] ?? false) === true &&
            isset($pracovni['cesta'])
        ) {

            if (@unlink($pracovni['cesta'])) {

                $souhrn[
                    'pracovni_kopie_odstranena'
                ] = true;

            } else {

                $souhrn[
                    'pracovni_kopie_odstranena'
                ] = false;

                $souhrn['varovani'][] =
                    'Nelze odstranit pracovni kopii: '
                    . basename($pracovni['cesta']);
            }
        }
    }


    if ($souhrn['ok']) {

        unset($souhrn['faze']);
    }

    $souhrn['varovani'] = array_values(
        array_unique($souhrn['varovani'])
    );

    $souhrn['doba'] = round(
        microtime(true) - $zacatek,
        3
    );

    return $souhrn;
}

/**
 * Provede zalohovani vsech mistnich fotografii stanovist.
 *
 * Pri chybe jednotlive fotografie pokracuje dalsi.
 * Vzdalene zalohy chybejicich mistnich fotografii
 * neodstranuje.
 *
 * Volajici musi drzet spolecny zalohovaci zamek.
 *
 * Nepovinny callback $zpracujVysledek je volan
 * po dokonceni zpracovani kazde fotografie.
 *
 * Vyjimka callback funkce ukonci dalsi zalohovani
 * a je predana nadrazene funkci.
 */
function zalohujFotografie(
    callable $zpracujVysledek = null
)
{
    $zacatek = microtime(true);

    $souhrn = array(
        'ok' => true,
        'nalezeno' => 0,
        'zpracovano' => 0,
        'uspesne' => 0,
        'vytvoreno' => 0,
        'nahrazeno' => 0,
        'beze_zmeny' => 0,
        'chyb' => 0,
        'pocet_varovani' => 0,
        'velikost_celkem' => 0,
        'vysledky' => array(),
        'chyby_nacteni' => array()
    );


    // 1. Nacteni seznamu mistnich fotografii.
    try {

        $seznam = nactiFotografieProZalohovani();

    } catch (Throwable $e) {

        $seznam = array(
            'ok' => false,
            'error' =>
                'Neocekavana chyba nacitani fotografii.',
            'vyjimka' => array(
                'typ' => get_class($e),
                'soubor' => basename($e->getFile()),
                'radek' => $e->getLine()
            )
        );
    }


    // Pokud seznam nelze vubec nacist,
    // nelze pokracovat v zalohovani.
    if (
        !isset($seznam['soubory']) ||
        !is_array($seznam['soubory'])
    ) {

        $souhrn['ok'] = false;

        $souhrn['faze'] = 'nacteni';

        $souhrn['error'] = $seznam['error']
            ?? 'Nelze nacist seznam fotografii.';

        $souhrn['podrobnosti'] = $seznam;

        $souhrn['doba'] = round(
            microtime(true) - $zacatek,
            3
        );

        return $souhrn;
    }


    // 2. Evidence chyb pri nacitani seznamu.
    $souhrn['chyby_nacteni'] =
        $seznam['chyby'] ?? array();

    $souhrn['chyb'] = count(
        $souhrn['chyby_nacteni']
    );

    $souhrn['nalezeno'] =
        count($seznam['soubory']) +
        $souhrn['chyb'];

    if (
        !$seznam['ok'] ||
        $souhrn['chyb'] > 0
    ) {

        $souhrn['ok'] = false;
    }


    // 3. Postupne zalohovani fotografii.
    foreach ($seznam['soubory'] as $fotografie) {

        $nazev = $fotografie['nazev'];

        $souhrn['zpracovano']++;

        try {

            $vysledek = zalohujFotografii($nazev);

        } catch (Throwable $e) {

            $vysledek = array(
                'ok' => false,
                'nazev' => $nazev,
                'faze' => 'zalohovani',
                'error' =>
                    'Neocekavana chyba zalohovani fotografie.',
                'vyjimka' => array(
                    'typ' => get_class($e),
                    'soubor' => basename($e->getFile()),
                    'radek' => $e->getLine()
                )
            );
        }


        // 4. Evidence uspesnych operaci.
        if (($vysledek['ok'] ?? false) === true) {

            switch ($vysledek['operace'] ?? null) {

                case 'vytvoreni':

                    $souhrn['vytvoreno']++;

                    break;

                case 'nahrazeni':

                    $souhrn['nahrazeno']++;

                    break;

                case 'beze_zmeny':

                    $souhrn['beze_zmeny']++;

                    break;

                default:

                    $vysledek['ok'] = false;

                    $vysledek['faze'] = 'vyhodnoceni';

                    $vysledek['error'] =
                        'Neocekavany typ operace.';
            }
        }


        // 5. Celkove vyhodnoceni fotografie.
        if (($vysledek['ok'] ?? false) === true) {

            $souhrn['uspesne']++;

        } else {

            $souhrn['ok'] = false;

            $souhrn['chyb']++;
        }


        // Evidence velikosti zpracovanych fotografii.
        if (
            isset($vysledek['velikost']) &&
            is_int($vysledek['velikost']) &&
            $vysledek['velikost'] > 0
        ) {

            $souhrn['velikost_celkem'] +=
                $vysledek['velikost'];
        }


        // Evidence varovani.
        if (
            isset($vysledek['varovani']) &&
            is_array($vysledek['varovani'])
        ) {

            $souhrn['pocet_varovani'] +=
                count($vysledek['varovani']);
        }


        // Ulozeni podrobneho vysledku.
        // Ulozeni podrobneho vysledku.
        $souhrn['vysledky'][] = $vysledek;


        // Predani vysledku volajici funkci.
        if ($zpracujVysledek !== null) {

            $zpracujVysledek($vysledek);
        }
    }

    // 6. Celkova doba zalohovani.
    $souhrn['doba'] = round(
        microtime(true) - $zacatek,
        3
    );

    return $souhrn;
}


