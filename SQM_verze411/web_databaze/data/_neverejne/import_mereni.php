<?php

declare(strict_types=1);

/**
 * Import mereni z CSV souboru do databaze SQM_data.
 *
 * Zajistuje:
 * - kontrolu vlastnictvi zarizeni,
 * - kontrolu chronologickeho poradi,
 * - kontrolu duplicit,
 * - prirazeni mericich skupin,
 * - automaticke urceni smeru a vylouceni nestabilnich mereni,
 * - databazovy zapis v transakci.
 *
 * Prirazeni stanovist se provede po uspesnem importu
 * samostatnou existujici funkci.
 */

require_once __DIR__ . '/csv_parser.php';
require_once __DIR__ . '/skupina.php';
require_once __DIR__ . '/smer.php';


/**
 * Ocekavane odmitnuti importu kvuli obsahu CSV.
 *
 * Nejde o technickou chybu serveru.
 */
class ImportCsvOdmitnutException extends RuntimeException
{
}

require_once __DIR__ . '/stanoviste_sprava.php';


const IMPORT_CSV_SLOUPCE = array(
    'polozka',
    'adresa_eeprom',
    'sek_1970',
    'datum',
    'cas',
    'den_v_tydnu',
    'zona',
    'jas_pocet',
    'jas',
    'adresa',
    'cidlo',
    'poznamka',
    'stabilita_mereni',
    'infra',
    'full_spektrum',
    'integrace_ms',
    'citlivost',
    'teplota_raw',
    'teplota_c',
    'vlhkost_raw',
    'vlhkost_proc',
    'tlak',
    'geo_lat',
    'geo_lon',
    'geo_alt',
    'naklon',
    'azimut',
    'elevace_slunce',
    'elevace_mesic',
    'osvetleni_mesice',
    'SQM_id',
    'system',
    'extra1',
    'extra2',
    'extra3',
    'extra4'
);



/**
 * Overi, zda zadane zarizeni patri uzivateli.
 *
 * Aktivace zarizeni se nekontroluje.
 *
 * Vraci true, pokud uzivatel zarizeni vlastni,
 * jinak false.
 */
function vlastniZarizeniProImport(
    mysqli $spojeni,
    int $userId,
    string $sqmId
): bool {

    $sql = '
        SELECT 1
        FROM SQM_zarizeni
        WHERE USER_id = ?
          AND SQM_id = ?
        LIMIT 1
    ';

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit kontrolu vlastnictvi zarizeni.'
        );
    }

    try {
        mysqli_stmt_bind_param(
            $stmt,
            'is',
            $userId,
            $sqmId
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException(
                'Nepodarilo se overit vlastnictvi zarizeni.'
            );
        }

        mysqli_stmt_store_result($stmt);

        return mysqli_stmt_num_rows($stmt) > 0;

    } finally {
        mysqli_stmt_close($stmt);
    }
}




/**
 * Overi, ze vsechna mereni v CSV maji stejne SQM_id.
 *
 * Pri neshode odmitne cely import.
 */
function zkontrolujShodneSqmId(array $zaznamy): void
{
    $prvniSqmId = null;

    foreach ($zaznamy as $zaznam) {

        $sqmId = $zaznam['SQM_id'] ?? null;

        if (
            !is_string($sqmId) ||
            $sqmId === ''
        ) {
            throw new ImportCsvOdmitnutException(
                'Import odmitnut. Nektery zaznam nema platne SQM_id.'
            );
        }

        if ($prvniSqmId === null) {
            $prvniSqmId = $sqmId;
            continue;
        }

        if ($sqmId !== $prvniSqmId) {
            throw new ImportCsvOdmitnutException(
                'Import odmitnut. CSV soubor obsahuje mereni '
                . 'z vice ruznych zarizeni (rozdilna SQM_id). '
                . 'Vsechny zaznamy musi mit stejne SQM_id.'
            );
        }
    }
}




/**
 * Zkontroluje vlastnictvi zarizeni ve vsech zaznamech
 * urcenych k importu.
 *
 * Vraci null, pokud je vse v poradku.
 * Pri chybe vraci pole s udaji problematickeho zaznamu.
 *
 * Predpoklada zaznamy jiz filtrovane podle poznamky.
 */
