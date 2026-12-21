<?php

require_once __DIR__ . '/registrace_validace.php';
require_once __DIR__ . '/registrace_hash.php';
require_once __DIR__ . '/sqm_udalosti.php';
require_once __DIR__ . '/stanoviste_sprava.php';


/**
 * Vrati seznam zarizeni prirazenych uzivateli.
 *
 * Kazde zarizeni obsahuje:
 * - SQM_id
 * - cas_prirazeni
 *
 * Pri chybe vyvola vyjimku.
 */
function nactiZarizeniUzivatele($spojeni, $userId)
{
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0
    ) {
        throw new InvalidArgumentException(
            'Neplatne vstupni udaje.'
        );
    }


    $sql = '
        SELECT SQM_id, poznamka, cas_prirazeni, aktivni
        FROM SQM_zarizeni
        WHERE USER_id = ?
          AND SQM_id LIKE \'0x%\'
        ORDER BY cas_prirazeni ASC, inx ASC
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava nacteni zarizeni selhala.'
        );
    }

    $stmt->bind_param('i', $userId);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Nacteni zarizeni selhalo.'
        );
    }

    $stmt->bind_result($sqmId, $poznamka, $casPrirazeni, $aktivni);

    $zarizeni = array();

    while ($stmt->fetch()) {
        $zarizeni[] = array(
            'SQM_id' => $sqmId,
            'poznamka' => $poznamka,
            'cas_prirazeni' => $casPrirazeni,
            'aktivni' => (int) $aktivni
        );
    }

    $stmt->close();

    return $zarizeni;
}



/**
 * Vrati pocet zarizeni uzivatele a jeho povoleny limit.
 *
 * Pri neexistujicim uzivateli vraci false.
 * Pri databazove chybe vyvola vyjimku.
 */
function nactiLimitZarizeni($spojeni, $userId)
{
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0
    ) {
        throw new InvalidArgumentException(
            'Neplatne vstupni udaje.'
        );
    }

    $sql = '
        SELECT
            u.max_zarizeni,
            COUNT(z.inx) AS pocet_zarizeni
        FROM SQM_uzivatele u
        LEFT JOIN SQM_zarizeni z
            ON z.USER_id = u.USER_id
            AND z.aktivni = 1
            AND z.SQM_id LIKE \'0x%\'
        WHERE u.USER_id = ?
        GROUP BY u.USER_id, u.max_zarizeni
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava nacteni limitu selhala.'
        );
    }

    $stmt->bind_param('i', $userId);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Nacteni limitu selhalo.'
        );
    }

    $stmt->store_result();

    if ($stmt->num_rows !== 1) {
        $stmt->close();
        return false;
    }

    $stmt->bind_result($maxZarizeni, $pocetZarizeni);
    $stmt->fetch();
    $stmt->close();

    return array(
        'max_zarizeni' => (int) $maxZarizeni,
        'pocet_zarizeni' => (int) $pocetZarizeni
    );
}



/**
 * Zkontroluje udaje pro pridani noveho zarizeni.
 *
 * Pri uspechu vraci normalizovane SQM_id a registracni klic.
 * Funkce nic nezapisuje do databaze.
 */
function validujNoveZarizeni($sqmId, $regKlic)
{
    $chyby = array();
    $normalizovaneSqmId = false;

    if (!is_string($sqmId)) {
        $chyby[] = 'Neplatny format SQM ID.';
    } else {
        $normalizovaneSqmId = normalizujSqmId($sqmId);

        if ($normalizovaneSqmId === false) {
            $chyby[] = 'SQM ID nema platny format.';
        }
    }

    if (!validujRegistracniKlic($regKlic)) {
        $chyby[] = 'Neplatny format registracniho klice.';
    }

    if (count($chyby) > 0) {
        return array(
            'valid' => false,
            'errors' => $chyby,
            'data' => null
        );
    }

    return array(
        'valid' => true,
        'errors' => array(),
        'data' => array(
            'SQM_id' => $normalizovaneSqmId,
            'reg_klic' => $regKlic
        )
    );
}



