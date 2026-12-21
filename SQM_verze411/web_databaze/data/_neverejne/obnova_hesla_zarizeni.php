
<?php

/**
 * Overi vlastnictvi zarizeni pri obnove hesla.
 *
 * Vraci:
 * true  - zarizeni patri uzivateli a kod souhlasi
 * false - zarizeni nepatri uzivateli nebo kod nesouhlasi
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function overZarizeniProObnovuHesla(
    $spojeni,
    $userId,
    $sqmId,
    $regKlic
) {
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_int($userId) || $userId <= 0) {
        return false;
    }

    if (
        !is_string($sqmId) ||
        $sqmId === '' ||
        strlen($sqmId) > 30
    ) {
        return false;
    }

    if (
        !is_string($regKlic) ||
        preg_match('/\A[A-Za-z0-9]{8}\z/', $regKlic) !== 1
    ) {
        return false;
    }

    $sql = '
        SELECT reg_key_hash
        FROM SQM_zarizeni
        WHERE SQM_id = ?
          AND USER_id = ?
        LIMIT 1
    ';

    $prikaz = $spojeni->prepare($sql);

    if ($prikaz === false) {
        throw new RuntimeException(
            'Nelze pripravit overeni zarizeni.'
        );
    }

    try {
        if (
            !$prikaz->bind_param('si', $sqmId, $userId) ||
            !$prikaz->execute() ||
            !$prikaz->bind_result($ulozenyHash)
        ) {
            throw new RuntimeException(
                'Overeni zarizeni selhalo.'
            );
        }

        $nalezen = $prikaz->fetch();

        if ($nalezen === false) {
            throw new RuntimeException(
                'Nacteni zarizeni selhalo.'
            );
        }

    } finally {
        $prikaz->close();
    }

    if ($nalezen === null) {
        return false;
    }

    return password_verify($regKlic, $ulozenyHash);
}