function zkontrolujVlastnictviImportu(
    mysqli $spojeni,
    int $userId,
    array $zaznamy
): ?array {

    $overenaZarizeni = array();

    foreach ($zaznamy as $zaznam) {

        $sqmId = $zaznam['SQM_id'] ?? null;

        if (!is_string($sqmId) || $sqmId === '') {
            return $zaznam;
        }

        // Stejne zarizeni staci overit pouze jednou.
        if (!isset($overenaZarizeni[$sqmId])) {

            if (!vlastniZarizeniProImport(
                $spojeni,
                $userId,
                $sqmId
            )) {
                return $zaznam;
            }

            $overenaZarizeni[$sqmId] = true;
        }
    }

    return null;
}

/**
 * Zjisti, zda mereni jiz existuje v databazi.
 *
 * Mereni je jednoznacne urceno kombinaci
 * SQM_id a sek_1970.
 *
 * Vraci true, pokud zaznam existuje.
 */
function existujeMereni(
    mysqli $spojeni,
    string $sqmId,
    int $sek1970
): bool {

    $sql = '
        SELECT 1
        FROM SQM_data
        WHERE SQM_id = ?
          AND sek_1970 = ?
        LIMIT 1
    ';

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit kontrolu duplicity.'
        );
    }

    try {

        mysqli_stmt_bind_param(
            $stmt,
            'si',
            $sqmId,
            $sek1970
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException(
                'Nepodarilo se overit duplicitu mereni.'
            );
        }

        mysqli_stmt_store_result($stmt);

        return mysqli_stmt_num_rows($stmt) > 0;

    } finally {
        mysqli_stmt_close($stmt);
    }
}



/**
 * Nacte existujici kombinace SQM_id a sek_1970
 * pro zaznamy urcene k importu.
 *
 * Vraci asociativni pole:
 * $existujici[$sqmId][$sek1970] = true;
 *
 * Dotazy zpracovava po davkach maximalne 500 casu.
 */
function nactiExistujiciMereni(
    mysqli $spojeni,
    array $zaznamy
): array {

    $casyPodleZarizeni = array();

    foreach ($zaznamy as $zaznam) {

        $sqmId = $zaznam['SQM_id'];
        $sek1970 = (int) $zaznam['sek_1970'];

        $casyPodleZarizeni[$sqmId][$sek1970] = true;
    }

    $existujici = array();

    foreach ($casyPodleZarizeni as $sqmId => $casy) {

        $davky = array_chunk(
            array_keys($casy),
            500
        );

        foreach ($davky as $davka) {

            $hodnoty = array_map(
                'intval',
                $davka
            );

            $sql = '
                SELECT sek_1970
                FROM SQM_data
                WHERE SQM_id = ?
                  AND sek_1970 IN (' .
                    implode(',', $hodnoty) .
                ')
            ';

            $stmt = mysqli_prepare($spojeni, $sql);

            if ($stmt === false) {
                throw new RuntimeException(
                    'Nepodarilo se pripravit kontrolu duplicit.'
                );
            }

            try {

                mysqli_stmt_bind_param(
                    $stmt,
                    's',
                    $sqmId
                );

                if (!mysqli_stmt_execute($stmt)) {
                    throw new RuntimeException(
                        'Nepodarilo se nacist existujici mereni.'
                    );
                }

                mysqli_stmt_bind_result(
                    $stmt,
                    $nalezenyCas
                );

                while (mysqli_stmt_fetch($stmt)) {

                    $existujici[$sqmId][
                        (int) $nalezenyCas
                    ] = true;
                }

            } finally {
                mysqli_stmt_close($stmt);
            }
        }
    }

    return $existujici;
}


/**
 * Pripravi SQL prikaz pro vlozeni jednoho mereni.
 *
 * Hodnoty se budou predavat pomoci mysqli_stmt_bind_param().
 *
 * Vraci pripraveny mysqli_stmt.
 */
function pripravInsertMereni(mysqli $spojeni): mysqli_stmt
{
    $sloupce = IMPORT_CSV_SLOUPCE;

    // Doplnime hodnoty, ktere nevznikaji v CSV parseru.
    $sloupce[] = 'USER_id';
    $sloupce[] = 'smer';
    $sloupce[] = 'mereni_skupina';
    $sloupce[] = 'vyloucit';

    // Pro kazdy sloupec vytvorime jeden otaznik.
    $otazniky = array_fill(
        0,
        count($sloupce),
        '?'
    );

    $sql = 'INSERT INTO SQM_data (' .
        implode(', ', $sloupce) .
        ') VALUES (' .
        implode(', ', $otazniky) .
        ')';

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit INSERT mereni: ' .
            mysqli_error($spojeni)
        );
    }

    return $stmt;
}

