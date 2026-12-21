<?php

/**
 * Vrati seznam mericich noci pro zadane zarizeni.
 *
 * Merici noc zacina ve 12:00 lokalniho casu.
 *
 * Zarizeni musi aktualne patrit zadanemu uzivateli.
 * Aktivni i deaktivovana zarizeni jsou povolena.
 *
 * Vraci pole:
 * - merici_noc (YYYY-MM-DD)
 * - pocet_mereni
 *
 * Pri chybe vyvola vyjimku.
 */
function nactiMericiNoci($spojeni, $userId, $sqmId)
{
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0 ||
        !is_string($sqmId) ||
        $sqmId === ''
    ) {
        throw new InvalidArgumentException(
            'Neplatne vstupni udaje.'
        );
    }

    $sql = '
        SELECT
            DATE(
                STR_TO_DATE(d.datum, "%d.%m.%Y")
                - INTERVAL (d.cas < "12:00:00") DAY
            ) AS merici_noc,
            COUNT(*) AS pocet_mereni

        FROM SQM_data d

        INNER JOIN SQM_zarizeni z
            ON z.SQM_id = d.SQM_id

        WHERE
            z.USER_id = ?
            AND d.SQM_id = ?

        GROUP BY merici_noc

        ORDER BY merici_noc DESC
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava nacteni mericich noci selhala.'
        );
    }

    $stmt->bind_param('is', $userId, $sqmId);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Nacteni mericich noci selhalo.'
        );
    }

    $stmt->bind_result($mericiNoc, $pocetMereni);

    $noci = array();

    while ($stmt->fetch()) {
        $noci[] = array(
            'merici_noc' => $mericiNoc,
            'pocet_mereni' => (int) $pocetMereni
        );
    }

    $stmt->close();

    return $noci;
}

/**
 * Nacte vsechna mereni jedne merici noci.
 *
 * $mericiNoc ma format YYYY-MM-DD.
 * Vraci pole asociativnich poli se vsemi sloupci SQM_data.
 */
function nactiMereniNoci($spojeni, $userId, $sqmId, $mericiNoc)
{
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0 ||
        !is_string($sqmId) ||
        $sqmId === '' ||
        !is_string($mericiNoc)
    ) {
        throw new InvalidArgumentException('Neplatne vstupni udaje.');
    }

    $datum = DateTimeImmutable::createFromFormat(
        '!Y-m-d',
        $mericiNoc
    );

    if (
        $datum === false ||
        $datum->format('Y-m-d') !== $mericiNoc
    ) {
        throw new InvalidArgumentException('Neplatna merici noc.');
    }

    $datumOd = $datum->format('d.m.Y');
    $datumDo = $datum->modify('+1 day')->format('d.m.Y');

    $sql = '
        SELECT d.*
        FROM SQM_data d
        INNER JOIN SQM_zarizeni z
            ON z.SQM_id = d.SQM_id
        WHERE z.USER_id = ?
          AND d.SQM_id = ?
          AND (
              (d.datum = ? AND d.cas >= "12:00:00")
              OR
              (d.datum = ? AND d.cas < "12:00:00")
          )
        ORDER BY
            STR_TO_DATE(d.datum, "%d.%m.%Y"),
            d.cas,
            d.id
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException('Priprava dotazu selhala.');
    }

    $stmt->bind_param(
        'isss',
        $userId,
        $sqmId,
        $datumOd,
        $datumDo
    );

    if (!$stmt->execute()) {
        $stmt->close();
        throw new RuntimeException('Nacteni mereni selhalo.');
    }

    $metadata = $stmt->result_metadata();

    if ($metadata === false) {
        $stmt->close();
        throw new RuntimeException('Nacteni sloupcu selhalo.');
    }

    $radek = array();
    $vazby = array();

    while ($sloupec = $metadata->fetch_field()) {
        $radek[$sloupec->name] = null;
        $vazby[] = &$radek[$sloupec->name];
    }

    $metadata->free();

    if (!call_user_func_array(
        array($stmt, 'bind_result'),
        $vazby
    )) {
        $stmt->close();
        throw new RuntimeException('Navazani sloupcu selhalo.');
    }

    $mereni = array();

    while ($stmt->fetch()) {

        $kopie = array();

        foreach ($radek as $nazev => $hodnota) {
            $kopie[$nazev] = $hodnota;
        }

        $mereni[] = $kopie;
    }

    $stmt->close();

    return $mereni;
}