/**
 * Prida nove zarizeni nebo znovu aktivuje deaktivovane.
 *
 * Mozne stavy:
 * created   - nove zarizeni bylo zaregistrovano
 * activated - deaktivovane zarizeni bylo aktivovano
 * invalid   - neplatne vstupni udaje
 * not_found - uzivatel neexistuje
 * inactive  - uzivatelsky ucet neni aktivni
 * limit     - dosazen limit aktivnich zarizeni
 * duplicate - zarizeni nelze pridat ani aktivovat
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function pridejZarizeniUzivateli(
    $spojeni,
    $userId,
    $sqmId,
    $regKlic,
    $poznamka = ''
) {
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0
    ) {
        return array('status' => 'invalid');
    }

    // Overeni nepovinne poznamky.
    if (!validujPoznamkuZarizeni($poznamka)) {
        return array('status' => 'invalid');
    }

    $udaje = validujNoveZarizeni($sqmId, $regKlic);

    if (!$udaje['valid']) {
        return array(
            'status' => 'invalid',
            'errors' => $udaje['errors']
        );
    }

    $sqmId = $udaje['data']['SQM_id'];
    $regKlic = $udaje['data']['reg_klic'];

    $spojeni->begin_transaction();

    try {
        // Zamkneme uzivatele.
        $sql = '
            SELECT max_zarizeni, stav_uctu
            FROM SQM_uzivatele
            WHERE USER_id = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava kontroly uzivatele selhala.'
            );
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException(
                'Kontrola uzivatele selhala.'
            );
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->rollback();
            return array('status' => 'not_found');
        }

        $stmt->bind_result($maxZarizeni, $stavUctu);
        $stmt->fetch();
        $stmt->close();

        if ((int) $stavUctu !== 1) {
            $spojeni->rollback();
            return array('status' => 'inactive');
        }

        // Kontrola limitu aktivnich zarizeni.
        $sql = '
            SELECT COUNT(*)
            FROM SQM_zarizeni
            WHERE USER_id = ?
              AND aktivni = 1
              AND SQM_id LIKE \'0x%\'
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava kontroly limitu selhala.'
            );
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException(
                'Kontrola limitu selhala.'
            );
        }

        $stmt->bind_result($pocetZarizeni);
        $stmt->fetch();
        $stmt->close();

        if ((int) $pocetZarizeni >= (int) $maxZarizeni) {
            $spojeni->rollback();
            return array('status' => 'limit');
        }

        // Zjistime, zda SQM ID jiz existuje.
        $sql = '
            SELECT USER_id, aktivni, reg_key_hash
            FROM SQM_zarizeni
            WHERE SQM_id = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava kontroly SQM ID selhala.'
            );
        }

        $stmt->bind_param('s', $sqmId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException(
                'Kontrola SQM ID selhala.'
            );
        }

        $stmt->store_result();
        $existuje = ($stmt->num_rows === 1);

        if ($existuje) {
            $stmt->bind_result(
                $vlastnikId,
                $aktivni,
                $ulozenyHash
            );
            $stmt->fetch();
        }

        $stmt->close();

        if ($existuje) {
            // Existujici zarizeni smi aktivovat jen vlastnik.
            if (
                (int) $vlastnikId !== $userId ||
                (int) $aktivni !== 0
            ) {
                $spojeni->rollback();
                return array('status' => 'duplicate');
            }

            // Overime puvodni registracni klic.
            if (!password_verify($regKlic, $ulozenyHash)) {
                $spojeni->rollback();
                return array('status' => 'duplicate');
            }

            $sql = '
                UPDATE SQM_zarizeni
                SET aktivni = 1
                WHERE SQM_id = ?
                  AND USER_id = ?
                  AND aktivni = 0
            ';

            $stmt = $spojeni->prepare($sql);

            if ($stmt === false) {
                throw new RuntimeException(
                    'Priprava aktivace selhala.'
                );
            }

            $stmt->bind_param('si', $sqmId, $userId);

            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException(
                    'Aktivace zarizeni selhala.'
                );
            }

            $pocetZmen = $stmt->affected_rows;
            $stmt->close();

            if ($pocetZmen !== 1) {
                throw new RuntimeException(
                    'Neocekavany pocet aktivovanych zarizeni.'
                );
            }

            $pocetNovychStanovist = doplnStanovisteNovehoZarizeni(
                $spojeni,
                $userId,
                $sqmId
            );

            if ($pocetNovychStanovist > 0) {
                oznacPrepocetStanovist(
                    $spojeni,
                    $userId
                );
            }

            if (!zapisSqmUdalost(
                $spojeni,
                'device_activated',
                $userId,
                $sqmId
            )) {
                throw new RuntimeException(
                    'Zapis udalosti aktivace selhal.'
                );
            }

            if (!$spojeni->commit()) {
                throw new RuntimeException(
                    'Potvrzeni aktivace selhalo.'
                );
            }

            return array('status' => 'activated');
        }

        // SQM ID neexistuje - registrujeme nove zarizeni.
        $regKeyHash = vytvorHashRegistracnihoKlice($regKlic);

        $sql = '
            INSERT INTO SQM_zarizeni (
                SQM_id,
                poznamka,
                reg_key_hash,
                USER_id,
                aktivni
            ) VALUES (?, ?, ?, ?, 1)
        ';
        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava registrace zarizeni selhala.'
            );
        }

        $stmt->bind_param(
            'sssi',
            $sqmId,
            $poznamka,
            $regKeyHash,
            $userId
        );

        try {
            $uspech = $stmt->execute();
        } catch (mysqli_sql_exception $e) {
            $kodChyby = (int) $e->getCode();
            $stmt->close();

            if ($kodChyby === 1062) {
                $spojeni->rollback();
                return array('status' => 'duplicate');
            }

            throw $e;
        }

        if (!$uspech) {
            $kodChyby = (int) $stmt->errno;
            $stmt->close();

            if ($kodChyby === 1062) {
                $spojeni->rollback();
                return array('status' => 'duplicate');
            }

            throw new RuntimeException(
                'Registrace zarizeni selhala.'
            );
        }

        $stmt->close();

        // Doplnime chybejici kopie stanovist.
        $pocetNovychStanovist = doplnStanovisteNovehoZarizeni(
            $spojeni,
            $userId,
            $sqmId
        );

        if ($pocetNovychStanovist > 0) {
            oznacPrepocetStanovist(
                $spojeni,
                $userId
            );
        }


        if (!zapisSqmUdalost(
            $spojeni,
            'device_registered',
            $userId,
            $sqmId
        )) {
            throw new RuntimeException(
                'Zapis udalosti registrace selhal.'
            );
        }

        if (!$spojeni->commit()) {
            throw new RuntimeException(
                'Potvrzeni registrace selhalo.'
            );
        }

        return array('status' => 'created');

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}


/**
 * Deaktivuje zarizeni prirazene uzivateli.
 *
 * Mozne stavy:
 * deactivated - zarizeni bylo deaktivovano
 * invalid     - neplatne vstupni udaje
 * not_found   - zarizeni nepatri uzivateli nebo neexistuje
 * already_inactive - zarizeni je jiz deaktivovano
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function deaktivujZarizeniUzivatele(
    $spojeni,
    $userId,
    $sqmId
) {
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0
    ) {
        return array('status' => 'invalid');
    }

    $sqmId = normalizujSqmId($sqmId);

    if ($sqmId === false) {
        return array('status' => 'invalid');
    }

    $spojeni->begin_transaction();

    try {
        // Zamkneme zaznam uzivatele, stejne jako pri registraci.
        $sql = '
            SELECT USER_id
            FROM SQM_uzivatele
            WHERE USER_id = ?
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava kontroly uzivatele selhala.'
            );
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException(
                'Kontrola uzivatele selhala.'
            );
        }

        $stmt->store_result();
        $existujeUzivatel = ($stmt->num_rows === 1);
        $stmt->close();

        if (!$existujeUzivatel) {
            $spojeni->rollback();
            return array('status' => 'not_found');
        }

        // Nacteme stav zarizeni.
        $sql = '
            SELECT aktivni
            FROM SQM_zarizeni
            WHERE USER_id = ?
              AND SQM_id = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava kontroly zarizeni selhala.'
            );
        }

        $stmt->bind_param('is', $userId, $sqmId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException(
                'Kontrola zarizeni selhala.'
            );
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->rollback();
            return array('status' => 'not_found');
        }

        $stmt->bind_result($aktivni);
        $stmt->fetch();
        $stmt->close();

        if ((int) $aktivni !== 1) {
            $spojeni->rollback();
            return array('status' => 'already_inactive');
        }

        // Deaktivujeme zarizeni.
        $sql = '
            UPDATE SQM_zarizeni
            SET aktivni = 0
            WHERE USER_id = ?
              AND SQM_id = ?
              AND aktivni = 1
        ';

        $stmt = $spojeni->prepare($sql);
        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava deaktivace selhala.'
            );
        }

        $stmt->bind_param('is', $userId, $sqmId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException(
                'Deaktivace zarizeni selhala.'
            );
        }

        $pocetZmen = $stmt->affected_rows;
        $stmt->close();

        if ($pocetZmen !== 1) {
            throw new RuntimeException(
                'Neocekavany pocet zmenenych zarizeni.'
            );
        }

        // Zapiseme udalost do historie.
        if (!zapisSqmUdalost(
            $spojeni,
            'device_deactivated',
            $userId,
            $sqmId
        )) {
            throw new RuntimeException(
                'Zapis udalosti deaktivace selhal.'
            );
        }

        if (!$spojeni->commit()) {
            throw new RuntimeException(
                'Potvrzeni deaktivace selhalo.'
            );
        }

        return array('status' => 'deactivated');

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}



/**
 * Overi textovou poznamku k zarizeni.
 *
 * Poznamka je nepovinna, muze byt prazdna.
 * Maximalni delka je 30 znaku Unicode.
 *
 * Vraci true pri platne poznamce.
 */
