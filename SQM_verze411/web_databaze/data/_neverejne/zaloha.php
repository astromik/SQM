<?php

require_once __DIR__ . '/zaloha_log.php';
require_once __DIR__ . '/zaloha_databaze.php';
require_once __DIR__ . '/zaloha_csv.php';
require_once __DIR__ . '/zaloha_foto.php';


/**
 * Zapise povinny zaznam do logu.
 *
 * Pri chybe zapisu vyvola vyjimku.
 */
function zapisPovinnyLogZalohovani(
    $uroven,
    $kategorie,
    $zprava
) {
    if (
        !zapisLogZalohovani(
            $uroven,
            $kategorie,
            $zprava
        )
    ) {
        throw new RuntimeException(
            'Zapis do logu zalohovani selhal.'
        );
    }
}


/**
 * Provede vsechny faze zalohovani databaze.
 *
 * Funkce musi byt volana po ziskani
 * spolecneho zamku a priprave logu.
 */
function provedZalohovaniDatabaze()
{
    $zacatek = microtime(true);

    $souhrn = array(
        'ok' => true,
        'uklid' => null,
        'cekajici' => null,
        'nova_zaloha' => null,
        'retence' => null
    );

    zapisPovinnyLogZalohovani(
        'INFO',
        'DB',
        'Zahajeni zalohovani databaze.'
    );


    // ========================================
    // 1. UKLID NEDOKONCENYCH ZALOH
    // ========================================

    zapisPovinnyLogZalohovani(
        'INFO',
        'DB',
        'Zahajeni uklidu nedokoncenych zaloh.'
    );

    try {

        $uklid = uklidNedokonceneZalohyDatabaze();

    } catch (Throwable $e) {

        $uklid = array(
            'ok' => false,
            'error' => 'Neocekavana chyba pri uklidu.'
        );
    }

    $souhrn['uklid'] = $uklid;

    if (!$uklid['ok']) {
        $souhrn['ok'] = false;
    }

    zapisPovinnyLogZalohovani(
        $uklid['ok'] ? 'INFO' : 'ERROR',
        'DB',
        'Uklid: nalezeno='
            . ($uklid['nalezeno'] ?? 0)
            . ', odstraneno='
            . ($uklid['odstraneno'] ?? 0)
            . ', chyb='
            . ($uklid['chyb'] ?? 0)
    );

    if (isset($uklid['error'])) {

        zapisPovinnyLogZalohovani(
            'ERROR',
            'DB',
            $uklid['error']
        );
    }

    foreach ($uklid['vysledky'] ?? array() as $polozka) {

        zapisPovinnyLogZalohovani(
            $polozka['ok'] ? 'INFO' : 'ERROR',
            'DB',
            'Uklid souboru: '
                . $polozka['nazev']
                . (
                    $polozka['ok']
                    ? ' - odstranen.'
                    : ' - odstraneni selhalo.'
                )
        );
    }


    // ========================================
    // 2. ODESLANI CEKAJICICH ZALOH
    // ========================================

    zapisPovinnyLogZalohovani(
        'INFO',
        'DB',
        'Zahajeni odesilani cekajicich zaloh.'
    );

    try {

        $cekajici = odesliCekajiciZalohyDatabaze();

    } catch (Throwable $e) {

        $cekajici = array(
            'ok' => false,
            'error' => 'Neocekavana chyba pri odesilani cekajicich zaloh.'
        );
    }

    $souhrn['cekajici'] = $cekajici;

    if (!$cekajici['ok']) {
        $souhrn['ok'] = false;
    }

    zapisPovinnyLogZalohovani(
        $cekajici['ok'] ? 'INFO' : 'ERROR',
        'DB',
        'Cekajici zalohy: nalezeno='
            . ($cekajici['nalezeno'] ?? 0)
            . ', nahrano='
            . ($cekajici['nahrano'] ?? 0)
            . ', jiz existovalo='
            . ($cekajici['jiz_existovalo'] ?? 0)
            . ', dokonceno pending='
            . ($cekajici['dokonceno_pending'] ?? 0)
            . ', mistnich odstraneno='
            . ($cekajici['odstraneno'] ?? 0)
            . ', chyb='
            . ($cekajici['chyb'] ?? 0)
    );

    if (isset($cekajici['error'])) {

        zapisPovinnyLogZalohovani(
            'ERROR',
            'DB',
            $cekajici['error']
        );
    }

    foreach ($cekajici['vysledky'] ?? array() as $polozka) {

        $nazev = $polozka['nazev']
            ?? basename($polozka['mistni_soubor'] ?? '')
            ?: 'neznamy soubor';

        zapisPovinnyLogZalohovani(
            $polozka['ok'] ? 'INFO' : 'ERROR',
            'DB',
            'Cekajici zaloha: '
                . $nazev
                . ' - '
                . (
                    $polozka['ok']
                    ? 'zpracovana.'
                    : ($polozka['error'] ?? 'Zpracovani selhalo.')
                )
        );

        if (isset($polozka['warning'])) {

            zapisPovinnyLogZalohovani(
                'WARNING',
                'DB',
                $polozka['warning']
            );
        }
    }


    // ========================================
    // 3. VYTVORENI NOVE DATABAZOVE ZALOHY
    // ========================================

    zapisPovinnyLogZalohovani(
        'INFO',
        'DB',
        'Zahajeni vytvareni nove zalohy.'
    );

    try {

        $novaZaloha = zalohujDatabazi();

    } catch (Throwable $e) {

        $novaZaloha = array(
            'ok' => false,
            'faze' => 'neocekavana_chyba',
            'error' => 'Neocekavana chyba pri vytvareni nove zalohy.'
        );
    }

    $souhrn['nova_zaloha'] = $novaZaloha;

    if ($novaZaloha['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'DB',
            'Nova zaloha byla nahrana a overena.'
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'DB',
            'Soubor: ' . $novaZaloha['nazev']
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'DB',
            'File ID: ' . $novaZaloha['fileid']
                . ', velikost exportu: '
                . $novaZaloha['velikost_exportu']
                . ' B, velikost zalohy: '
                . $novaZaloha['velikost'] . ' B'
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'DB',
            'SHA1: ' . $novaZaloha['sha1']
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'DB',
            'Doba vytvareni zalohy: '
                . number_format($novaZaloha['doba'], 3)
                . ' s'
        );

    } else {

        $souhrn['ok'] = false;

        zapisPovinnyLogZalohovani(
            'ERROR',
            'DB',
            'Nova zaloha selhala. Faze: '
                . ($novaZaloha['faze'] ?? 'neznama')
                . '. Chyba: '
                . ($novaZaloha['error'] ?? 'Neznama chyba.')
        );

        if (isset($novaZaloha['mistni_soubor'])) {

            zapisPovinnyLogZalohovani(
                'WARNING',
                'DB',
                'Zachovany mistni soubor: '
                    . basename($novaZaloha['mistni_soubor'])
            );
        }
    }

    if (isset($novaZaloha['warning'])) {

        zapisPovinnyLogZalohovani(
            'WARNING',
            'DB',
            $novaZaloha['warning']
        );
    }


    // ========================================
    // 4. RETENCE DATABAZOVYCH ZALOH
    // ========================================

    if ($novaZaloha['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'DB',
            'Zahajeni retence databazovych zaloh.'
        );

        try {

            $retence = promazStareZalohyDatabaze(
                false,
                $novaZaloha['fileid']
            );

        } catch (Throwable $e) {

            $retence = array(
                'ok' => false,
                'error' => 'Neocekavana chyba pri retenci.'
            );
        }

        $souhrn['retence'] = $retence;

        if (!$retence['ok']) {
            $souhrn['ok'] = false;
        }

        zapisPovinnyLogZalohovani(
            $retence['ok'] ? 'INFO' : 'ERROR',
            'DB',
            'Retence: zachovano='
                . ($retence['zachovano'] ?? 0)
                . ', planovano='
                . ($retence['planovano'] ?? 0)
                . ', odstraneno='
                . ($retence['odstraneno'] ?? 0)
                . ', ignorovano='
                . ($retence['ignorovano'] ?? 0)
                . ', chyb='
                . ($retence['chyb'] ?? 0)
        );

        if (isset($retence['error'])) {

            zapisPovinnyLogZalohovani(
                'ERROR',
                'DB',
                $retence['error']
            );
        }

        foreach ($retence['varovani'] ?? array() as $varovani) {

            zapisPovinnyLogZalohovani(
                'WARNING',
                'DB',
                $varovani
            );
        }

        foreach ($retence['vysledky'] ?? array() as $polozka) {

            zapisPovinnyLogZalohovani(
                $polozka['ok'] ? 'INFO' : 'ERROR',
                'DB',
                'Retence: '
                    . $polozka['nazev']
                    . ' - '
                    . (
                        $polozka['ok']
                        ? 'odstranen.'
                        : ($polozka['error'] ?? 'Mazani selhalo.')
                    )
            );
        }

    } else {

        zapisPovinnyLogZalohovani(
            'WARNING',
            'DB',
            'Retence vynechana - nova zaloha nebyla uspesne dokoncena.'
        );
    }


    // ========================================
    // 5. SOUHRN ZALOHOVANI DATABAZE
    // ========================================

    $souhrn['doba'] = microtime(true) - $zacatek;

    zapisPovinnyLogZalohovani(
        $souhrn['ok'] ? 'INFO' : 'ERROR',
        'DB',
        'Zalohovani databaze '
            . (
                $souhrn['ok']
                ? 'dokonceno bez chyby.'
                : 'dokonceno s chybami.'
            )
            . ' Doba: '
            . number_format($souhrn['doba'], 3)
            . ' s'
    );

    return $souhrn;
}


