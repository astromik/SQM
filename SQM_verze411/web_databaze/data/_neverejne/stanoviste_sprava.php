<?php

/**
 * Zalozi nove stanoviste pro vsechna zarizeni uzivatele.
 *
 * Vraci identifikator nove skupiny stanovist.
 * Pri chybe vyvola vyjimku.
 */
function zalozStanoviste(mysqli $spojeni, $userId, array $udaje)
{
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }


    // Overeni a normalizace vstupnich udaju.
    $udaje = overUdajeStanoviste($udaje);

    $nazev = $udaje['stanoviste_nazev'];
    $lat = $udaje['geo_lat'];
    $lon = $udaje['geo_lon'];
    $alt = $udaje['geo_alt'];
    $polomer = $udaje['polomer_m'];
    $fotografie = $udaje['fotografie'];
    $popis = isset($udaje['html_popis'])
        ? $udaje['html_popis']
        : null;

    $spojeni->begin_transaction();

    try {
        // Zjisteni vsech zarizeni uzivatele.
        $dotaz = $spojeni->prepare(
            'SELECT SQM_id
             FROM SQM_zarizeni
             WHERE USER_id = ?
             FOR UPDATE'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit dotaz na zarizeni.'
            );
        }

        $dotaz->bind_param('i', $userId);
        $dotaz->execute();
        $dotaz->bind_result($sqmId);

        $zarizeni = array();

        while ($dotaz->fetch()) {
            $zarizeni[] = $sqmId;
        }

        $dotaz->close();

        if (count($zarizeni) === 0) {
            throw new RuntimeException(
                'Uzivatel nema zadne zarizeni.'
            );
        }


        if (!$spojeni->query(
            'INSERT INTO SQM_stanoviste_skupiny VALUES (NULL)'
        )) {
            throw new RuntimeException(
                'Nepodarilo se vytvorit skupinu stanoviste.'
            );
        }

        $skupina = (int) $spojeni->insert_id;

        if ($skupina <= 0) {
            throw new RuntimeException(
                'Nepodarilo se vytvorit skupinu stanoviste.'
            );
        }

        // Priprava zapisu kopii stanoviste.
        $vlozeni = $spojeni->prepare(
            'INSERT INTO SQM_stanoviste
             (
                 stanoviste_skupina,
                 stanoviste_nazev,
                 geo_lat,
                 geo_lon,
                 geo_alt,
                 polomer_m,
                 fotografie,
                 html_popis,
                 SQM_id,
                 USER_id,
                 datum_vytvoreni,
                 posledni_aktualizace
             )
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        if (!$vlozeni) {
            throw new RuntimeException(
                'Nelze pripravit zapis stanoviste.'
            );
        }

        $casVytvoreni = gmdate('Y-m-d H:i:s');
        
        foreach ($zarizeni as $sqmId) {
        $vlozeni->bind_param(
            'isddiisssiss',
            $skupina,
            $nazev,
            $lat,
            $lon,
            $alt,
            $polomer,
            $fotografie,
            $popis,
            $sqmId,
            $userId,
            $casVytvoreni,
            $casVytvoreni
        );

            if (!$vlozeni->execute()) {
                throw new RuntimeException(
                    'Nepodarilo se ulozit kopii stanoviste.'
                );
            }
        }

        $vlozeni->close();

        // Nove stanoviste muze ovlivnit prirazeni
        // jiz existujicich mereni.
        // Pozadavek ulozime ve stejne transakci.
        oznacPrepocetStanovist(
            $spojeni,
            $userId
        );

        if (!$spojeni->commit()) {
            throw new RuntimeException(
                'Nepodarilo se potvrdit zalozeni stanoviste.'
            );
        }

        return $skupina;

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}



/**
 * Overi a normalizuje udaje noveho stanoviste.
 *
 * Vraci pole pripravenych hodnot.
 * Pri neplatnych udajich vyvola vyjimku.
 */
function overUdajeStanoviste(array $udaje)
{
    $nazev = isset($udaje['stanoviste_nazev'])
        && is_string($udaje['stanoviste_nazev'])
        ? trim($udaje['stanoviste_nazev'])
        : '';

    if (
        $nazev === '' ||
        mb_strlen($nazev, 'UTF-8') > 50
    ) {
        throw new InvalidArgumentException(
            'Neplatny nazev stanoviste.'
        );
    }

    // GPS souradnice.
    foreach (array('geo_lat', 'geo_lon') as $pole) {
        if (
            !isset($udaje[$pole]) ||
            !is_numeric($udaje[$pole])
        ) {
            throw new InvalidArgumentException(
                'Neplatne GPS souradnice.'
            );
        }
    }

    $lat = (float) $udaje['geo_lat'];
    $lon = (float) $udaje['geo_lon'];

    if (
        !is_finite($lat) ||
        !is_finite($lon) ||
        $lat < -90 || $lat > 90 ||
        $lon < -180 || $lon > 180
    ) {
        throw new InvalidArgumentException(
            'GPS souradnice jsou mimo povoleny rozsah.'
        );
    }

    // Nadmorska vyska v celych metrech.
    $alt = filter_var(
        $udaje['geo_alt'] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $alt === false ||
        $alt < -2147483648 ||
        $alt > 2147483647
    ) {
        throw new InvalidArgumentException(
            'Neplatna nadmorska vyska.'
        );
    }

    // Polomer: 0 (vypnuto), nebo 10 az 200 metru.
    $polomer = array_key_exists('polomer_m', $udaje)
        ? filter_var(
            $udaje['polomer_m'],
            FILTER_VALIDATE_INT
        )
        : 50;

    if (
        $polomer === false ||
        ($polomer !== 0 &&
         ($polomer < 10 || $polomer > 200))
    ) {
        throw new InvalidArgumentException(
            'Neplatny polomer stanoviste.'
        );
    }

    // Nepovinne textove udaje.
    $fotografie = $udaje['fotografie'] ?? null;
    $popis = $udaje['html_popis'] ?? null;

    if (
        ($fotografie !== null && !is_string($fotografie)) ||
        ($popis !== null && !is_string($popis))
    ) {
        throw new InvalidArgumentException(
            'Neplatne textove udaje stanoviste.'
        );
    }


    // Kontrola URL fotografie.
    if (
        $fotografie !== null &&
        !overUrlFotografie($fotografie)
    ) {
        throw new InvalidArgumentException(
            'Neplatna URL fotografie. Povoleny jsou pouze JPG a JPEG.'
        );
    }


    // Odstraneni nepovolenych HTML znacek a atributu.
    $popis = ocistiHtmlPopisStanoviste($popis);

    return array(
        'stanoviste_nazev' => $nazev,
        'geo_lat' => round($lat, 6),
        'geo_lon' => round($lon, 6),
        'geo_alt' => $alt,
        'polomer_m' => $polomer,
        'fotografie' => $fotografie,
        'html_popis' => $popis
    );
}




