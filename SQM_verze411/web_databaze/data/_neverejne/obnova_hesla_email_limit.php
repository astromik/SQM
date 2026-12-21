<?php


/**
 * Zkontroluje a zaznamena povoleni k odeslani
 * obnovovaciho e-mailu pro konkretniho uzivatele.
 *
 * Vraci:
 * - binarni retezec o delce 16 bajtu:
 *   odeslani bylo povoleno, retezec obsahuje pokus_id
 * - false:
 *   od predchoziho povoleni neuplynulo 5 minut
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function zkontrolujEmailLimitObnovyHesla($spojeni, $userId)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatne USER_id.'
        );
    }

    // Atomicky vlozime novy zaznam nebo aktualizujeme
    // existujici pouze po uplynuti 5 minut.

    // Jedinecny identifikator tohoto pokusu.
    // Do databaze se ulozi pouze pri povoleni odeslani.
    $pokusId = random_bytes(16);


    $sql = '
        INSERT INTO SQM_obnova_hesla_email_limit
            (USER_id, posledni_odeslani, pokus_id)
        VALUES
            (?, UTC_TIMESTAMP(), ?)
        ON DUPLICATE KEY UPDATE
            pokus_id = IF(
                posledni_odeslani <=
                    DATE_SUB(
                        UTC_TIMESTAMP(),
                        INTERVAL 5 MINUTE
                    ),
                VALUES(pokus_id),
                pokus_id
            ),
            posledni_odeslani = IF(
                posledni_odeslani <=
                    DATE_SUB(
                        UTC_TIMESTAMP(),
                        INTERVAL 5 MINUTE
                    ),
                UTC_TIMESTAMP(),
                posledni_odeslani
            )
    ';


    $prikaz = $spojeni->prepare($sql);

    if (!$prikaz) {
        throw new RuntimeException(
            'Nelze pripravit kontrolu e-mailoveho limitu.'
        );
    }

    try {

        $prikaz->bind_param(
            'is',
            $userId,
            $pokusId
        );


        if (!$prikaz->execute()) {
            throw new RuntimeException(
                'Nelze overit e-mailovy limit.'
            );
        }

        $pocetZmen = $prikaz->affected_rows;

    } finally {
        $prikaz->close();
    }


    // INSERT = 1, aktualizace zaznamu = 2.
    // Beze zmeny = 0, odeslani nebylo povoleno.
    if ($pocetZmen === 1 || $pocetZmen === 2) {
        return $pokusId;
    }


    return false;
}

/**
 * Uvolni e-mailovy limit po neuspesnem odeslani.
 *
 * Odstrani zaznam pouze tehdy, pokud pokus_id
 * odpovida konkretnimu neuspesnemu pokusu.
 *
 * Vraci true, pokud byl zaznam odstranen,
 * jinak false.
 */
function uvolniEmailLimitObnovyHesla(
    $spojeni,
    $userId,
    $pokusId
) {
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_int($userId) || $userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatne USER_id.'
        );
    }

    if (!is_string($pokusId) || strlen($pokusId) !== 16) {
        throw new InvalidArgumentException(
            'Neplatny identifikator pokusu.'
        );
    }

    $sql = '
        DELETE FROM SQM_obnova_hesla_email_limit
        WHERE USER_id = ?
          AND pokus_id = ?
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Nelze pripravit uvolneni e-mailoveho limitu.'
        );
    }

    try {
        if (
            !$prikaz->bind_param('is', $userId, $pokusId) ||
            !$prikaz->execute()
        ) {
            throw new RuntimeException(
                'Uvolneni e-mailoveho limitu selhalo.'
            );
        }

        $odstraneno = $prikaz->affected_rows === 1;

    } finally {
        $prikaz->close();
    }

    return $odstraneno;
}