/**
 * Zapise vysledek dokonceni CSV archivu do logu.
 */
function zapisVysledekArchivuCsv($vysledek)
{
    $nazev = $vysledek['nazev'] ?? 'neznamy';

    if (
        isset($vysledek['pcloud']) &&
        $vysledek['pcloud']['ok']
    ) {

        $pcloud = $vysledek['pcloud'];

        zapisPovinnyLogZalohovani(
            'INFO',
            'CSV',
            'Overen archiv: ' . $nazev
            . ', operace: ' . $pcloud['operace']
            . ', fileid: ' . $pcloud['fileid']
            . ', velikost: ' . $pcloud['velikost']
            . ' B, SHA1: ' . $pcloud['sha1']
        );
    }


    if (isset($vysledek['odstraneni_csv'])) {

        $mazani = $vysledek['odstraneni_csv'];

        if (isset($mazani['odstraneno'])) {

            zapisPovinnyLogZalohovani(
                $mazani['ok'] ? 'INFO' : 'ERROR',
                'CSV',
                'Odstranovani CSV: '
                . 'odstraneno=' . $mazani['odstraneno']
                . ', jiz odstraneno='
                . $mazani['jiz_odstraneno']
                . ', zmeneno=' . $mazani['zmeneno']
                . ', chyb=' . $mazani['chyb']
            );
        }

        foreach (
            ($mazani['vysledky'] ?? array())
            as $polozka
        ) {

            if (!$polozka['ok']) {

                zapisPovinnyLogZalohovani(
                    'ERROR',
                    'CSV',
                    $polozka['nazev'] . ': '
                    . ($polozka['error']
                        ?? 'Chyba odstranovani.')
                );

            } elseif (
                $polozka['stav'] === 'zmeneno'
            ) {

                zapisPovinnyLogZalohovani(
                    'WARNING',
                    'CSV',
                    'Zmeneny CSV zachovan: '
                    . $polozka['nazev']
                );
            }
        }
    }


    if ($vysledek['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'CSV',
            'Archivace dokoncena: ' . $nazev
        );

    } else {

        zapisPovinnyLogZalohovani(
            'ERROR',
            'CSV',
            'Archiv: ' . $nazev
            . ', faze: '
            . ($vysledek['faze'] ?? 'neznamy')
            . ', chyba: '
            . ($vysledek['error'] ?? 'Neznama chyba.')
        );

        if (isset($vysledek['mistni_soubor'])) {

            zapisPovinnyLogZalohovani(
                'INFO',
                'CSV',
                'Mistni archiv ponechan: '
                . basename($vysledek['mistni_soubor'])
            );
        }
    }
}