/**
 * Pripravi hodnoty jednoho mereni pro SQL INSERT.
 *
 * Poradi hodnot odpovida funkci pripravInsertMereni().
 */
function pripravHodnotyMereni(
    array $zaznam,
    int $userId,
    int $mereniSkupina
): array {

    $hodnoty = array();

    // Hodnoty nactene z CSV.
    foreach (IMPORT_CSV_SLOUPCE as $sloupec) {
        $hodnoty[] = $zaznam[$sloupec] ?? null;
    }

    // Vlastnik zaznamu.
    $hodnoty[] = $userId;

    // Smer mereni.
    $smer = '';

    if (
        isset($zaznam['azimut']) &&
        isset($zaznam['naklon'])
    ) {
        $smer = urcitSmer(
            (int) $zaznam['azimut'],
            (float) $zaznam['naklon']
        );
    }

    $hodnoty[] = $smer;

    // Merici skupina.
    $hodnoty[] = $mereniSkupina;

    // Vylouceni nestabilniho mereni.
    $hodnoty[] = (
        ($zaznam['stabilita_mereni'] ?? null) === 'STABIL'
    ) ? null : 1;

    return $hodnoty;
}


/**
 * Vlozi jedno mereni pomoci pripraveneho SQL prikazu.
 *
 * Predpoklada, ze $stmt vznikl volanim
 * pripravInsertMereni().
 *
 * Transakci ridi nadrizena importni funkce.
 */
function vlozMereni(
    mysqli_stmt $stmt,
    array $hodnoty
): void {

    if (count($hodnoty) !== 40) {
        throw new InvalidArgumentException(
            'Nespravny pocet hodnot pro INSERT mereni (' . count($hodnoty) . ').'
        );
    }

    // Typy parametru pro mysqli:
    // i = cele cislo
    // d = desetinne cislo
    // s = retezec
    $typyCsv = array(
        'i', 'i', 'i', 's', 's', 's', 's',
        'i', 'd', 'i', 'i', 's', 's',
        'i', 'i', 'i', 's', 'i', 'd',
        'i', 'd', 'i', 'd', 'd', 'i',
        'd', 'i', 'i', 'i', 'i',
        's', 's', 's', 's', 's', 's'
    );

    // USER_id, smer, mereni_skupina, vyloucit
    $typy = implode('', $typyCsv) . 'isii';
    // Kontrola shody poctu typu a hodnot.
    if (strlen($typy) !== count($hodnoty)) {
        throw new RuntimeException(
            'Nesouhlasi pocet typu parametru a hodnot.'
        );
    }

    // mysqli_stmt_bind_param vyzaduje reference.
    $parametry = array($typy);

    foreach ($hodnoty as $index => &$hodnota) {
        $parametry[] = &$hodnota;
    }
    unset($hodnota);

    if (!call_user_func_array(
        'mysqli_stmt_bind_param',
        array_merge(array($stmt), $parametry)
    )) {
        throw new RuntimeException(
            'Nepodarilo se predat hodnoty mereni.'
        );
    }

    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException(
            'Nepodarilo se vlozit mereni: ' .
            mysqli_stmt_error($stmt)
        );
    }
}


/**
 * Vybere zaznamy, ktere jeste nejsou v databazi.
 *
 * Odstrani take opakovane zaznamy uvnitr
 * samotneho CSV souboru.
 *
 * Vraci pole:
 * - nove: zaznamy urcene k importu
 * - duplicity: pocet preskocenych zaznamu
 */
function vyberNovaMereni(
    array $zaznamy,
    array $existujici
): array {

    $nove = array();
    $duplicity = 0;
    $zpracovane = array();

    foreach ($zaznamy as $zaznam) {

        $sqmId = $zaznam['SQM_id'];
        $sek1970 = (int) $zaznam['sek_1970'];

        if (
            isset($existujici[$sqmId][$sek1970]) ||
            isset($zpracovane[$sqmId][$sek1970])
        ) {
            $duplicity++;
            continue;
        }

        $zpracovane[$sqmId][$sek1970] = true;
        $nove[] = $zaznam;
    }

    return array(
        'nove' => $nove,
        'duplicity' => $duplicity
    );
}