/**
 * Bezpecne omezi HTML popis stanoviste.
 *
 * Povolene znacky:
 * b, p, a
 *
 * Odkazy musi pouzivat http nebo https.
 * Vsechny ostatni znacky a atributy se odstrani.
 */
function ocistiHtmlPopisStanoviste($html)
{
    if ($html === null || $html === '') {
        return $html;
    }

    if (!is_string($html)) {
        throw new InvalidArgumentException(
            'Neplatny HTML popis stanoviste.'
        );
    }

    $puvodniStav = libxml_use_internal_errors(true);

    try {
        $dom = new DOMDocument('1.0', 'UTF-8');

        $nacteno = $dom->loadHTML(
            '<?xml encoding="UTF-8"><div id="sqm-popis">'
            . $html . '</div>',
            LIBXML_NONET
        );

        if (!$nacteno) {
            throw new RuntimeException(
                'Nepodarilo se zpracovat HTML popis.'
            );
        }

        $koren = $dom->getElementById('sqm-popis');

        if (!$koren) {
            throw new RuntimeException(
                'Nelze najit koren HTML popisu.'
            );
        }

        $zpracuj = function ($uzel) use (&$zpracuj, $dom) {
            $deti = array();

            foreach ($uzel->childNodes as $dite) {
                $deti[] = $dite;
            }

            foreach ($deti as $dite) {
                if ($dite->nodeType === XML_COMMENT_NODE) {
                    $uzel->removeChild($dite);
                    continue;
                }

                if ($dite->nodeType !== XML_ELEMENT_NODE) {
                    if ($dite->nodeType !== XML_TEXT_NODE) {
                        $uzel->removeChild($dite);
                    }
                    continue;
                }

                $znacka = strtolower($dite->nodeName);

                // Nebezpecny obsah odstranime cely.
                if (in_array($znacka, array(
                    'script', 'style', 'iframe', 'object',
                    'embed', 'svg', 'math', 'form'
                ), true)) {
                    $uzel->removeChild($dite);
                    continue;
                }

                $zpracuj($dite);

                if (!in_array($znacka, array('b', 'p', 'a'), true)) {
                    while ($dite->firstChild) {
                        $uzel->insertBefore(
                            $dite->firstChild,
                            $dite
                        );
                    }

                    $uzel->removeChild($dite);
                    continue;
                }

                // Odstraneni vsech atributu.
                $href = $znacka === 'a'
                    ? trim($dite->getAttribute('href'))
                    : '';

                while ($dite->attributes->length > 0) {
                    $dite->removeAttributeNode(
                        $dite->attributes->item(0)
                    );
                }

                if ($znacka === 'a') {
                    $schema = parse_url($href, PHP_URL_SCHEME);

                    if (
                        !is_string($schema) ||
                        !in_array(
                            strtolower($schema),
                            array('http', 'https'),
                            true
                        ) ||
                        filter_var($href, FILTER_VALIDATE_URL) === false
                    ) {
                        // Neplatny odkaz ponechame jako text.
                        while ($dite->firstChild) {
                            $uzel->insertBefore(
                                $dite->firstChild,
                                $dite
                            );
                        }

                        $uzel->removeChild($dite);
                        continue;
                    }

                    $dite->setAttribute('href', $href);
                    $dite->setAttribute('target', '_blank');
                    $dite->setAttribute('rel', 'noopener noreferrer');
                }
            }
        };

        $zpracuj($koren);

        $vysledek = '';

        foreach ($koren->childNodes as $dite) {
            $vysledek .= $dom->saveHTML($dite);
        }

        return $vysledek;

    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($puvodniStav);
    }
}



/**
 * Nacte stanoviste aktualne dostupna uzivateli.
 *
 * Kazda skupina stanoviste se vrati pouze jednou.
 * Zahrnuje i neaktivni zarizeni.
 *
 * Vraci pole zaznamu stanovist.
 */
function nactiStanovisteUzivatele(mysqli $spojeni, $userId)
{
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    $sql = '
        SELECT DISTINCT
            s.stanoviste_skupina,
            s.stanoviste_nazev,
            s.geo_lat,
            s.geo_lon,
            s.geo_alt,
            s.polomer_m,
            s.fotografie,
            s.html_popis,
            s.datum_vytvoreni,
            s.posledni_aktualizace
        FROM SQM_stanoviste AS s
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = s.SQM_id
        WHERE s.USER_id = ?
          AND z.USER_id = ?
        ORDER BY s.stanoviste_nazev,
                 s.stanoviste_skupina
    ';

    $dotaz = $spojeni->prepare($sql);

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit dotaz na stanoviste.'
        );
    }

    $dotaz->bind_param('ii', $userId, $userId);

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Nepodarilo se nacist stanoviste.'
        );
    }

    $dotaz->bind_result(
        $skupina,
        $nazev,
        $lat,
        $lon,
        $alt,
        $polomer,
        $fotografie,
        $popis,
        $vytvoreni,
        $aktualizace
    );

    $stanoviste = array();

    while ($dotaz->fetch()) {
        $stanoviste[] = array(
            'stanoviste_skupina' => (int) $skupina,
            'stanoviste_nazev' => $nazev,
            'geo_lat' => $lat,
            'geo_lon' => $lon,
            'geo_alt' => (int) $alt,
            'polomer_m' => $polomer === null
                ? null
                : (int) $polomer,
            'fotografie' => $fotografie,
            'html_popis' => $popis,
            'datum_vytvoreni' => $vytvoreni,
            'posledni_aktualizace' => $aktualizace
        );
    }

    $dotaz->close();

    return $stanoviste;
}