/**
 * Provede kompletni zalohovani CSV.
 *
 * 1. Uklid nedokoncenych pracovnich souboru.
 * 2. Dokonceni cekajicich archivu.
 * 3. Vytvoreni noveho archivu.
 *
 * Volajici musi drzet spolecny zamek.
 */
function provedZalohovaniCsv()
{
    $zacatek = microtime(true);

    $souhrn = array(
        'ok' => true,
        'uklid' => null,
        'cekajici' => null,
        'novy_archiv' => null
    );

    zapisPovinnyLogZalohovani(
        'INFO',
        'CSV',
        'Zahajeno zalohovani CSV.'
    );


    // FAZE 1 - Uklid pracovnich souboru.
    zapisPovinnyLogZalohovani(
        'INFO',
        'CSV',
        'Zahajen uklid pracovnich souboru.'
    );

    try {

        $uklid = uklidNedokonceneArchivyCsv();

    } catch (Throwable $e) {

        $uklid = array(
            'ok' => false,
            'error' => 'Pri uklidu nastala chyba.'
        );
    }

    $souhrn['uklid'] = $uklid;

    if (!$uklid['ok']) {

        $souhrn['ok'] = false;

        zapisPovinnyLogZalohovani(
            'ERROR',
            'CSV',
            $uklid['error']
                ?? 'Uklid nebyl uspesne dokoncen.'
        );
    }

    if (isset($uklid['nalezeno'])) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'CSV',
            'Uklid: nalezeno=' . $uklid['nalezeno']
            . ', odstraneno=' . $uklid['odstraneno']
            . ', chyb=' . $uklid['chyb']
        );
    }

    foreach (
        ($uklid['vysledky'] ?? array())
        as $polozka
    ) {

        zapisPovinnyLogZalohovani(
            $polozka['ok'] ? 'INFO' : 'ERROR',
            'CSV',
            'Uklid: ' . $polozka['nazev']
            . ' - '
            . (
                $polozka['ok']
                ? 'odstraneno'
                : ($polozka['error'] ?? 'chyba')
            )
        );
    }


    // FAZE 2 - Dokonceni cekajicich archivu.
    // Pri neuspesnem uklidu archivaci nezahajujeme.
    if ($uklid['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'CSV',
            'Kontrola cekajicich archivu.'
        );

        try {

            $cekajici =
                dokonciCekajiciArchivyCsv();

        } catch (Throwable $e) {

            $cekajici = array(
                'ok' => false,
                'error' =>
                    'Chyba zpracovani cekajicich archivu.'
            );
        }

        $souhrn['cekajici'] = $cekajici;

        if (!$cekajici['ok']) {

            $souhrn['ok'] = false;

            zapisPovinnyLogZalohovani(
                'ERROR',
                'CSV',
                $cekajici['error']
                    ?? 'Nektere archivy nebyly dokonceny.'
            );
        }

        if (isset($cekajici['nalezeno'])) {

            zapisPovinnyLogZalohovani(
                'INFO',
                'CSV',
                'Cekajici archivy: nalezeno='
                . $cekajici['nalezeno']
                . ', dokonceno='
                . $cekajici['dokonceno']
                . ', chyb=' . $cekajici['chyb']
            );
        }

        foreach (
            ($cekajici['vysledky'] ?? array())
            as $vysledek
        ) {

            zapisVysledekArchivuCsv($vysledek);
        }

    } else {

        zapisPovinnyLogZalohovani(
            'WARNING',
            'CSV',
            'Cekajici archivy vynechany '
            . '- neuspesny uklid.'
        );
    }


    // FAZE 3 - Vytvoreni noveho archivu.
    // Pouze pokud predchozi faze probehly uspesne.
    if ($souhrn['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'CSV',
            'Zahajeno vytvareni noveho archivu.'
        );

        try {

            $novyArchiv = zalohujCsv();

        } catch (Throwable $e) {

            $novyArchiv = array(
                'ok' => false,
                'error' =>
                    'Chyba vytvareni noveho archivu.'
            );
        }

        $souhrn['novy_archiv'] = $novyArchiv;

        if (!$novyArchiv['ok']) {

            $souhrn['ok'] = false;

            zapisPovinnyLogZalohovani(
                'ERROR',
                'CSV',
                'Faze: '
                . ($novyArchiv['faze'] ?? 'neznamy')
                . ', chyba: '
                . ($novyArchiv['error']
                    ?? 'Neznama chyba.')
            );

            if (isset($novyArchiv['mistni_soubor'])) {

                zapisPovinnyLogZalohovani(
                    'INFO',
                    'CSV',
                    'Mistni archiv ponechan: '
                    . basename(
                        $novyArchiv['mistni_soubor']
                    )
                );
            }

        } elseif ($novyArchiv['prazdno']) {

            zapisPovinnyLogZalohovani(
                'INFO',
                'CSV',
                'Zadne CSV k archivaci.'
            );

        } else {

            zapisPovinnyLogZalohovani(
                'INFO',
                'CSV',
                'Novy archiv: '
                . $novyArchiv['nazev']
                . ', pocet CSV: '
                . $novyArchiv['pocet']
                . ', CSV: '
                . $novyArchiv['velikost_csv']
                . ' B, ZIP: '
                . $novyArchiv['velikost_zip']
                . ' B, ENC: '
                . $novyArchiv['velikost_enc']
                . ' B'
            );
        }

        if (isset($novyArchiv['varovani'])) {

            zapisPovinnyLogZalohovani(
                'WARNING',
                'CSV',
                $novyArchiv['varovani']
            );
        }

        if (isset($novyArchiv['dokonceni'])) {

            zapisVysledekArchivuCsv(
                $novyArchiv['dokonceni']
            );
        }

    } else {

        zapisPovinnyLogZalohovani(
            'WARNING',
            'CSV',
            'Novy archiv nebude vytvoren '
            . '- predchozi faze nebyly uspesne.'
        );
    }


    // Zaverecny souhrn.
    $souhrn['doba'] =
        microtime(true) - $zacatek;

    zapisPovinnyLogZalohovani(
        $souhrn['ok'] ? 'INFO' : 'ERROR',
        'CSV',
        'Zalohovani CSV '
        . (
            $souhrn['ok']
            ? 'uspesne dokonceno.'
            : 'dokonceno s chybami.'
        )
        . ' Doba: '
        . number_format(
            $souhrn['doba'],
            3,
            '.',
            ''
        )
        . ' s'
    );

    return $souhrn;
}


