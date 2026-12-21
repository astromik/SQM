<?php

require_once __DIR__ . '/obnova_hesla_token.php';

/**
 * Overi obnovovaci token v databazi.
 *
 * Vraci:
 * - USER_id jako int, pokud token existuje
 *   a jeste nevyprsel
 * - null, pokud je token neplatny nebo prosly
 *
 * Tato funkce token nespotrebovava.
 */
function overTokenObnovyHesla($spojeni, $token)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    $tokenHash = ziskejHashTokenuObnovy($token);

    if ($tokenHash === false) {
        return null;
    }

    $sql = '
        SELECT o.USER_id
        FROM SQM_obnova_hesla AS o
        INNER JOIN SQM_uzivatele AS u
            ON u.USER_id = o.USER_id
        WHERE o.token_hash = ?
          AND o.expires_at > UTC_TIMESTAMP()
          AND u.stav_uctu = 1
        LIMIT 1
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Nelze pripravit overeni tokenu.'
        );
    }

    try {
        if (
            !$prikaz->bind_param('s', $tokenHash) ||
            !$prikaz->execute() ||
            !$prikaz->bind_result($userId)
        ) {
            throw new RuntimeException(
                'Databazove overeni tokenu selhalo.'
            );
        }

        $nalezen = $prikaz->fetch();

        if ($nalezen === false) {
            throw new RuntimeException(
                'Nacteni tokenu selhalo.'
            );
        }

    } finally {
        $prikaz->close();
    }

    if ($nalezen === null) {
        return null;
    }

    return (int) $userId;
}
