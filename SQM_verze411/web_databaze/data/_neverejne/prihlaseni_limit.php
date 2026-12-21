<?php

require_once __DIR__ . '/registrace_limit.php';

/**
 * Zkontroluje limit neuspesnych prihlaseni z IP adresy.
 *
 * Nejvyse 10 neuspesnych pokusu behem 15 minut.
 *
 * Vraci:
 * allowed - prihlaseni lze zkusit
 * limited - limit dosazen, retry_after v sekundach
 *
 * Tato funkce nezaznamenava novy pokus.
 */
function zkontrolujLimitPrihlaseni($spojeni, $ipAdresa)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    $ipHash = vypocitejIpHmac($ipAdresa);

    $sql = '
        SELECT
            pocet_pokusu,
            TIMESTAMPDIFF(
                SECOND,
                zacatek_okna,
                UTC_TIMESTAMP()
            )
        FROM SQM_prihlasovaci_pokusy
        WHERE ip_hash = ?
        LIMIT 1
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nelze pripravit kontrolu limitu prihlaseni.'
        );
    }

    try {
        if (
            !$stmt->bind_param('s', $ipHash) ||
            !$stmt->execute() ||
            !$stmt->bind_result($pocet, $stariOkna)
        ) {
            throw new RuntimeException(
                'Kontrola limitu prihlaseni selhala.'
            );
        }

        $nalezen = $stmt->fetch();

        if ($nalezen === false) {
            throw new RuntimeException(
                'Nacteni limitu prihlaseni selhalo.'
            );
        }
    } finally {
        $stmt->close();
    }

    if ($nalezen === null) {
        return array('status' => 'allowed');
    }

    // Po uplynuti 15 minut je stare okno neplatne.

    if (
        (int)$stariOkna < 0 ||
        (int)$stariOkna >= 900
    ) {
        return array('status' => 'allowed');
    }


    if ((int)$pocet >= 10) {
        return array(
            'status' => 'limited',
            'retry_after' => max(
                1,
                900 - (int)$stariOkna
            )
        );
    }

    return array('status' => 'allowed');
}



/**
 * Zaznamena neuspesny pokus o prihlaseni.
 *
 * Prvni pokus vytvori zaznam.
 * Dalsi pokusy zvysuji pocitadlo.
 * Po 15 minutach zacina nove casove okno.
 */
function zaznamenejNeuspesnePrihlaseni($spojeni, $ipAdresa)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    $ipHash = vypocitejIpHmac($ipAdresa);


    $sql = '
        INSERT INTO SQM_prihlasovaci_pokusy
            (ip_hash, pocet_pokusu, zacatek_okna)
        VALUES
            (?, 1, UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE
            pocet_pokusu = IF(
                zacatek_okna > UTC_TIMESTAMP()
                OR zacatek_okna <= UTC_TIMESTAMP()
                    - INTERVAL 15 MINUTE,
                1,
                pocet_pokusu + 1
            ),
            zacatek_okna = IF(
                zacatek_okna > UTC_TIMESTAMP()
                OR zacatek_okna <= UTC_TIMESTAMP()
                    - INTERVAL 15 MINUTE,
                UTC_TIMESTAMP(),
                zacatek_okna
            )
    ';




    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nelze pripravit zapis neuspesneho prihlaseni.'
        );
    }

    try {
        if (
            !$stmt->bind_param('s', $ipHash) ||
            !$stmt->execute()
        ) {
            throw new RuntimeException(
                'Zapis neuspesneho prihlaseni selhal.'
            );
        }
    } finally {
        $stmt->close();
    }
}



/**
 * Ziska databazovy zamek pro prihlasovani z IP adresy.
 *
 * Vraci nazev ziskaneho zamku.
 *
 * Pri neuspechu vyvola vyjimku.
 */
function ziskejZamekPrihlaseni($spojeni, $ipAdresa)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    $ipHash = vypocitejIpHmac($ipAdresa);

    $nazevZamku = substr(
        'sqm_login_' . $ipHash,
        0,
        64
    );

    $stmt = $spojeni->prepare(
        'SELECT GET_LOCK(?, 5)'
    );

    if ($stmt === false) {
        throw new RuntimeException(
            'Nelze pripravit zamek prihlaseni.'
        );
    }

    try {
        if (
            !$stmt->bind_param('s', $nazevZamku) ||
            !$stmt->execute() ||
            !$stmt->bind_result($zamceno)
        ) {
            throw new RuntimeException(
                'Ziskani zamku prihlaseni selhalo.'
            );
        }

        $vysledek = $stmt->fetch();

        if ($vysledek !== true || (int)$zamceno !== 1) {
            throw new RuntimeException(
                'Nepodarilo se ziskat zamek prihlaseni.'
            );
        }
    } finally {
        $stmt->close();
    }

    return $nazevZamku;
}



/**
 * Uvolni databazovy zamek prihlaseni.
 *
 * Vraci true pri uspesnem uvolneni.
 * Pri chybe vyvola vyjimku.
 */
function uvolniZamekPrihlaseni($spojeni, $nazevZamku)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_string($nazevZamku) || $nazevZamku === '') {
        throw new InvalidArgumentException(
            'Neplatny nazev zamku.'
        );
    }

    $stmt = $spojeni->prepare(
        'SELECT RELEASE_LOCK(?)'
    );

    if ($stmt === false) {
        throw new RuntimeException(
            'Nelze pripravit uvolneni zamku prihlaseni.'
        );
    }

    try {
        if (
            !$stmt->bind_param('s', $nazevZamku) ||
            !$stmt->execute() ||
            !$stmt->bind_result($uvolneno)
        ) {
            throw new RuntimeException(
                'Uvolneni zamku prihlaseni selhalo.'
            );
        }

        $vysledek = $stmt->fetch();

        if ($vysledek !== true || (int)$uvolneno !== 1) {
            throw new RuntimeException(
                'Databazovy zamek nebyl uvolnen.'
            );
        }
    } finally {
        $stmt->close();
    }

    return true;
}