/**
 * Ulozi rucni upravu smeru a vylouceni mereni.
 *
 * Uprava je povolena pouze tehdy, pokud:
 * - zaznam vytvoril prihlaseny uzivatel,
 * - zarizeni stale patri prihlasenemu uzivateli.
 *
 * Vraci true pri uspesnem zapisu, jinak false.
 */
function ulozUpravuMereni(
    $spojeni,
    $userId,
    $mereniId,
    $smer,
    $vyloucit,
    $puvodniSmer,
    $puvodniVyloucit,
    &$duvodNeuspechu = null
) {
 

    // Vychozi stav: zatim nebyla zjistena zadna chyba.
    $duvodNeuspechu = null;

   if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0 ||
        !is_int($mereniId) ||
        $mereniId <= 0 ||
        !is_string($smer) ||
        !is_int($vyloucit) ||
        !is_string($puvodniSmer) ||
        !is_int($puvodniVyloucit)
    ) {
        $duvodNeuspechu = 'invalid_input';
        return false;
    }

    $povoleneSmery = array(
        '',
        'sever',
        'vychod',
        'jih',
        'zapad',
        'zenit',
        'zenit (displej sever)',
        'zenit (displej vychod)',
        'zenit (displej jih)',
        'zenit (displej zapad)'
    );


    if (
        !in_array($smer, $povoleneSmery, true) ||
        !in_array($vyloucit, array(0, 1), true) ||
        !in_array($puvodniSmer, $povoleneSmery, true) ||
        !in_array($puvodniVyloucit, array(0, 1), true)
    ) {
        $duvodNeuspechu = 'invalid_input';
        return false;
    }

    $ulozenySmer = $smer;

    $puvodniUlozenySmer = $puvodniSmer;


    $sql = '
        UPDATE SQM_data AS d
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = d.SQM_id
        SET
            d.smer = ?,
            d.vyloucit = ?
        WHERE
            d.id = ?
            AND d.USER_id = ?
            AND z.USER_id = ?
            AND COALESCE(d.smer, "") <=> ?
            AND COALESCE(d.vyloucit, 0) <=> ?
    ';


    $stmt = $spojeni->prepare($sql);

    if (!$stmt) {
        $duvodNeuspechu = 'database_error';
        return false;
    }


    $stmt->bind_param(
        'siiiisi',
        $ulozenySmer,
        $vyloucit,
        $mereniId,
        $userId,
        $userId,
        $puvodniUlozenySmer,
        $puvodniVyloucit
    );


    $uspech = $stmt->execute();

    if (!$uspech) {
        $stmt->close();
        $duvodNeuspechu = 'database_error';
        return false;
    }


    $pocetZmenenych = $stmt->affected_rows;

    $stmt->close();

    if ($pocetZmenenych > 0) {
        return true;
    }

    // UPDATE nic nezmenil.
    // Overime, zda zaznam existuje, uzivatel jej smi
    // upravovat a pozadovane hodnoty jsou jiz ulozeny.

    $sqlKontrola = '
        SELECT COUNT(*)
        FROM SQM_data AS d
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = d.SQM_id
        WHERE
            d.id = ?
            AND d.USER_id = ?
            AND z.USER_id = ?
            AND COALESCE(d.smer, "") <=> ?
            AND COALESCE(d.vyloucit, 0) <=> ?
            AND COALESCE(d.smer, "") <=> ?
            AND COALESCE(d.vyloucit, 0) <=> ?
    ';


    $stmt = $spojeni->prepare($sqlKontrola);

    if (!$stmt) {
        $duvodNeuspechu = 'database_error';
        return false;
    }



    $stmt->bind_param(
        'iiisisi',
        $mereniId,
        $userId,
        $userId,
        $ulozenySmer,
        $vyloucit,
        $puvodniUlozenySmer,
        $puvodniVyloucit
    );


    if (!$stmt->execute()) {
        $stmt->close();
        $duvodNeuspechu = 'database_error';
        return false;
    }



    $pocet = 0;

    $stmt->bind_result($pocet);

    if ($stmt->fetch() !== true) {
        $stmt->close();
        $duvodNeuspechu = 'database_error';
        return false;
    }

    $stmt->close();



    if ($pocet > 0) {
        return true;
    }

    // Zaznam neodpovida ocekavanemu stavu.
    // Mohl se zmenit nebo jiz neni opravneni k jeho uprave.
    $duvodNeuspechu = 'conflict';
    return false;

}