/**
 * Upravi stanoviste uzivatele a synchronizuje jeho kopie
 * pro vsechna aktualne vlastnena zarizeni.
 *
 * Kopie na zarizenich jinych vlastniku zustanou beze zmeny.
 * Chybejici kopie pro vlastnena zarizeni se doplni.
 *
 * Prirazeni mereni se zde zatim neprepocitava.
 */
function upravStanoviste(
    mysqli $spojeni,
    $userId,
    $skupina,
    array $udaje
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    if (!is_int($skupina) || $skupina <= 0) {
        throw new InvalidArgumentException(
            'Neplatna skupina stanoviste.'
        );
    }

    $udaje = overUdajeStanoviste($udaje);

    $nazev = $udaje['stanoviste_nazev'];
    $lat = $udaje['geo_lat'];
    $lon = $udaje['geo_lon'];
    $alt = $udaje['geo_alt'];
    $polomer = $udaje['polomer_m'];
    $fotografie = $udaje['fotografie'];
    $popis = $udaje['html_popis'];

    $spojeni->begin_transaction();

    try {
        // Uzamkneme aktualne vlastnena zarizeni.
        $dotaz = $spojeni->prepare(
            'SELECT SQM_id
             FROM SQM_zarizeni
             WHERE USER_id = ?
             FOR UPDATE'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit dotaz na zarizeni.'
            );
        }

        $dotaz->bind_param('i', $userId);

        if (!$dotaz->execute()) {
            throw new RuntimeException(
                'Nepodarilo se nacist zarizeni.'
            );
        }

        $dotaz->bind_result($sqmId);

        $zarizeni = array();

        while ($dotaz->fetch()) {
            $zarizeni[] = $sqmId;
        }

        $dotaz->close();

        if (count($zarizeni) === 0) {
            throw new RuntimeException(
                'Uzivatel nevlastni zadne zarizeni.'
            );
        }

        // Overime, ze uzivatel ma alespon jednu
        // opravnenou kopii teto skupiny.
        $dotaz = $spojeni->prepare(
            'SELECT s.STANOVISTE_id, s.datum_vytvoreni
             FROM SQM_stanoviste AS s
             INNER JOIN SQM_zarizeni AS z
                 ON z.SQM_id = s.SQM_id
             WHERE s.stanoviste_skupina = ?
               AND s.USER_id = ?
               AND z.USER_id = ?
             LIMIT 1
             FOR UPDATE'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit overeni stanoviste.'
            );
        }

        $dotaz->bind_param(
            'iii',
            $skupina,
            $userId,
            $userId
        );

        if (!$dotaz->execute()) {
            throw new RuntimeException(
                'Overeni stanoviste selhalo.'
            );
        }

        $dotaz->bind_result(
            $stanovisteId,
            $puvodniDatumVytvoreni
        );
        $opravneni = $dotaz->fetch();
        $dotaz->close();

        if (!$opravneni) {
            throw new RuntimeException(
                'Stanoviste neexistuje nebo k nemu nemate opravneni.'
            );
        }


        // Overime, ze zadna existujici kopie skupiny
        // na aktualne vlastnenych zarizenich
        // nepatri jinemu autorovi.
        $dotaz = $spojeni->prepare(
            'SELECT s.STANOVISTE_id
             FROM SQM_stanoviste AS s
             INNER JOIN SQM_zarizeni AS z
                 ON z.SQM_id = s.SQM_id
             WHERE s.stanoviste_skupina = ?
               AND z.USER_id = ?
               AND (
                   s.USER_id IS NULL
                   OR s.USER_id <> ?
               )
             LIMIT 1
             FOR UPDATE'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit kontrolu autorstvi.'
            );
        }

        $dotaz->bind_param(
            'iii',
            $skupina,
            $userId,
            $userId
        );

        if (!$dotaz->execute()) {
            throw new RuntimeException(
                'Kontrola autorstvi selhala.'
            );
        }

        $dotaz->bind_result($ciziStanovisteId);
        $existujeCiziKopie = $dotaz->fetch();
        $dotaz->close();

        if ($existujeCiziKopie) {
            throw new RuntimeException(
                'Skupina obsahuje kopii jineho uzivatele.'
            );
        }



        // Aktualizace existujicich kopii a doplneni
        // chybejicich kopii pro vlastnena zarizeni.

        $dotaz = $spojeni->prepare(
            'INSERT INTO SQM_stanoviste
                (stanoviste_skupina, stanoviste_nazev,
                 geo_lat, geo_lon, geo_alt, polomer_m,
                 fotografie, html_popis, SQM_id, USER_id,
                 datum_vytvoreni, posledni_aktualizace)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                stanoviste_nazev = VALUES(stanoviste_nazev),
                geo_lat = VALUES(geo_lat),
                geo_lon = VALUES(geo_lon),
                geo_alt = VALUES(geo_alt),
                polomer_m = VALUES(polomer_m),
                fotografie = VALUES(fotografie),
                html_popis = VALUES(html_popis),
                posledni_aktualizace =
                    VALUES(posledni_aktualizace)'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit aktualizaci stanoviste.'
            );
        }

        $casAktualizace = gmdate('Y-m-d H:i:s');
        
        foreach ($zarizeni as $sqmId) {


            $dotaz->bind_param(
                'isddiisssiss',
                $skupina,
                $nazev,
                $lat,
                $lon,
                $alt,
                $polomer,
                $fotografie,
                $popis,
                $sqmId,
                $userId,
                $puvodniDatumVytvoreni,
                $casAktualizace
            );

            if (!$dotaz->execute()) {
                throw new RuntimeException(
                    'Aktualizace kopie stanoviste selhala.'
                );
            }
        }

    $dotaz->close();

    // Ve stejne transakci zaznamename,
    // ze mereni uzivatele potrebuji prepocitat.
    oznacPrepocetStanovist(
        $spojeni,
        $userId
    );

    if (!$spojeni->commit()) {
        throw new RuntimeException(
            'Nepodarilo se potvrdit upravu stanoviste.'
        );
    }

    return true;

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}