function validujPoznamkuZarizeni($poznamka)
{
    if (!is_string($poznamka)) {
        return false;
    }

    // Kontrola platneho kodovani UTF-8.
    if (preg_match('//u', $poznamka) !== 1) {
        return false;
    }

    // Pocitame znaky, nikoliv bajty.
    if (preg_match_all('/./us', $poznamka) > 30) {
        return false;
    }

    // Zakaz ridicich znaku.
    if (preg_match('/[\p{Cc}\p{Cf}]/u', $poznamka)) {
        return false;
    }

    return true;
}


/**
 * Ulozi poznamku k zarizeni aktualniho vlastnika.
 *
 * Mozne stavy:
 * updated   - poznamka byla zmenena
 * unchanged - poznamka se nezmenila
 * invalid   - neplatne vstupni udaje
 * not_found - zarizeni neexistuje nebo nepatri uzivateli
 *
 * Pri databazove chybe vyvola vyjimku.
 */
function ulozPoznamkuZarizeni(
    $spojeni,
    $userId,
    $sqmId,
    $poznamka
) {
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0
    ) {
        return array('status' => 'invalid');
    }

    $sqmId = normalizujSqmId($sqmId);

    if (
        $sqmId === false ||
        !validujPoznamkuZarizeni($poznamka)
    ) {
        return array('status' => 'invalid');
    }

    // Zapis je povolen pouze aktualnimu vlastnikovi.
    $sql = '
        UPDATE SQM_zarizeni
        SET poznamka = ?
        WHERE SQM_id = ?
          AND USER_id = ?
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava ulozeni poznamky selhala.'
        );
    }

    $stmt->bind_param(
        'ssi',
        $poznamka,
        $sqmId,
        $userId
    );

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Ulozeni poznamky selhalo.'
        );
    }

    $pocetZmen = $stmt->affected_rows;
    $stmt->close();

    if ($pocetZmen === 1) {
        return array('status' => 'updated');
    }

    // Zadny radek se nezmenil.
    // Rozlisime nezmenenou poznamku a cizi zarizeni.
    $sql = '
        SELECT poznamka
        FROM SQM_zarizeni
        WHERE SQM_id = ?
          AND USER_id = ?
        LIMIT 1
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava kontroly poznamky selhala.'
        );
    }

    $stmt->bind_param('si', $sqmId, $userId);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Kontrola poznamky selhala.'
        );
    }

    $stmt->store_result();

    if ($stmt->num_rows !== 1) {
        $stmt->close();
        return array('status' => 'not_found');
    }

    $stmt->bind_result($ulozenaPoznamka);
    $stmt->fetch();
    $stmt->close();

    if ($ulozenaPoznamka === $poznamka) {
        return array('status' => 'unchanged');
    }

    throw new RuntimeException(
        'Neocekavany stav pri ukladani poznamky.'
    );
}

