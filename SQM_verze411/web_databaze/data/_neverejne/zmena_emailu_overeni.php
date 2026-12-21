
<?php

require_once __DIR__ . '/registrace_validace.php';
require_once __DIR__ . '/sqm_udalosti.php';

/**
 * Overi zarizeni a dokonci zmenu e-mailove adresy.
 *
 * Mozne stavy:
 * changed   - e-mail byl uspesne zmenen
 * invalid   - neplatne vstupni udaje
 * not_found - zadost neexistuje nebo jiz byla zneplatnena
 * wrong_key - nespravne SQM ID nebo registracni klic
 * locked    - dosazen limit peti chybnych pokusu
 * duplicate - nova e-mailova adresa je jiz obsazena
 *
 * Databazove chyby vyvolavaji vyjimku.
 */
function provedZmenuEmailu($spojeni, $token, $sqmId, $regKlic)
{
    if (
        !($spojeni instanceof mysqli) ||
        !is_string($token) ||
        !preg_match('/\A[a-f0-9]{64}\z/D', $token) ||
        !is_string($sqmId) ||
        !is_string($regKlic)
    ) {
        return array('status' => 'invalid');
    }

    $sqmId = normalizujSqmId($sqmId);
    $tokenHash = hash('sha256', $token);

    $spojeni->begin_transaction();

    try {
        // Vyhledame a zamkneme zadost.
        $sql = '
            SELECT
                USER_id,
                novy_email_encrypted,
                novy_email_nonce,
                novy_email_blind_index,
                pocet_pokusu
            FROM SQM_zmeny_emailu
            WHERE token_hash = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException('Priprava zadosti selhala.');
        }

        $stmt->bind_param('s', $tokenHash);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Nacteni zadosti selhalo.');
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->rollback();
            return array('status' => 'not_found');
        }

        $stmt->bind_result(
            $userId,
            $novyEmailEncrypted,
            $novyEmailNonce,
            $novyEmailHmac,
            $pocetPokusu
        );

        $stmt->fetch();
        $stmt->close();

        $userId = (int) $userId;
        $pocetPokusu = (int) $pocetPokusu;

        if ($pocetPokusu >= 5) {
            $spojeni->rollback();
            return array('status' => 'locked');
        }

        // Zamkneme uzivatelsky ucet.
        $sql = '
            SELECT stav_uctu
            FROM SQM_uzivatele
            WHERE USER_id = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException('Priprava uzivatele selhala.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Nacteni uzivatele selhalo.');
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->rollback();
            return array('status' => 'not_found');
        }

        $stmt->bind_result($stavUctu);
        $stmt->fetch();
        $stmt->close();

        if ((int) $stavUctu !== 1) {
            $spojeni->rollback();
            return array('status' => 'not_found');
        }

        // Overime vlastnictvi aktivniho zarizeni.
        $ulozenyHash = null;

        if (
            $sqmId !== false &&
            validujRegistracniKlic($regKlic)
        ) {
            $sql = '
                SELECT reg_key_hash
                FROM SQM_zarizeni
                WHERE USER_id = ?
                  AND SQM_id = ?
                  AND aktivni = 1
                  AND SQM_id LIKE \'0x%\'
                LIMIT 1
                FOR UPDATE
            ';

            $stmt = $spojeni->prepare($sql);

            if ($stmt === false) {
                throw new RuntimeException('Priprava zarizeni selhala.');
            }

            $stmt->bind_param('is', $userId, $sqmId);

            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Nacteni zarizeni selhalo.');
            }

            $stmt->bind_result($nactenyHash);

            if ($stmt->fetch()) {
                $ulozenyHash = $nactenyHash;
            }

            $stmt->close();
        }

        $spravnyKlic = (
            is_string($ulozenyHash) &&
            password_verify($regKlic, $ulozenyHash)
        );

        if (!$spravnyKlic) {
            $pocetPokusu++;

            if ($pocetPokusu >= 5) {
                $sql = '
                    DELETE FROM SQM_zmeny_emailu
                    WHERE USER_id = ?
                ';

                $stav = 'locked';
            } else {
                $sql = '
                    UPDATE SQM_zmeny_emailu
                    SET pocet_pokusu = ?
                    WHERE USER_id = ?
                ';

                $stav = 'wrong_key';
            }

            $stmt = $spojeni->prepare($sql);

            if ($stmt === false) {
                throw new RuntimeException('Priprava pokusu selhala.');
            }

            if ($stav === 'locked') {
                $stmt->bind_param('i', $userId);
            } else {
                $stmt->bind_param('ii', $pocetPokusu, $userId);
            }

            if (!$stmt->execute()) {
                $stmt->close();
                throw new RuntimeException('Zapis pokusu selhal.');
            }

            $stmt->close();

            if (!$spojeni->commit()) {
                throw new RuntimeException('Potvrzeni pokusu selhalo.');
            }

            return array('status' => $stav);
        }

        // Zkontrolujeme obsazeni nove e-mailove adresy.
        $sql = '
            SELECT USER_id
            FROM SQM_uzivatele
            WHERE email_blind_index = ?
            LIMIT 1
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException('Priprava kontroly e-mailu selhala.');
        }

        $stmt->bind_param('s', $novyEmailHmac);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Kontrola e-mailu selhala.');
        }

        $stmt->store_result();
        $obsazeno = ($stmt->num_rows > 0);
        $stmt->close();

        if ($obsazeno) {
            $spojeni->rollback();
            return array('status' => 'duplicate');
        }

        // Provedeme vlastni zmenu e-mailove adresy.
        $sql = '
            UPDATE SQM_uzivatele
            SET
                email_encrypted = ?,
                email_nonce = ?,
                email_blind_index = ?
            WHERE USER_id = ?
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException('Priprava zmeny selhala.');
        }

        $stmt->bind_param(
            'sssi',
            $novyEmailEncrypted,
            $novyEmailNonce,
            $novyEmailHmac,
            $userId
        );

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Zmena e-mailu selhala.');
        }

        $pocetZmen = $stmt->affected_rows;
        $stmt->close();

        if ($pocetZmen !== 1) {
            throw new RuntimeException('Neocekavany pocet zmen.');
        }

        // Zapiseme udalost do historie.
        if (!zapisSqmUdalost(
            $spojeni,
            'email_changed',
            $userId,
            $sqmId
        )) {
            throw new RuntimeException('Zapis udalosti selhal.');
        }

        // Jednorazovou zadost odstranime.
        $sql = '
            DELETE FROM SQM_zmeny_emailu
            WHERE USER_id = ?
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException('Priprava odstraneni selhala.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Odstraneni zadosti selhalo.');
        }

        $pocetSmazanych = $stmt->affected_rows;
        $stmt->close();

        if ($pocetSmazanych !== 1) {
            throw new RuntimeException('Zadost nebyla odstranena.');
        }

        if (!$spojeni->commit()) {
            throw new RuntimeException('Potvrzeni zmeny selhalo.');
        }

        return array('status' => 'changed');

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}