/**
 * Vypocita vzdalenost dvou GPS bodu v metrech.
 *
 * Souradnice jsou zadany v desetinnÃ½ch stupnich.
 * Pouziva Haversinovu formuli.
 */
function vzdalenostGps(
    $lat1,
    $lon1,
    $lat2,
    $lon2
) {
    $polomerZeme = 6371000.0;

    $lat1 = deg2rad((float) $lat1);
    $lon1 = deg2rad((float) $lon1);
    $lat2 = deg2rad((float) $lat2);
    $lon2 = deg2rad((float) $lon2);

    $rozdilLat = $lat2 - $lat1;
    $rozdilLon = $lon2 - $lon1;

    $a = sin($rozdilLat / 2) ** 2
       + cos($lat1) * cos($lat2)
       * sin($rozdilLon / 2) ** 2;

    // Ochrana pred drobnou numerickou nepresnosti.
    $a = max(0.0, min(1.0, $a));

    return 2.0 * $polomerZeme * asin(sqrt($a));
}



/**
 * Najde nejblizsi stanoviste odpovidajici GPS souradnicim.
 *
 * $stanoviste je pole zaznamu z nactiStanovisteUzivatele().
 *
 * Vraci:
 * array(
 *     'stanoviste' => textovy nazev,
 *     'stanoviste_skupina' => ID skupiny nebo NULL
 * )
 */
function najdiStanovisteGps(
    $lat,
    $lon,
    array $stanoviste
) {
    $nejblizsi = null;
    $nejmensiVzdalenost = PHP_FLOAT_MAX;
    $pocetOdpovidajicich = 0;

    foreach ($stanoviste as $zaznam) {
        $polomer = (int) $zaznam['polomer_m'];

        if ($polomer <= 0) {
            continue;
        }

        $vzdalenost = vzdalenostGps(
            $lat,
            $lon,
            $zaznam['geo_lat'],
            $zaznam['geo_lon']
        );

        if ($vzdalenost > $polomer) {
            continue;
        }

        $pocetOdpovidajicich++;

        if ($vzdalenost < $nejmensiVzdalenost) {
            $nejmensiVzdalenost = $vzdalenost;
            $nejblizsi = $zaznam;
        }
    }

    if ($nejblizsi === null) {
        return array(
            'stanoviste' => '',
            'stanoviste_skupina' => null
        );
    }

    $nazev = $nejblizsi['stanoviste_nazev'];

    if ($pocetOdpovidajicich > 1) {
        $nazev = '* ' . $nazev;
    }

    return array(
        'stanoviste' => $nazev,
        'stanoviste_skupina' =>
            (int) $nejblizsi['stanoviste_skupina']
    );
}



/**
 * Nacte stanoviste konkretniho zarizeni.
 *
 * Vraci pouze stanoviste:
 * - vytvorena zadanym uzivatelem,
 * - prirazena zadanemu zarizeni,
 * - jehoz aktualnim vlastnikem je zadany uzivatel.
 *
 * Zahrnuje i neaktivni zarizeni.
 *
 * Vysledek je pole vhodne pro najdiStanovisteGps().
 */
function nactiStanovisteZarizeni(
    mysqli $spojeni,
    $userId,
    $sqmId
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    if (!is_string($sqmId) || $sqmId === '') {
        throw new InvalidArgumentException(
            'Neplatny identifikator zarizeni.'
        );
    }

    $sql = '
        SELECT
            s.stanoviste_skupina,
            s.stanoviste_nazev,
            s.geo_lat,
            s.geo_lon,
            s.geo_alt,
            s.polomer_m,
            s.fotografie,
            s.html_popis
        FROM SQM_stanoviste AS s
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = s.SQM_id
        WHERE s.USER_id = ?
          AND z.USER_id = ?
          AND s.SQM_id = ?
        ORDER BY s.stanoviste_skupina
    ';

    $dotaz = $spojeni->prepare($sql);

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit dotaz na stanoviste zarizeni.'
        );
    }

    $dotaz->bind_param(
        'iis',
        $userId,
        $userId,
        $sqmId
    );

    if (!$dotaz->execute()) {
        $dotaz->close();

        throw new RuntimeException(
            'Nepodarilo se nacist stanoviste zarizeni.'
        );
    }

    $dotaz->bind_result(
        $skupina,
        $nazev,
        $lat,
        $lon,
        $alt,
        $polomer,
        $fotografie,
        $popis
    );

    $stanoviste = array();

    while ($dotaz->fetch()) {
        $stanoviste[] = array(
            'stanoviste_skupina' => (int) $skupina,
            'stanoviste_nazev' => $nazev,
            'geo_lat' => $lat,
            'geo_lon' => $lon,
            'geo_alt' => (int) $alt,
            'polomer_m' => $polomer === null
                ? null
                : (int) $polomer,
            'fotografie' => $fotografie,
            'html_popis' => $popis
        );
    }

    $dotaz->close();

    return $stanoviste;
}




/**
 * Davkovy prepocet prirazeni mereni ke stanovistim.
 *
 * Zpracovava maximalne 500 zaznamu v jedne davce.
 * Kazda davka ma vlastni transakci.
 *
 * Meni pouze sloupce:
 * - stanoviste
 * - stanoviste_skupina
 *
 * Vraci pocet skutecne zmenenych zaznamu.
 */
