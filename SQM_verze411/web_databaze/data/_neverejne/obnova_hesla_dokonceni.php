<?php

require_once __DIR__ . '/registrace_hash.php';
require_once __DIR__ . '/obnova_hesla_token.php';
require_once __DIR__ . '/heslo_validace.php';

/**
 * Dokonci obnovu hesla pomoci jednorazoveho tokenu.
 *
 * Zmenu hesla a zneplatneni tokenu provedeme
 * v jedne databazove transakci.
 *
 * Mozne vysledky:
 * completed - heslo bylo uspesne zmeneno
 * invalid   - neplatne vstupni udaje
 * expired   - token je neplatny nebo vyprsel
 */



function dokonciObnovuHesla($spojeni, $token, $noveHeslo)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }


    // Stejna pravidla pro heslo jako pri registraci.
    $chybyHesla = validujHeslo($noveHeslo);

    if (count($chybyHesla) > 0) {
        return array(
            'stav' => 'invalid',
            'errors' => $chybyHesla
        );
    }


    // Overime format tokenu a vypocitame jeho hash.
    $tokenHash = ziskejHashTokenuObnovy($token);

    if ($tokenHash === false) {
        return array('stav' => 'invalid');
    }

    // Pripravime hash noveho hesla.
    $novyHashHesla = vytvorHashHesla($noveHeslo);


    $spojeni->begin_transaction();

    try {
        // Vyhledame platny token a uzamkneme jeho zaznam.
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
                    'Overeni tokenu selhalo.'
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
            $spojeni->rollback();
            return array('stav' => 'expired');
        }


        // Nejprve uzamkneme zaznam uzivatele.
        $sql = '
            SELECT USER_id
            FROM SQM_uzivatele
            WHERE USER_id = ?
              AND stav_uctu = 1
            LIMIT 1
            FOR UPDATE
        ';

        $prikaz = $spojeni->prepare($sql);

        if ($prikaz === false) {
            throw new RuntimeException(
                'Nelze pripravit uzamceni uzivatele.'
            );
        }

        try {
            if (
                !$prikaz->bind_param('i', $userId) ||
                !$prikaz->execute() ||
                !$prikaz->bind_result($nalezenyUserId)
            ) {
                throw new RuntimeException(
                    'Uzamceni uzivatele selhalo.'
                );
            }

            $uzivatelNalezen = $prikaz->fetch();

            if ($uzivatelNalezen === false) {
                throw new RuntimeException(
                    'Nacteni uzivatele selhalo.'
                );
            }
        } finally {
            $prikaz->close();
        }

        if ($uzivatelNalezen === null) {
            $spojeni->rollback();
            return array('stav' => 'expired');
        }

        // Po ziskani zamku znovu overime platnost tokenu.
        // Pouzijeme aktualni databazovy stav.
        $sql = '
            SELECT USER_id
            FROM SQM_obnova_hesla
            WHERE USER_id = ?
              AND token_hash = ?
              AND expires_at > UTC_TIMESTAMP()
            LIMIT 1
            FOR UPDATE
        ';

        $prikaz = $spojeni->prepare($sql);

        if ($prikaz === false) {
            throw new RuntimeException(
                'Nelze pripravit opakovane overeni tokenu.'
            );
        }

        try {
            if (
                !$prikaz->bind_param('is', $userId, $tokenHash) ||
                !$prikaz->execute() ||
                !$prikaz->bind_result($overenyUserId)
            ) {
                throw new RuntimeException(
                    'Opakovane overeni tokenu selhalo.'
                );
            }

            $tokenNalezen = $prikaz->fetch();

            if ($tokenNalezen === false) {
                throw new RuntimeException(
                    'Nacteni obnovovaciho tokenu selhalo.'
                );
            }
        } finally {
            $prikaz->close();
        }

        if ($tokenNalezen === null) {
            $spojeni->rollback();
            return array('stav' => 'expired');
        }


        // Zmenime heslo uzivatele.
        $sql = '
            UPDATE SQM_uzivatele
            SET 
              password_hash = ?,
              cas_zmeny_hesla = UTC_TIMESTAMP(),
              verze_hesla = verze_hesla + 1

            WHERE USER_id = ?
              AND stav_uctu = 1
        ';

        $prikaz = $spojeni->prepare($sql);

        if ($prikaz === false) {
            throw new RuntimeException(
                'Nelze pripravit zmenu hesla.'
            );
        }

        try {
            $prikaz->bind_param(
                'si',
                $novyHashHesla,
                $userId
            );

            if (!$prikaz->execute()) {
                throw new RuntimeException(
                    'Zmena hesla selhala.'
                );
            }

            if ($prikaz->affected_rows !== 1) {
                throw new RuntimeException(
                    'Heslo uzivatele nebylo zmeneno.'
                );
            }

        } finally {
            $prikaz->close();
        }

        // Zneplatnime vsechny obnovovaci tokeny uzivatele.
        $sql = '
            DELETE FROM SQM_obnova_hesla
            WHERE USER_id = ?
        ';

        $prikaz = $spojeni->prepare($sql);

        if ($prikaz === false) {
            throw new RuntimeException(
                'Nelze pripravit odstraneni tokenu.'
            );
        }

        try {
            $prikaz->bind_param('i', $userId);

            if (!$prikaz->execute()) {
                throw new RuntimeException(
                    'Odstraneni tokenu selhalo.'
                );
            }

        } finally {
            $prikaz->close();
        }

        // Potvrdime obe operace spolecne.
        $spojeni->commit();

        return array('stav' => 'completed');



    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}