/**
 * Ulozi informace o novych mericich skupinach.
 *
 * Pro kazdou skupinu vytvori jeden zaznam.
 * Vsechny nove skupiny jsou vychozím stavem neverejne.
 *
 * Funkce musi byt volana uvnitr databazove transakce.
 */
function ulozPovoleniNovychSkupin(
    mysqli $spojeni,
    int $userId,
    array $novaMereni,
    array $mericiSkupiny
): void {

    $skupiny = array();

    foreach ($novaMereni as $index => $zaznam) {

        $cisloSkupiny = (int) $mericiSkupiny[$index];
        $sqmId = $zaznam['SQM_id'];
        $cas = (int) $zaznam['sek_1970'];

        if (!isset($skupiny[$cisloSkupiny])) {
            $skupiny[$cisloSkupiny] = array(
                'SQM_id' => $sqmId,
                'cas' => $cas
            );
        }
    }

    $sql = "
        INSERT INTO SQM_povoleni_skupin
            (mereni_skupina, USER_id, SQM_id,
             verejna, cas_prvniho_mereni)
        VALUES (?, ?, ?, 0, TIMESTAMP('1970-01-01 00:00:00') + INTERVAL ? SECOND)
    ";

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit zapis povoleni skupin.'
        );
    }

    try {

        foreach ($skupiny as $cisloSkupiny => $udaje) {

            $sqmId = $udaje['SQM_id'];
            $cas = $udaje['cas'];

            mysqli_stmt_bind_param(
                $stmt,
                'iisi',
                $cisloSkupiny,
                $userId,
                $sqmId,
                $cas
            );

            if (!mysqli_stmt_execute($stmt)) {
                throw new RuntimeException(
                    'Nepodarilo se ulozit povoleni merici skupiny.'
                );
            }
        }

    } finally {
        mysqli_stmt_close($stmt);
    }
}



/**
 * Importuje pripravena mereni do databaze.
 *
 * $zaznamy obsahuji pouze mereni s poznamkami
 * tl_OK, tl_UP, tl_DN, nebo auto.
 *
 * Vraci informace o vysledku importu.
 */
