<?php

require_once __DIR__ . '/email_crypto.php';

/**
 * Vyhleda aktivniho uzivatele podle e-mailu.
 *
 * Vraci:
 * - USER_id jako int, pokud aktivni ucet existuje
 * - null, pokud ucet neexistuje, neni aktivni
 *   nebo je e-mail neplatny
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function najdiUzivateleProObnovuHesla($spojeni, $email)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_string($email)) {
        return null;
    }

    try {
        $email = normalizujEmail($email);
    } catch (InvalidArgumentException $e) {
        return null;
    }

    $emailHmac = vypocitejEmailHmac($email);

    $sql = '
        SELECT USER_id
        FROM SQM_uzivatele
        WHERE email_blind_index = ?
          AND stav_uctu = 1
        LIMIT 1
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Nelze pripravit vyhledani uzivatele.'
        );
    }

    try {
        if (
            !$prikaz->bind_param('s', $emailHmac) ||
            !$prikaz->execute() ||
            !$prikaz->bind_result($userId)
        ) {
            throw new RuntimeException(
                'Vyhledani uzivatele selhalo.'
            );
        }

        $nalezen = $prikaz->fetch();

        if ($nalezen === false) {
            throw new RuntimeException(
                'Nacteni uzivatele selhalo.'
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