/**
 * Zapise vysledek zalohovani jedne fotografie.
 *
 * Funkce je volana jako callback bezprostredne
 * po zpracovani kazde fotografie.
 */
function zapisVysledekFotografie($vysledek)
{
    $nazev = $vysledek['nazev'] ?? 'neznamy';


    // Zakladni vysledek zalohovani.
    if ($vysledek['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'FOTO',
            'Fotografie: ' . $nazev
            . ', operace: ' . $vysledek['operace']
            . ', velikost: ' . $vysledek['velikost']
            . ' B, SHA1: ' . $vysledek['sha1']
            . ', doba: '
            . number_format($vysledek['doba'], 3)
            . ' s'
        );

    } else {

        zapisPovinnyLogZalohovani(
            'ERROR',
            'FOTO',
            'Fotografie: ' . $nazev
            . ', faze: '
            . ($vysledek['faze'] ?? 'neznama')
            . ', chyba: '
            . ($vysledek['error'] ?? 'Neznama chyba.')
        );
    }


    // Vysledek historicke zalohy.
    if (
        isset($vysledek['historie']) &&
        $vysledek['historie']['ok']
    ) {

        $historie = $vysledek['historie'];

        zapisPovinnyLogZalohovani(
            'INFO',
            'FOTO',
            'Historie: ' . $historie['nazev']
            . ', operace: ' . $historie['operace']
            . ', fileid: ' . $historie['fileid']
        );
    }


    // Vysledek docasne aktualni zalohy.
    if (
        isset($vysledek['pending']) &&
        $vysledek['pending']['ok']
    ) {

        $pending = $vysledek['pending'];

        zapisPovinnyLogZalohovani(
            'INFO',
            'FOTO',
            'Pending: ' . $pending['nazev']
            . ', operace: ' . $pending['operace']
            . ', fileid: ' . $pending['fileid']
        );
    }


    // Vysledek vytvoreni nebo nahrazeni
    // aktualni fotografie.
    if (
        isset($vysledek['aktualni']) &&
        ($vysledek['aktualni']['ok'] ?? false) &&
        in_array(
            $vysledek['aktualni']['operace'] ?? null,
            array('vytvoreni', 'nahrazeni'),
            true
        )
    ) {

        $aktualni = $vysledek['aktualni'];

        zapisPovinnyLogZalohovani(
            'INFO',
            'FOTO',
            'Aktualni zaloha: ' . $aktualni['nazev']
            . ', operace: ' . $aktualni['operace']
            . ', fileid: ' . $aktualni['fileid']
            . ', nahrazene fileid: '
            . ($aktualni['nahrazene_fileid'] ?? '-')
        );
    }


    // Diagnostika neocekavane vyjimky.
    if (isset($vysledek['vyjimka'])) {

        $vyjimka = $vysledek['vyjimka'];

        zapisPovinnyLogZalohovani(
            'ERROR',
            'FOTO',
            'Vyjimka: '
            . ($vyjimka['typ'] ?? 'neznama')
            . ', soubor: '
            . basename($vyjimka['soubor'] ?? '')
            . ', radek: '
            . ($vyjimka['radek'] ?? 0)
        );
    }


    // Evidence vsech varovani.
    foreach (
        $vysledek['varovani'] ?? array()
        as $varovani
    ) {

        zapisPovinnyLogZalohovani(
            'WARNING',
            'FOTO',
            $nazev . ': ' . $varovani
        );
    }
}

