<?php

/**
 * Zkontroluje a zaznamena zadost o obnovu hesla.
 *
 * Povoluje nejvyse 5 zadosti z jedne IP adresy
 * behem poslednich 15 minut.
 *
 * Vraci:
 * true  - zadost byla povolena a zaznamenana
 * false - limit byl dosazen
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function zkontrolujLimitObnovyHesla($spojeni, $ipHash)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_string($ipHash) || strlen($ipHash) !== 32) {
        throw new InvalidArgumentException(
            'Neplatny hash IP adresy.'
        );
    }


    // Ziskame zamek pro konkretni IP adresu.
    $nazevZamku = ziskejZamekLimituObnovy(
        $spojeni,
        $ipHash
    );

    try {
        // Spocitame zadosti za poslednich 15 minut.
        $sql = 'SELECT COUNT(*)
                FROM SQM_obnova_hesla_pokusy
                WHERE ip_hash = ?
                  AND created_at > DATE_SUB(
                      UTC_TIMESTAMP(),
                      INTERVAL 15 MINUTE
                  )';

        $prikaz = $spojeni->prepare($sql);

        if (!$prikaz) {
            throw new RuntimeException(
                'Nelze pripravit kontrolu limitu.'
            );
        }

        try {
            $prikaz->bind_param('s', $ipHash);

            if (!$prikaz->execute()) {
                throw new RuntimeException(
                    'Nelze overit limit zadosti.'
                );
            }

            $prikaz->bind_result($pocet);
            $prikaz->fetch();

        } finally {
            $prikaz->close();
        }

        if ($pocet >= 5) {
            return false;
        }

        // Zaznamename povolenou zadost.
        $sql = 'INSERT INTO SQM_obnova_hesla_pokusy
                (ip_hash, created_at)
                VALUES (?, UTC_TIMESTAMP())';

        $prikaz = $spojeni->prepare($sql);

        if (!$prikaz) {
            throw new RuntimeException(
                'Nelze pripravit zaznam zadosti.'
            );
        }

        try {
            $prikaz->bind_param('s', $ipHash);

            if (!$prikaz->execute()) {
                throw new RuntimeException(
                    'Nelze zaznamenat zadost.'
                );
            }

        } finally {
            $prikaz->close();
        }

        return true;

    } finally {
        // Zamek uvolnime i pri chybe nebo return.
        uvolniZamekLimituObnovy(
            $spojeni,
            $nazevZamku
        );
    }
}



/**
 * Ziska databazovy zamek pro konkretni IP hash.
 *
 * Vraci nazev zisku zámku.
 * Pri neuspechu vyvola vyjimku.
 */
function ziskejZamekLimituObnovy($spojeni, $ipHash)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_string($ipHash) || strlen($ipHash) !== 32) {
        throw new InvalidArgumentException(
            'Neplatny hash IP adresy.'
        );
    }

    $nazevZamku = 'sqm_reset_' . substr(bin2hex($ipHash), 0, 48);
    $prikaz = $spojeni->prepare(
        'SELECT GET_LOCK(?, 5)'
    );

    if (!$prikaz) {
        throw new RuntimeException(
            'Nelze pripravit databazovy zamek.'
        );
    }

    $prikaz->bind_param('s', $nazevZamku);

    if (!$prikaz->execute()) {
        $prikaz->close();
        throw new RuntimeException(
            'Nelze ziskat databazovy zamek.'
        );
    }

    $prikaz->bind_result($vysledek);
    $prikaz->fetch();
    $prikaz->close();

    if ((int)$vysledek !== 1) {
        throw new RuntimeException(
            'Databazovy zamek nebyl ziskan.'
        );
    }

    return $nazevZamku;
}



/**
 * Uvolni databazovy zamek ziskany pomoci GET_LOCK().
 *
 * Pri neuspechu vyvola vyjimku.
 */
function uvolniZamekLimituObnovy($spojeni, $nazevZamku)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (
        !is_string($nazevZamku) ||
        $nazevZamku === ''
    ) {
        throw new InvalidArgumentException(
            'Neplatny nazev databazoveho zamku.'
        );
    }

    $prikaz = $spojeni->prepare(
        'SELECT RELEASE_LOCK(?)'
    );

    if (!$prikaz) {
        throw new RuntimeException(
            'Nelze pripravit uvolneni zamku.'
        );
    }

    try {
        $prikaz->bind_param('s', $nazevZamku);

        if (!$prikaz->execute()) {
            throw new RuntimeException(
                'Nelze provest uvolneni zamku.'
            );
        }

        $prikaz->bind_result($vysledek);
        $prikaz->fetch();

        if ((int)$vysledek !== 1) {
            throw new RuntimeException(
                'Databazovy zamek nebyl uvolnen.'
            );
        }

    } finally {
        $prikaz->close();
    }
}