function prepocitejStanovisteMereni(
    mysqli $spojeni,
    $userId,
    $sqmId
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    if (!is_string($sqmId) || $sqmId === '') {
        throw new InvalidArgumentException(
            'Neplatny identifikator zarizeni.'
        );
    }

    $velikostDavky = 500;
    $posledniId = 0;
    $pocetZmen = 0;

    do {
        if (!$spojeni->begin_transaction()) {
            throw new RuntimeException(
                'Nepodarilo se zahajit transakci.'
            );
        }

        try {
            // Overeni a uzamceni vlastnictvi zarizeni.
            $dotaz = $spojeni->prepare(
                'SELECT USER_id
                 FROM SQM_zarizeni
                 WHERE SQM_id = ?
                 FOR UPDATE'
            );

            if (!$dotaz) {
                throw new RuntimeException(
                    'Nelze pripravit overeni zarizeni.'
                );
            }

            $dotaz->bind_param('s', $sqmId);

            if (!$dotaz->execute()) {
                $dotaz->close();
                throw new RuntimeException(
                    'Overeni zarizeni selhalo.'
                );
            }

            $dotaz->bind_result($vlastnik);
            $nalezeno = $dotaz->fetch();
            $dotaz->close();

            if (!$nalezeno || (int) $vlastnik !== $userId) {
                throw new RuntimeException(
                    'Zarizeni neexistuje nebo nema spravneho vlastnika.'
                );
            }

            // Nacteni stanovist aktualniho zarizeni.
            $stanoviste = nactiStanovisteZarizeni(
                $spojeni,
                $userId,
                $sqmId
            );

            // Nacteni pouze jedne davky.
            $dotaz = $spojeni->prepare(
                'SELECT id, geo_lat, geo_lon,
                        stanoviste, stanoviste_skupina
                 FROM SQM_data
                 WHERE USER_id = ?
                   AND SQM_id = ?
                   AND id > ?
                 ORDER BY id
                 LIMIT ?
                 FOR UPDATE'
            );

            if (!$dotaz) {
                throw new RuntimeException(
                    'Nelze pripravit nacteni mereni.'
                );
            }

            $dotaz->bind_param(
                'isii',
                $userId,
                $sqmId,
                $posledniId,
                $velikostDavky
            );

            if (!$dotaz->execute()) {
                $dotaz->close();
                throw new RuntimeException(
                    'Nacteni mereni selhalo.'
                );
            }

            $dotaz->bind_result(
                $id,
                $lat,
                $lon,
                $puvodniNazev,
                $puvodniSkupina
            );

            $zmeny = array();
            $pocetNactenych = 0;
            $novePosledniId = $posledniId;

            while ($dotaz->fetch()) {
                $pocetNactenych++;
                $novePosledniId = (int) $id;

                if ($lat === null || $lon === null) {
                    $vysledek = array(
                        'stanoviste' => '',
                        'stanoviste_skupina' => null
                    );
                } else {
                    $vysledek = najdiStanovisteGps(
                        (float) $lat,
                        (float) $lon,
                        $stanoviste
                    );
                }

                $novyNazev = $vysledek['stanoviste'];
                $novaSkupina = $vysledek['stanoviste_skupina'];

                // Sloupec stanoviste muze obsahovat NULL.
                // V takovem pripade jej sjednotime na ''.
                $staryNazev = $puvodniNazev === null
                    ? ''
                    : $puvodniNazev;

                $staraSkupina = $puvodniSkupina === null
                    ? null
                    : (int) $puvodniSkupina;

                // Databazovy sloupec ma maximalne 50 znaku.
                // Pri prekryvu stanovist pridavame predponu "* ".
                if (mb_strlen($novyNazev, 'UTF-8') > 50) {
                    $novyNazev = mb_substr(
                        $novyNazev,
                        0,
                        50,
                        'UTF-8'
                    );
                }

                if (
                    $staryNazev !== $novyNazev ||
                    $staraSkupina !== $novaSkupina
                ) {
                    $zmeny[] = array(
                        'id' => (int) $id,
                        'stanoviste' => $novyNazev,
                        'stanoviste_skupina' => $novaSkupina
                    );
                }
            }

            $dotaz->close();

            // Aktualizace pouze zmenenych zaznamu.
            if (count($zmeny) > 0) {
                $aktualizace = $spojeni->prepare(
                    'UPDATE SQM_data
                     SET stanoviste = ?,
                         stanoviste_skupina = ?
                     WHERE id = ?
                       AND USER_id = ?
                       AND SQM_id = ?'
                );

                if (!$aktualizace) {
                    throw new RuntimeException(
                        'Nelze pripravit aktualizaci mereni.'
                    );
                }

                foreach ($zmeny as $zmena) {
                    $nazev = $zmena['stanoviste'];
                    $skupina = $zmena['stanoviste_skupina'];
                    $idMereni = $zmena['id'];

                    $aktualizace->bind_param(
                        'siiis',
                        $nazev,
                        $skupina,
                        $idMereni,
                        $userId,
                        $sqmId
                    );

                    if (!$aktualizace->execute()) {
                        $aktualizace->close();
                        throw new RuntimeException(
                            'Aktualizace mereni selhala.'
                        );
                    }

                    $pocetZmen += $aktualizace->affected_rows;
                }

                $aktualizace->close();
            }

            // Potvrzeni jedne davky.
            if (!$spojeni->commit()) {
                throw new RuntimeException(
                    'Nepodarilo se potvrdit davku.'
                );
            }

            $posledniId = $novePosledniId;

        } catch (Throwable $e) {
            $spojeni->rollback();
            throw $e;
        }

    } while ($pocetNactenych === $velikostDavky);

    return $pocetZmen;
}




