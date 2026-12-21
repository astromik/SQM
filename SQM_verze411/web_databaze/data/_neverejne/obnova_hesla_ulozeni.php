<?php

/**
 * Ulozi zadost o obnovu hesla.
 *
 * Pro daneho uzivatele odstrani predchozi zadosti
 * a vytvori novou s platnosti 15 minut.
 *
 * Vraci true pri uspechu.
 * Pri databazove chybe vyvola vyjimku.
 */
function ulozZadostObnovyHesla(
    $spojeni,
    $userId,
    $tokenHash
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

    if (!is_string($tokenHash) || strlen($tokenHash) !== 32) {
        throw new InvalidArgumentException(
            'Neplatny hash tokenu.'
        );
    }

    $spojeni->begin_transaction();

    try {


        // Uzamkneme zaznam uzivatele po dobu transakce.
        $sql = '
            SELECT USER_id
            FROM SQM_uzivatele
            WHERE USER_id = ?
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
            throw new RuntimeException(
                'Uzivatel neexistuje.'
            );
        }


        // Odstranime predchozi zadosti uzivatele.
        $sql = 'DELETE FROM SQM_obnova_hesla
                WHERE USER_id = ?';

        $prikaz = $spojeni->prepare($sql);
        if (!$prikaz) {
            throw new RuntimeException(
                'Nelze pripravit odstraneni zadosti.'
            );
        }

        $prikaz->bind_param('i', $userId);

        if (!$prikaz->execute()) {
            throw new RuntimeException(
                'Nelze odstranit predchozi zadosti.'
            );
        }

        $prikaz->close();

        // Ulozime novou zadost s platnosti 15 minut.
        $sql = 'INSERT INTO SQM_obnova_hesla
                (USER_id, token_hash, expires_at, created_at)
                VALUES (
                    ?,
                    ?,
                    DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
                    UTC_TIMESTAMP()
                )';

        $prikaz = $spojeni->prepare($sql);
        if (!$prikaz) {
            throw new RuntimeException(
                'Nelze pripravit ulozeni zadosti.'
            );
        }

        $prikaz->bind_param(
            'is',
            $userId,
            $tokenHash
        );

        if (!$prikaz->execute()) {
            throw new RuntimeException(
                'Nelze ulozit zadost o obnovu hesla.'
            );
        }

        $prikaz->close();

        $spojeni->commit();

        return true;

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}



/**
 * Odstrani pouze konkretni obnovovaci token.
 *
 * Pouziva se pri neuspesnem odeslani e-mailu.
 * Novejsi token jine zadosti zustane zachovan.
 */
function odstranNeodeslanyTokenObnovyHesla(
    $spojeni,
    $userId,
    $tokenHash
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

    if (!is_string($tokenHash) || strlen($tokenHash) !== 32) {
        throw new InvalidArgumentException(
            'Neplatny hash obnovovaciho tokenu.'
        );
    }

    $sql = '
        DELETE FROM SQM_obnova_hesla
        WHERE USER_id = ?
          AND token_hash = ?
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Nelze pripravit odstraneni tokenu.'
        );
    }

    try {
        if (
            !$prikaz->bind_param('is', $userId, $tokenHash) ||
            !$prikaz->execute()
        ) {
            throw new RuntimeException(
                'Odstraneni obnovovaciho tokenu selhalo.'
            );
        }
    } finally {
        $prikaz->close();
    }
}

