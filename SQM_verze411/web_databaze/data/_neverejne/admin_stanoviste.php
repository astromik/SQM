
<?php

/**
 * Nacte datum a cas posledni dokoncene
 * administratorske kontroly stanovist.
 *
 * Cas je ulozen v UTC.
 *
 * Vraci:
 * string - datum a cas ve formatu Y-m-d H:i:s
 * null   - kontrola dosud neprobehla
 *
 * Pri chybe vyvola vyjimku.
 */
function nactiPosledniKontroluStanovist(mysqli $spojeni)
{
    $dotaz = $spojeni->prepare(
        'SELECT posledni_kontrola
         FROM SQM_admin_kontrola_stanovist
         WHERE id = 1
         LIMIT 1'
    );

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit nacteni posledni kontroly.'
        );
    }

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Nacteni posledni kontroly selhalo.'
        );
    }

    $dotaz->bind_result($posledniKontrola);
    $nalezeno = $dotaz->fetch();
    $dotaz->close();

    if (!$nalezeno) {
        throw new RuntimeException(
            'Zaznam posledni kontroly neexistuje.'
        );
    }

    return $posledniKontrola;
}



/**
 * Nacte stanoviste pro administratorskou kontrolu.
 *
 * Kazda kombinace stanoviste_skupina + USER_id
 * se zobrazi pouze jednou.
 *
 * $pouzeNove:
 * true  - pouze stanoviste od posledni kontroly
 * false - vsechna stanoviste
 *
 * Vraci pole zaznamu.
 */
function nactiStanovisteProKontrolu(
    mysqli $spojeni,
    $pouzeNove = true
) {
    $posledniKontrola = nactiPosledniKontroluStanovist(
        $spojeni
    );

    $sql = '
        SELECT
            s.STANOVISTE_id,
            s.stanoviste_skupina,
            s.USER_id,
            s.stanoviste_nazev,
            s.geo_lat,
            s.geo_lon,
            s.geo_alt,
            s.polomer_m,
            s.fotografie,
            s.html_popis,
            x.datum_vytvoreni,
            x.posledni_aktualizace,
            x.pocet_kopii
        FROM SQM_stanoviste AS s
        INNER JOIN (
            SELECT
                MIN(STANOVISTE_id) AS prvni_id,
                stanoviste_skupina,
                USER_id,
                MIN(datum_vytvoreni) AS datum_vytvoreni,
                MAX(posledni_aktualizace)
                    AS posledni_aktualizace,
                COUNT(*) AS pocet_kopii
            FROM SQM_stanoviste
            GROUP BY stanoviste_skupina, USER_id
        ) AS x
            ON x.prvni_id = s.STANOVISTE_id

        WHERE (
            ? = 0
            OR ? IS NULL
            OR x.posledni_aktualizace > ?
        )
        ORDER BY
            x.posledni_aktualizace DESC,
            s.stanoviste_skupina DESC
    ';

    $dotaz = $spojeni->prepare($sql);

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit prehled stanovist.'
        );
    }

    $jenNove = $pouzeNove ? 1 : 0;

    if (!$dotaz->bind_param(
        'iss',
        $jenNove,
        $posledniKontrola,
        $posledniKontrola
    )) {
        $dotaz->close();
        throw new RuntimeException(
            'Nelze nastavit parametry prehledu.'
        );
    }

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Nacteni prehledu stanovist selhalo.'
        );
    }

    $dotaz->bind_result(
        $id,
        $skupina,
        $userId,
        $nazev,
        $lat,
        $lon,
        $alt,
        $polomer,
        $fotografie,
        $popis,
        $datumVytvoreni,
        $posledniAktualizace,
        $pocetKopii
    );

    $vysledek = array();

    while ($dotaz->fetch()) {
        $vysledek[] = array(
            'STANOVISTE_id' => (int) $id,
            'stanoviste_skupina' => (int) $skupina,
            'USER_id' => $userId === null
                ? null : (int) $userId,
            'stanoviste_nazev' => $nazev,
            'geo_lat' => $lat,
            'geo_lon' => $lon,
            'geo_alt' => (int) $alt,
            'polomer_m' => $polomer === null
                ? null : (int) $polomer,
            'fotografie' => $fotografie,
            'html_popis' => $popis,
            'datum_vytvoreni' => $datumVytvoreni,
            'posledni_aktualizace' => $posledniAktualizace,
            'pocet_kopii' => (int) $pocetKopii
        );
    }

    $dotaz->close();

    return $vysledek;
}




/**
 * Potvrdi dokonceni administratorske kontroly.
 *
 * $casPrehledu je cas vytvoreni zobrazeneho
 * prehledu ve formatu Y-m-d H:i:s (UTC).
 *
 * Cas posledni kontroly se nesmi vratit zpet.
 *
 * Vraci true pri uspechu, jinak vyvola vyjimku.
 */
function potvrdKontroluStanovist(
    mysqli $spojeni,
    $casPrehledu
) {
    if (
        !is_string($casPrehledu) ||
        !preg_match(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',
            $casPrehledu
        )
    ) {
        throw new InvalidArgumentException(
            'Neplatny cas administratorskeho prehledu.'
        );
    }

    $sql = '
        UPDATE SQM_admin_kontrola_stanovist
        SET posledni_kontrola = ?
        WHERE id = 1
          AND (
              posledni_kontrola IS NULL
              OR posledni_kontrola < ?
          )
    ';

    $dotaz = $spojeni->prepare($sql);

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit potvrzeni kontroly.'
        );
    }

    if (!$dotaz->bind_param(
        'ss',
        $casPrehledu,
        $casPrehledu
    )) {
        $dotaz->close();
        throw new RuntimeException(
            'Nelze nastavit cas kontroly.'
        );
    }

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Potvrzeni kontroly selhalo.'
        );
    }

    $dotaz->close();

    return true;
}



/**
 * Vrati pocet stanovist, ktera byla vytvorena
 * nebo upravena od posledni administratorske kontroly.
 *
 * Vice kopii stejneho stanoviste jednoho uzivatele
 * se zapocita pouze jednou.
 *
 * Vraci integer >= 0.
 */
function spocitejNekontrolovanaStanoviste(mysqli $spojeni)
{
    $posledniKontrola =
        nactiPosledniKontroluStanovist($spojeni);

    $sql = '
        SELECT COUNT(*)
        FROM (
            SELECT
                stanoviste_skupina,
                USER_id
            FROM SQM_stanoviste
            WHERE (
                ? IS NULL
                OR posledni_aktualizace > ?
            )
            GROUP BY
                stanoviste_skupina,
                USER_id
        ) AS zmenena_stanoviste
    ';

    $dotaz = $spojeni->prepare($sql);

    if (!$dotaz) {
        throw new RuntimeException(
            'Nelze pripravit pocitani stanovist.'
        );
    }

    $dotaz->bind_param(
        'ss',
        $posledniKontrola,
        $posledniKontrola
    );

    if (!$dotaz->execute()) {
        $dotaz->close();
        throw new RuntimeException(
            'Pocitani stanovist selhalo.'
        );
    }

    $dotaz->bind_result($pocet);
    $dotaz->fetch();
    $dotaz->close();

    return (int)$pocet;
}