/**
 * Provede kompletni zalohovani fotografii stanovist.
 *
 * 1. Uklid zapomenutych pracovnich kopii.
 * 2. Hromadne zalohovani fotografii.
 * 3. Prubezne logovani a zaverecny souhrn.
 *
 * Volajici musi drzet spolecny zamek.
 */
function provedZalohovaniFotografii()
{
    $zacatek = microtime(true);

    $souhrn = array(
        'ok' => true,
        'uklid' => null,
        'fotografie' => null
    );

    zapisPovinnyLogZalohovani(
        'INFO',
        'FOTO',
        'Zahajeno zalohovani fotografii stanovist.'
    );


    // ========================================
    // 1. UKLID PRACOVNICH KOPII
    // ========================================

    zapisPovinnyLogZalohovani(
        'INFO',
        'FOTO',
        'Zahajen uklid pracovnich kopii.'
    );

    try {

        $uklid = uklidPracovniKopieFotografii();

    } catch (Throwable $e) {

        $uklid = array(
            'ok' => false,
            'error' =>
                'Neocekavana chyba pri uklidu.',
            'vyjimka' => array(
                'typ' => get_class($e),
                'soubor' => basename($e->getFile()),
                'radek' => $e->getLine()
            )
        );
    }

    $souhrn['uklid'] = $uklid;

    if (!$uklid['ok']) {

        $souhrn['ok'] = false;
    }

    zapisPovinnyLogZalohovani(
        $uklid['ok'] ? 'INFO' : 'ERROR',
        'FOTO',
        'Uklid: nalezeno='
            . ($uklid['nalezeno'] ?? 0)
            . ', odstraneno='
            . ($uklid['odstraneno'] ?? 0)
            . ', chyb='
            . ($uklid['chyb'] ?? 0)
    );

    if (isset($uklid['error'])) {

        zapisPovinnyLogZalohovani(
            'ERROR',
            'FOTO',
            $uklid['error']
        );
    }

    if (isset($uklid['vyjimka'])) {

        $vyjimka = $uklid['vyjimka'];

        zapisPovinnyLogZalohovani(
            'ERROR',
            'FOTO',
            'Vyjimka: ' . $vyjimka['typ']
            . ', soubor: ' . $vyjimka['soubor']
            . ', radek: ' . $vyjimka['radek']
        );
    }

    foreach (
        $uklid['vysledky'] ?? array()
        as $polozka
    ) {

        zapisPovinnyLogZalohovani(
            $polozka['ok'] ? 'INFO' : 'ERROR',
            'FOTO',
            'Uklid: ' . $polozka['nazev']
            . ' - '
            . (
                $polozka['ok']
                ? 'odstraneno.'
                : ($polozka['error'] ?? 'Chyba.')
            )
        );
    }


    // ========================================
    // 2. HROMADNE ZALOHOVANI FOTOGRAFII
    // ========================================

    if ($uklid['ok']) {

        zapisPovinnyLogZalohovani(
            'INFO',
            'FOTO',
            'Zahajeno hromadne zalohovani fotografii.'
        );


        // Vysledky jednotlivych fotografii
        // jsou zapisovany do logu prubezne.
        $fotografie = zalohujFotografie(
            'zapisVysledekFotografie'
        );

        $souhrn['fotografie'] = $fotografie;

        if (!$fotografie['ok']) {

            $souhrn['ok'] = false;
        }


        // Pripadna chyba nacteni celeho adresare.
        if (isset($fotografie['error'])) {

            zapisPovinnyLogZalohovani(
                'ERROR',
                'FOTO',
                $fotografie['error']
            );
        }


        // Chyby jednotlivych souboru pri nacitani.
        foreach (
            $fotografie['chyby_nacteni'] ?? array()
            as $polozka
        ) {

            zapisPovinnyLogZalohovani(
                'ERROR',
                'FOTO',
                'Nacteni fotografie: '
                . ($polozka['nazev'] ?? 'neznamy')
                . ', chyba: '
                . ($polozka['error'] ?? 'Neznama chyba.')
            );
        }


        // Souhrnne statistiky.
        zapisPovinnyLogZalohovani(
            $fotografie['ok'] ? 'INFO' : 'ERROR',
            'FOTO',
            'Fotografie: nalezeno='
                . $fotografie['nalezeno']
                . ', zpracovano='
                . $fotografie['zpracovano']
                . ', uspesne='
                . $fotografie['uspesne']
                . ', vytvoreno='
                . $fotografie['vytvoreno']
                . ', nahrazeno='
                . $fotografie['nahrazeno']
                . ', beze zmeny='
                . $fotografie['beze_zmeny']
                . ', chyb='
                . $fotografie['chyb']
                . ', varovani='
                . $fotografie['pocet_varovani']
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'FOTO',
            'Celkova velikost zpracovanych fotografii: '
                . $fotografie['velikost_celkem']
                . ' B'
        );

    } else {

        zapisPovinnyLogZalohovani(
            'WARNING',
            'FOTO',
            'Zalohovani fotografii vynechano '
                . '- neuspesny uklid.'
        );
    }


    // ========================================
    // 3. ZAVERECNY SOUHRN
    // ========================================

    $souhrn['doba'] =
        microtime(true) - $zacatek;

    zapisPovinnyLogZalohovani(
        $souhrn['ok'] ? 'INFO' : 'ERROR',
        'FOTO',
        'Zalohovani fotografii '
        . (
            $souhrn['ok']
            ? 'dokonceno bez chyby.'
            : 'dokonceno s chybami.'
        )
        . ' Doba: '
        . number_format(
            $souhrn['doba'],
            3,
            '.',
            ''
        )
        . ' s'
    );

    return $souhrn;
}