function importujMereni(
    mysqli $spojeni,
    int $userId,
    array $zaznamy
): array {

    if ($userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    if (empty($zaznamy)) {
      return array(
          'vlozeno' => 0,
          'duplicity' => 0,
          'zprava' => 'CSV neobsahuje zadna mereni urcena k importu.',
          'chyby_prepoctu' => array()
      );
    }

    // Kontrola shodneho SQM_id ve vsech zaznamech CSV.
    zkontrolujShodneSqmId($zaznamy);

    // Kontrola vlastnictvi vsech zarizeni.
    $chybnyZaznam = zkontrolujVlastnictviImportu(
        $spojeni,
        $userId,
        $zaznamy
    );

    if ($chybnyZaznam !== null) {

        throw new ImportCsvOdmitnutException(
            'Import odmitnut. Zarizeni ' .
            ($chybnyZaznam['SQM_id'] ?? 'NEZNAME') .
            ' nepatri prihlasenemu uzivateli. ' .
            'Polozka: ' .
            ($chybnyZaznam['polozka'] ?? '?') .
            ', datum: ' .
            ($chybnyZaznam['datum'] ?? '?') .
            ', cas: ' .
            ($chybnyZaznam['cas'] ?? '?') .
            ', sek_1970: ' .
            ($chybnyZaznam['sek_1970'] ?? '?')
        );
    }

    // Pripravime casy vsech mereni urcenych k importu.
    $casy = array();

    foreach ($zaznamy as $zaznam) {
        $casy[] = (int) $zaznam['sek_1970'];
    }

    // Kontrola chronologickeho poradi.
    $chybyChronologie = zkontrolujChronologickyPoradek(
        $casy
    );

    if (!empty($chybyChronologie)) {

        // Staci zobrazit prvni nalezenou chybu.
        $chyba = $chybyChronologie[0];

        $predchozi = $zaznamy[$chyba['predchozi_index']];
        $aktualni = $zaznamy[$chyba['index']];

        throw new ImportCsvOdmitnutException(
            'Import odmitnut. Chybne chronologicke poradi. ' .
            'Predchozi mereni: polozka ' .
            ($predchozi['polozka'] ?? '?') .
            ', datum ' .
            ($predchozi['datum'] ?? '?') .
            ', cas ' .
            ($predchozi['cas'] ?? '?') .
            ', sek_1970 ' .
            ($predchozi['sek_1970'] ?? '?') .
            '. Nasledujici mereni: polozka ' .
            ($aktualni['polozka'] ?? '?') .
            ', datum ' .
            ($aktualni['datum'] ?? '?') .
            ', cas ' .
            ($aktualni['cas'] ?? '?') .
            ', sek_1970 ' .
            ($aktualni['sek_1970'] ?? '?') .
            '. Rozdil: ' .
            ($chyba['rozdil_s'] ?? '?') .
            ' sekund.'
        );
    }

    // Nacteme kombinace SQM_id a sek_1970,
    // ktere jiz existuji v databazi.
    $existujici = nactiExistujiciMereni(
        $spojeni,
        $zaznamy
    );

    // Vybereme pouze nova mereni.
    $vyber = vyberNovaMereni(
        $zaznamy,
        $existujici
    );

    $novaMereni = $vyber['nove'];
    $pocetDuplicit = $vyber['duplicity'];

    // Pokud jsou vsechna mereni duplicitni,
    // neni potreba zahajovat databazovou transakci.
    if (empty($novaMereni)) {
        return array(
          'vlozeno' => 0,
          'duplicity' => $pocetDuplicit,
          'zprava' => 'CSV neobsahuje zadna nova mereni.',
          'chyby_prepoctu' => array()
        );
    }

    // Zahajime databazovou transakci.
    if (!mysqli_begin_transaction($spojeni)) {
        throw new RuntimeException(
            'Nepodarilo se zahajit databazovou transakci.'
        );
    }

    try {

        // Pripravime casy pouze novych mereni.
        $casyNovychMereni = array();

        foreach ($novaMereni as $zaznam) {
            $casyNovychMereni[] = (int) $zaznam['sek_1970'];
        }

        // Priradime merici skupiny.
        // Rezervace cisel probiha uvnitr transakce.
        $mericiSkupiny = priraditSkupiny(
            $spojeni,
            $casyNovychMereni
        );

        // Pripravime SQL prikaz pouze jednou.
        $stmt = pripravInsertMereni($spojeni);

        $pocetVlozenych = 0;

        try {

            foreach ($novaMereni as $index => $zaznam) {

                // Pripravime hodnoty jednoho mereni.
                $hodnoty = pripravHodnotyMereni(
                    $zaznam,
                    $userId,
                    $mericiSkupiny[$index]
                );

                // Vlozime mereni do databaze.
                vlozMereni(
                    $stmt,
                    $hodnoty
                );

                $pocetVlozenych++;
            }

        } finally {
            mysqli_stmt_close($stmt);
        }

        // Ulozime povoleni pro vsechny nove merici skupiny.
        // Nove skupiny budou ve vychozim stavu neverejne.
        ulozPovoleniNovychSkupin(
            $spojeni,
            $userId,
            $novaMereni,
            $mericiSkupiny
        );

        // Vsechna mereni byla uspesne vlozena.
        // Potvrdime databazovou transakci.
        if (!mysqli_commit($spojeni)) {
            throw new RuntimeException(
                'Nepodarilo se potvrdit databazovou transakci.'
            );
        }

    } catch (Throwable $e) {

        // Pri chybe se pokusime vratit zmeny.
        mysqli_rollback($spojeni);

        throw $e;
    }

    // Prepocet stanovist po uspesnem importu.
    // Importni transakce je v tuto chvili jiz potvrzena.
    
    $chybyPrepoctu = array();
    $prepocitanaZarizeni = array();

    foreach ($novaMereni as $zaznam) {

        $sqmId = $zaznam['SQM_id'];

        if (isset($prepocitanaZarizeni[$sqmId])) {
            continue;
        }

        try {

            prepocitejStanovisteMereni(
                $spojeni,
                $userId,
                $sqmId
            );

        } catch (Throwable $e) {
            $chybyPrepoctu[] = $sqmId;
            error_log(
                'SQM: Chyba prepoctu stanovist po importu. ' .
                'USER_id=' . $userId .
                ', SQM_id=' . $sqmId .
                ', chyba=' . $e->getMessage()
            );
        }

        $prepocitanaZarizeni[$sqmId] = true;
    }


    // Vysledek uspesneho importu.
    return array(
        'vlozeno' => $pocetVlozenych,
        'duplicity' => $pocetDuplicit,
        'zprava' => 'Import mereni byl uspesne dokoncen.',
        'chyby_prepoctu' => $chybyPrepoctu
    );

    // Dalsi cast importu doplnime pozdeji.





}