/**
 * Prepocita prirazeni mereni ke stanovistim
 * pro vsechna aktualne vlastnena zarizeni uzivatele.
 *
 * Zahrnuje aktivni i neaktivni zarizeni.
 *
 * Vraci celkovy pocet zmenenych mereni.
 */
function prepocitejStanovisteUzivatele(
    mysqli $spojeni,
    $userId
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    $dotaz = $spojeni->prepare(
        'SELECT SQM_id
         FROM SQM_zarizeni
         WHERE USER_id = ?
         ORDER BY SQM_id'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit nacteni zarizeni.'
        );
    }

    $dotaz->bind_param('i', $userId);

    if (!$dotaz->execute()) {
        $dotaz->close();

        throw new RuntimeException(
            'Nepodarilo se nacist zarizeni uzivatele.'
        );
    }

    $dotaz->bind_result($sqmId);

    $zarizeni = array();

    while ($dotaz->fetch()) {
        $zarizeni[] = $sqmId;
    }

    $dotaz->close();

    $celkemZmen = 0;

    foreach ($zarizeni as $idZarizeni) {
        $celkemZmen += prepocitejStanovisteMereni(
            $spojeni,
            $userId,
            $idZarizeni
        );
    }

    return $celkemZmen;
}




/**
 * Upravi stanoviste a zpracuje pozadavek
 * na prepocet mereni uzivatele.
 *
 * Uprava stanoviste a vytvoreni pozadavku
 * probiha ve spolecne transakci.
 *
 * Prepocet probiha nasledne po davkach.
 *
 * Vraci pocet skutecne zmenenych mereni.
 *
 * Pri chybe prepocetu zustane pozadavek
 * ulozen pro pozdejsi opakovani.
 */
function upravStanovisteAPrepocitej(
    mysqli $spojeni,
    $userId,
    $skupina,
    array $udaje
) {
    // Uprava stanoviste soucasne vytvori
    // pozadavek na prepocet.
    upravStanoviste(
        $spojeni,
        $userId,
        $skupina,
        $udaje
    );

    // Zpracujeme cekajici pozadavek.
    $vysledek = zpracujPozadavekPrepocetStanovist(
        $spojeni,
        $userId
    );

    if ($vysledek === null) {
        throw new RuntimeException(
            'Pozadavek na prepocet nebyl nalezen.'
        );
    }

    return $vysledek['pocet_zmen'];
}



/**
 * Zaznamena pozadavek na prepocet stanovist uzivatele.
 *
 * Pokud pozadavek jiz existuje, zvysi jeho verzi.
 * Kazda zmena tedy dostane nove cislo verze.
 *
 * Funkce nezahajuje vlastni transakci.
 */
function oznacPrepocetStanovist(
    mysqli $spojeni,
    $userId
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    $dotaz = $spojeni->prepare(
        'INSERT INTO SQM_prepocet_stanovist
            (USER_id, pozadovano, verze)
         VALUES (?, CURRENT_TIMESTAMP, 1)
         ON DUPLICATE KEY UPDATE
            pozadovano = CURRENT_TIMESTAMP,
            verze = verze + 1'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit pozadavek na prepocet.'
        );
    }

    $dotaz->bind_param('i', $userId);

    if (!$dotaz->execute()) {
        $dotaz->close();

        throw new RuntimeException(
            'Nepodarilo se ulozit pozadavek na prepocet.'
        );
    }

    $dotaz->close();

    return true;
}


/**
 * Potvrdi dokonceni prepocetu stanovist.
 *
 * Pozadavek odstrani pouze tehdy, pokud
 * se jeho verze mezitim nezmenila.
 *
 * Vraci:
 * true  - pozadavek byl odstranen
 * false - pozadavek neexistuje nebo ma jinou verzi
 */
function potvrdPrepocetStanovist(
    mysqli $spojeni,
    $userId,
    $verze
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    if (!is_int($verze) || $verze <= 0) {
        throw new InvalidArgumentException(
            'Neplatna verze pozadavku.'
        );
    }

    $dotaz = $spojeni->prepare(
        'DELETE FROM SQM_prepocet_stanovist
         WHERE USER_id = ?
           AND verze = ?'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit potvrzeni prepocetu.'
        );
    }

    $dotaz->bind_param('ii', $userId, $verze);

    if (!$dotaz->execute()) {
        $dotaz->close();

        throw new RuntimeException(
            'Potvrzeni prepocetu selhalo.'
        );
    }

    $odstraneno = $dotaz->affected_rows;
    $dotaz->close();

    return $odstraneno === 1;
}



/**
 * Nacte verzi cekajiciho pozadavku na prepocet.
 *
 * Vraci:
 * int  - verze existujiciho pozadavku
 * null - zadny pozadavek neexistuje
 */
function nactiPozadavekPrepocetStanovist(
    mysqli $spojeni,
    $userId
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    $dotaz = $spojeni->prepare(
        'SELECT verze
         FROM SQM_prepocet_stanovist
         WHERE USER_id = ?'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit nacteni pozadavku.'
        );
    }

    $dotaz->bind_param('i', $userId);

    if (!$dotaz->execute()) {
        $dotaz->close();

        throw new RuntimeException(
            'Nacteni pozadavku selhalo.'
        );
    }

    $dotaz->bind_result($verze);
    $nalezeno = $dotaz->fetch();
    $dotaz->close();

    if (!$nalezeno) {
        return null;
    }

    return (int) $verze;
}



/**
 * Zpracuje cekajici pozadavek na prepocet stanovist.
 *
 * Vraci:
 * null - zadny pozadavek neexistoval
 * array - vysledek provedeneho prepocetu
 *
 * Pri chybe pozadavek zustava v databazi,
 * aby bylo mozne prepocet opakovat.
 */