/**
 * Hlavni ridici funkce zalohovani.
 *
 * Zajistuje spolecny zamek, logovani
 * a spusteni jednotlivych kategorii.
 */
function spustZalohovani()
{
    $zacatek = microtime(true);

    set_time_limit(0);
    ini_set('memory_limit', '512M');
    ignore_user_abort(true);

    $konfigurace = require __DIR__
        . '/zaloha_config.php';

    $souhrn = array(
        'ok' => false,
        'databaze' => null,
        'csv' => null,
        'stanoviste' => null
    );


    // ========================================
    // 1. ZISKANI SPOLECNEHO ZAMKU
    // ========================================

    $cestaZamku = $konfigurace['lock_soubor'];

    if (
        is_link($cestaZamku) ||
        (
            file_exists($cestaZamku) &&
            !is_file($cestaZamku)
        )
    ) {
        $souhrn['error'] = 'Neplatny soubor zamku.';
        return $souhrn;
    }

    $puvodniUmask = umask(0077);

    try {

        $lock = @fopen($cestaZamku, 'c');

    } finally {

        umask($puvodniUmask);
    }

    if ($lock === false) {

        $souhrn['error'] = 'Nelze otevrit soubor zamku.';
        return $souhrn;
    }

    if (!flock($lock, LOCK_EX | LOCK_NB)) {

        fclose($lock);

        $souhrn['error'] =
            'Jiny zalohovaci proces je aktivni nebo nelze ziskat zamek.';

        return $souhrn;
    }


    // ========================================
    // 2. HLAVNI ZALOHOVACI PROCES
    // ========================================

    $logPripraven = false;

    try {

        if (!@chmod($cestaZamku, 0600)) {

            throw new RuntimeException(
                'Nelze nastavit prava souboru zamku.'
            );
        }

        if (!pripravLogZalohovani()) {

            throw new RuntimeException(
                'Nelze pripravit log zalohovani.'
            );
        }

        $logPripraven = true;

        $behId = bin2hex(random_bytes(8));

        $souhrn['beh_id'] = $behId;

        zapisPovinnyLogZalohovani(
            'INFO',
            'SYSTEM',
            '========================================'
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'SYSTEM',
            'Zahajeni zalohovani. Beh ID: ' . $behId
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'SYSTEM',
            'Spolecny zamek byl ziskan.'
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'SYSTEM',
            'PHP memory_limit=' . ini_get('memory_limit')
                . ', max_execution_time='
                . ini_get('max_execution_time')
        );


        // Zalohovani databaze.
        $souhrn['databaze'] =
            provedZalohovaniDatabaze();


        // Archivace CSV.
         $souhrn['csv'] = provedZalohovaniCsv();


        // Zalohovani fotografii stanovist.
        $souhrn['stanoviste'] =
            provedZalohovaniFotografii();


        // Celkovy vysledek.
        $souhrn['ok'] =
            $souhrn['databaze']['ok'] &&
            $souhrn['csv']['ok'] &&
            $souhrn['stanoviste']['ok'];
        $souhrn['doba'] = microtime(true) - $zacatek;

        $souhrn['pamet'] =
            memory_get_peak_usage(true);

        zapisPovinnyLogZalohovani(
            $souhrn['ok'] ? 'INFO' : 'ERROR',
            'SYSTEM',
            'Zalohovani '
                . (
                    $souhrn['ok']
                    ? 'dokonceno bez chyby.'
                    : 'dokonceno s chybami.'
                )
                . ' Beh ID: ' . $behId
        );

        zapisPovinnyLogZalohovani(
            'INFO',
            'SYSTEM',
            'Doba behu: '
                . number_format($souhrn['doba'], 3)
                . ' s, maximalni pamet: '
                . number_format(
                    $souhrn['pamet'] / 1048576,
                    2
                )
                . ' MiB'
        );

    } catch (Throwable $e) {

        $souhrn['ok'] = false;

        $souhrn['error'] =
            'Zalohovaci proces byl predcasne ukoncen.';


        // Bezpecne diagnosticke udaje.
        $souhrn['vyjimka'] = array(
            'typ' => get_class($e),
            'soubor' => basename($e->getFile()),
            'radek' => $e->getLine()
        );


        // Sestaveni diagnosticke zpravy.
        $diagnostika =
            $souhrn['error']
            . ' Beh ID: '
            . ($souhrn['beh_id'] ?? 'nepridelen')
            . ', vyjimka: '
            . $souhrn['vyjimka']['typ']
            . ', soubor: '
            . $souhrn['vyjimka']['soubor']
            . ', radek: '
            . $souhrn['vyjimka']['radek']
            . '.';


        // Pokus o zapis do zalohovaciho logu.
        if ($logPripraven) {

            try {

                $zapsano = zapisLogZalohovani(
                    'ERROR',
                    'SYSTEM',
                    $diagnostika
                );

            } catch (Throwable $chybaLogu) {

                $zapsano = false;
            }

            if (!$zapsano) {

                $souhrn['warning'] =
                    'Chybu nelze zaznamenat do logu.';
            }

        } else {

            $souhrn['warning'] =
                'Log zalohovani nebyl pripraven.';
        }


        // Zalozni zaznam do systemoveho PHP logu.
        error_log('SQM: ' . $diagnostika);

    } finally {

        flock($lock, LOCK_UN);
        fclose($lock);
    }

    $souhrn['doba'] = microtime(true) - $zacatek;

    return $souhrn;
}