function zpracujPozadavekPrepocetStanovist(
    mysqli $spojeni,
    $userId
) {
    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    // 1. Nacteme aktualni verzi pozadavku.
    $verze = nactiPozadavekPrepocetStanovist(
        $spojeni,
        $userId
    );

    if ($verze === null) {
        return null;
    }

    // 2. Prepocitame mereni vsech aktualne
    // vlastnenych zarizeni uzivatele.
    $pocetZmen = prepocitejStanovisteUzivatele(
        $spojeni,
        $userId
    );

    // 3. Potvrdime pouze puvodni verzi.
    // Novejsi pozadavek zustane zachovan.
    $potvrzeno = potvrdPrepocetStanovist(
        $spojeni,
        $userId,
        $verze
    );

    return array(
        'verze' => $verze,
        'pocet_zmen' => $pocetZmen,
        'potvrzeno' => $potvrzeno
    );
}



/**
 * Zalozi nove stanoviste a nasledne
 * prepocita prirazeni mereni uzivatele.
 *
 * Zalozeni stanoviste a vytvoreni pozadavku
 * na prepocet probiha v jedne transakci.
 *
 * Prepocet probiha nasledne po davkach.
 *
 * Vraci:
 * - stanoviste_skupina: ID nove skupiny
 * - pocet_zmen: pocet zmenenych mereni
 *
 * Pri chybe prepocetu zustane stanoviste
 * ulozene a pozadavek ceka na opakovani.
 */
function zalozStanovisteAPrepocitej(
    mysqli $spojeni,
    $userId,
    array $udaje
) {
    // Zalozime stanoviste.
    // Soucasne vznikne pozadavek na prepocet.
    $skupina = zalozStanoviste(
        $spojeni,
        $userId,
        $udaje
    );

    // Zpracujeme cekajici pozadavek.
    $vysledek = zpracujPozadavekPrepocetStanovist(
        $spojeni,
        $userId
    );

    if ($vysledek === null) {
        throw new RuntimeException(
            'Pozadavek na prepocet nebyl nalezen.'
        );
    }

    return array(
        'stanoviste_skupina' => $skupina,
        'pocet_zmen' => $vysledek['pocet_zmen']
    );
}



function overUrlFotografie($fotografie)
{
    // Fotografie je nepovinna.
    if ($fotografie === '') {
        return true;
    }

    // Overeni platne URL adresy.
    if (
        filter_var(
            $fotografie,
            FILTER_VALIDATE_URL
        ) === false
    ) {
        return false;
    }

    // Povolime pouze HTTP a HTTPS.
    $schema = parse_url(
        $fotografie,
        PHP_URL_SCHEME
    );

    if (
        !in_array(
            $schema,
            array('http', 'https'),
            true
        )
    ) {
        return false;
    }

    // Odmitneme parametry a fragmenty.
    if (
        parse_url($fotografie, PHP_URL_QUERY) !== null ||
        parse_url($fotografie, PHP_URL_FRAGMENT) !== null
    ) {
        return false;
    }

    // Zkontrolujeme priponu souboru.
    $cesta = parse_url(
        $fotografie,
        PHP_URL_PATH
    );

    return is_string($cesta) &&
        preg_match('/\.(jpg|jpeg)$/i', $cesta) === 1;
}


/**
 * Zmeni URL fotografie ve vsech opravnenych kopiich
 * skupiny stanoviste aktualniho uzivatele.
 *
 * Ostatni udaje stanoviste zustanou beze zmeny.
 * Nevyvolava prepocet prirazeni mereni.
 */
function upravFotografiiStanoviste(
    mysqli $spojeni,
    $userId,
    $skupina,
    $fotografie
) {
    if (!is_int($userId) || $userId <= 0 ||
        !is_int($skupina) || $skupina <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele nebo stanoviste.'
        );
    }

    if (!is_string($fotografie) ||
        !overUrlFotografie($fotografie)) {
        throw new InvalidArgumentException(
            'Neplatna URL fotografie.'
        );
    }

    $spojeni->begin_transaction();

    try {
        // Overime opravneni k alespon jedne kopii.
        $dotaz = $spojeni->prepare(
            'SELECT s.STANOVISTE_id
             FROM SQM_stanoviste AS s
             INNER JOIN SQM_zarizeni AS z
                 ON z.SQM_id = s.SQM_id
             WHERE s.stanoviste_skupina = ?
               AND s.USER_id = ?
               AND z.USER_id = ?
             LIMIT 1
             FOR UPDATE'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit overeni stanoviste.'
            );
        }

        $dotaz->bind_param('iii', $skupina, $userId, $userId);
        $dotaz->execute();
        $dotaz->bind_result($stanovisteId);
        $opravneni = $dotaz->fetch();
        $dotaz->close();

        if (!$opravneni) {
            throw new RuntimeException(
                'Stanoviste neexistuje nebo k nemu nemate opravneni.'
            );
        }

        // Zmenime pouze kopie vlastnene a vytvorene uzivatelem.
        $dotaz = $spojeni->prepare(
            'UPDATE SQM_stanoviste AS s
             INNER JOIN SQM_zarizeni AS z
                 ON z.SQM_id = s.SQM_id
             SET s.fotografie = ?,
                 s.posledni_aktualizace = ?
             WHERE s.stanoviste_skupina = ?
               AND s.USER_id = ?
               AND z.USER_id = ?'
        );

        if (!$dotaz) {
            throw new RuntimeException(
                'Nelze pripravit aktualizaci fotografie.'
            );
        }
        
        $casAktualizace = gmdate('Y-m-d H:i:s');
        
        $dotaz->bind_param(
            'ssiii',
            $fotografie,
            $casAktualizace,
            $skupina,
            $userId,
            $userId
        );

        if (!$dotaz->execute()) {
            throw new RuntimeException(
                'Aktualizace fotografie selhala.'
            );
        }

        $dotaz->close();

        if (!$spojeni->commit()) {
            throw new RuntimeException(
                'Nepodarilo se potvrdit zmenu fotografie.'
            );
        }

        return true;

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}

/**
 * Overi, zda uzivatel smi upravovat fotografii
 * zadane skupiny stanovist.
 *
 * Vyžaduje, aby uzivatel byl autorem stanoviste
 * a soucasnym vlastnikem prislusneho zarizeni.
 *
 * Vraci true pri uspechu, jinak vyvola vyjimku.
 */
function overOpravneniFotografieStanoviste(
    mysqli $spojeni,
    $userId,
    $skupina
) {
    if (
        !is_int($userId) || $userId <= 0 ||
        !is_int($skupina) || $skupina <= 0
    ) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele nebo stanoviste.'
        );
    }

    $dotaz = $spojeni->prepare(
        'SELECT s.STANOVISTE_id
         FROM SQM_stanoviste AS s
         INNER JOIN SQM_zarizeni AS z
             ON z.SQM_id = s.SQM_id
         WHERE s.stanoviste_skupina = ?
           AND s.USER_id = ?
           AND z.USER_id = ?
         LIMIT 1'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit kontrolu opravneni.'
        );
    }

    $dotaz->bind_param(
        'iii',
        $skupina,
        $userId,
        $userId
    );

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Kontrola opravneni selhala.'
        );
    }

    $dotaz->bind_result($stanovisteId);
    $opravneni = $dotaz->fetch();
    $dotaz->close();

    if (!$opravneni) {
        throw new RuntimeException(
            'Stanoviste neexistuje nebo k nemu nemate opravneni.'
        );
    }

    return true;
}


/**
 * Doplni chybejici kopie stanovist uzivatele
 * pro zadane zarizeni.
 *
 * Zachovava puvodni datum vytvoreni
 * i datum posledni aktualizace.
 *
 * Existujici kopie nemeni.
 *
 * Funkce musi byt volana uvnitr transakce.
 * Sama transakci nezahajuje ani nepotvrzuje.
 *
 * Vraci pocet novych kopii.
 */
function doplnStanovisteNovehoZarizeni(
    mysqli $spojeni,
    $userId,
    $sqmId
) {
    if (
        !is_int($userId) ||
        $userId <= 0 ||
        !is_string($sqmId) ||
        $sqmId === ''
    ) {
        throw new InvalidArgumentException(
            'Neplatne udaje pro kopirovani stanovist.'
        );
    }

    // Overime, ze cilove zarizeni patri uzivateli.
    $dotaz = $spojeni->prepare(
        'SELECT SQM_id
         FROM SQM_zarizeni
         WHERE SQM_id = ?
           AND USER_id = ?
         LIMIT 1'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit kontrolu zarizeni.'
        );
    }

    $dotaz->bind_param('si', $sqmId, $userId);

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Kontrola zarizeni selhala.'
        );
    }

    $dotaz->store_result();
    $existuje = ($dotaz->num_rows === 1);
    $dotaz->close();

    if (!$existuje) {
        throw new RuntimeException(
            'Zarizeni nepatri uzivateli.'
        );
    }

    // Pro kazdou skupinu vybereme jednoznacne
    // zdrojovou kopii s nejmensim STANOVISTE_id.
    //
    // Kopie musi byt vytvorena uzivatelem
    // a nachazet se na jeho vlastnenem zarizeni.
    //
    // Existujici kopie na cilovem zarizeni
    // ponechame beze zmeny.

    $sql = '
        INSERT INTO SQM_stanoviste
        (
            stanoviste_skupina,
            stanoviste_nazev,
            geo_lat,
            geo_lon,
            geo_alt,
            polomer_m,
            fotografie,
            html_popis,
            SQM_id,
            USER_id,
            datum_vytvoreni,
            posledni_aktualizace
        )
        SELECT
            s.stanoviste_skupina,
            s.stanoviste_nazev,
            s.geo_lat,
            s.geo_lon,
            s.geo_alt,
            s.polomer_m,
            s.fotografie,
            s.html_popis,
            ?,
            s.USER_id,
            s.datum_vytvoreni,
            s.posledni_aktualizace
        FROM SQM_stanoviste AS s
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = s.SQM_id
        WHERE s.USER_id = ?
          AND z.USER_id = ?
          AND s.SQM_id <> ?
          AND s.STANOVISTE_id = (
              SELECT MIN(s2.STANOVISTE_id)
              FROM SQM_stanoviste AS s2
              INNER JOIN SQM_zarizeni AS z2
                  ON z2.SQM_id = s2.SQM_id
              WHERE s2.stanoviste_skupina =
                    s.stanoviste_skupina
                AND s2.USER_id = ?
                AND z2.USER_id = ?
                AND s2.SQM_id <> ?
          )
          AND NOT EXISTS (
              SELECT 1
              FROM SQM_stanoviste AS cil
              WHERE cil.stanoviste_skupina =
                    s.stanoviste_skupina
                AND cil.SQM_id = ?
          )
    ';

    $dotaz = $spojeni->prepare($sql);

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit kopirovani stanovist.'
        );
    }

    $dotaz->bind_param(
        'siisiiss',
        $sqmId,
        $userId,
        $userId,
        $sqmId,
        $userId,
        $userId,
        $sqmId,
        $sqmId
    );

    try {
        if (!$dotaz->execute()) {
            throw new RuntimeException(
                'Kopirovani stanovist selhalo.'
            );
        }

        $pocet = $dotaz->affected_rows;

    } finally {
        $dotaz->close();
    }

    return $pocet;
}



// ze zadané skupiny stanovištì vrátí poèet skupin mìøení, které byly na stanovišti provedeny
function spoctiSkupiny(mysqli $spojeni, int $stanoviste_skupina)
  {
    $dotaz = $spojeni->prepare("SELECT COUNT(DISTINCT mereni_skupina) AS pocet_unikatnich FROM SQM_data WHERE stanoviste_skupina=?");
    $dotaz->bind_param('i', $stanoviste_skupina);
    $dotaz->execute();

    $dotaz->bind_result($pocet);
    $dotaz->fetch();
    
    $dotaz->close();

    return (int) $pocet;
  }