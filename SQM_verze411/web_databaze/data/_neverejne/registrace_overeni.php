<?php

require_once __DIR__ . '/registrace_hash.php';
require_once __DIR__ . '/sqm_udalosti.php';

/**
 * Overi e-mailovy kod a pri uspechu dokonci registraci.
 *
 * Mozne vysledky:
 * completed  - ucet a zarizeni byly vytvoreny
 * invalid    - neplatne vstupni udaje
 * not_found  - registrace neexistuje pro danou session
 * expired    - platnost registrace vyprsela
 * wrong_code - nespravny kod
 * locked     - byl dosazen limit chybnych pokusu
 * duplicate  - e-mail nebo SQM ID jiz existuje
 * sending   - prave probiha odesilani overovaciho e-mailu
 *
 * Vsechny zmeny pri uspesnem dokonceni jsou atomicke.
 */
function dokoncitRegistraciOverenimKodu(
    $spojeni,
    $sessionId,
    $registraceId,
    $kod
) {
    if (
        !($spojeni instanceof mysqli) ||
        !is_string($sessionId) ||
        $sessionId === '' ||
        !is_string($registraceId) ||
        strlen($registraceId) !== 16 ||
        !is_string($kod) ||
        !preg_match('/^[0-9]{6}$/', $kod)
    ) {
        return array('status' => 'invalid');
    }

    $maxPocetPokusu = 5;
    $sessionHash = vypocitejSessionHmac($sessionId);
    $kodHmac = vypocitejOverovaciKodHmac($kod);

    $spojeni->begin_transaction();

    try {

    $sql = '
        SELECT
            email_encrypted,
            email_nonce,
            email_blind_index,
            password_hash,
            reg_key_hash,
            SQM_id,
            overovaci_kod_hash,
            pocet_chybnych_pokusu,
            odesilani_probiha,
            UTC_TIMESTAMP() >= cas_expirace AS je_prosla
        FROM SQM_registrace
        WHERE registrace_id = ?
          AND session_hash = ?
        LIMIT 1
        FOR UPDATE
    ';




        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava nacteni registrace selhala.'
            );
        }

        $stmt->bind_param(
            'ss',
            $registraceId,
            $sessionHash
        );

        if (!$stmt->execute()) {
            $stmt->close();

            throw new RuntimeException(
                'Nacteni cekajici registrace selhalo.'
            );
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->commit();

            return array('status' => 'not_found');
        }



      $stmt->bind_result(
          $emailEncrypted,
          $emailNonce,
          $emailBlindIndex,
          $passwordHash,
          $regKeyHash,
          $sqmId,
          $ulozenyKodHmac,
          $pocetChybnychPokusu,
          $odesilaniProbiha,
          $jeProsla
      );



      $stmt->fetch();
      $stmt->close();

      if ((int) $odesilaniProbiha === 1) {
          $spojeni->commit();

          return array('status' => 'sending');
      }



        if ((int) $jeProsla === 1) {
            $delete = $spojeni->prepare(
                'DELETE FROM SQM_registrace
                 WHERE registrace_id = ?'
            );

            if ($delete === false) {
                throw new RuntimeException(
                    'Priprava odstraneni prosle registrace selhala.'
                );
            }

            $delete->bind_param('s', $registraceId);

            if (!$delete->execute()) {
                $delete->close();

                throw new RuntimeException(
                    'Odstraneni prosle registrace selhalo.'
                );
            }

            $delete->close();
            $spojeni->commit();

            return array('status' => 'expired');
        }

        if ((int) $pocetChybnychPokusu >= $maxPocetPokusu) {
            $delete = $spojeni->prepare(
                'DELETE FROM SQM_registrace
                 WHERE registrace_id = ?'
            );

            if ($delete === false) {
                throw new RuntimeException(
                    'Priprava zneplatneni registrace selhala.'
                );
            }

            $delete->bind_param('s', $registraceId);

            if (!$delete->execute()) {
                $delete->close();

                throw new RuntimeException(
                    'Zneplatneni registrace selhalo.'
                );
            }

            $delete->close();
            $spojeni->commit();

            return array('status' => 'locked');
        }

        if (!hash_equals($ulozenyKodHmac, $kodHmac)) {
            $novyPocetPokusu = (int) $pocetChybnychPokusu + 1;

            if ($novyPocetPokusu >= $maxPocetPokusu) {
                $delete = $spojeni->prepare(
                    'DELETE FROM SQM_registrace
                     WHERE registrace_id = ?'
                );

                if ($delete === false) {
                    throw new RuntimeException(
                        'Priprava zneplatneni registrace selhala.'
                    );
                }

                $delete->bind_param('s', $registraceId);

                if (!$delete->execute()) {
                    $delete->close();

                    throw new RuntimeException(
                        'Zneplatneni registrace selhalo.'
                    );
                }

                $delete->close();
                $spojeni->commit();

                return array('status' => 'locked');
            }

            $update = $spojeni->prepare(
                'UPDATE SQM_registrace
                 SET pocet_chybnych_pokusu = ?
                 WHERE registrace_id = ?'
            );

            if ($update === false) {
                throw new RuntimeException(
                    'Priprava zaznamu chybneho pokusu selhala.'
                );
            }

            $update->bind_param(
                'is',
                $novyPocetPokusu,
                $registraceId
            );

            if (!$update->execute()) {
                $update->close();

                throw new RuntimeException(
                    'Zaznam chybneho pokusu selhal.'
                );
            }

            $update->close();
            $spojeni->commit();

            return array('status' => 'wrong_code');
        }

        /*
         * Kod je spravny. Nyni vytvorime uzivatele.
         * Pripadne kolize unikatnich indexu se odmitnou.
         */
        $insertUser = $spojeni->prepare(
            'INSERT INTO SQM_uzivatele (
                email_encrypted,
                email_nonce,
                email_blind_index,
                password_hash
            ) VALUES (?, ?, ?, ?)'
        );

        if ($insertUser === false) {
            throw new RuntimeException(
                'Priprava vytvoreni uzivatele selhala.'
            );
        }

        $insertUser->bind_param(
            'ssss',
            $emailEncrypted,
            $emailNonce,
            $emailBlindIndex,
            $passwordHash
        );

        try {
            $uspech = $insertUser->execute();
        } catch (mysqli_sql_exception $e) {
            $kodChyby = (int) $e->getCode();
            $insertUser->close();

            if ($kodChyby === 1062) {
                $spojeni->rollback();

                return array('status' => 'duplicate');
            }

            throw $e;
        }

        if (!$uspech) {
            $kodChyby = (int) $insertUser->errno;
            $insertUser->close();

            if ($kodChyby === 1062) {
                $spojeni->rollback();

                return array('status' => 'duplicate');
            }

            throw new RuntimeException(
                'Vytvoreni uzivatele selhalo.'
            );
        }

        $insertUser->close();
        $userId = (int) $spojeni->insert_id;

        /*
         * Prirazeni zarizeni novemu uzivateli.
         */
        $insertDevice = $spojeni->prepare(
            'INSERT INTO SQM_zarizeni (SQM_id, USER_id, reg_key_hash)
             VALUES (?, ?, ?)'
        );

        if ($insertDevice === false) {
            throw new RuntimeException(
                'Priprava prirazeni zarizeni selhala.'
            );
        }

        $insertDevice->bind_param(
            'sis',
            $sqmId,
            $userId,
            $regKeyHash
        );

        try {
            $uspech = $insertDevice->execute();
        } catch (mysqli_sql_exception $e) {
            $kodChyby = (int) $e->getCode();
            $insertDevice->close();

            if ($kodChyby === 1062) {
                $spojeni->rollback();

                return array('status' => 'duplicate');
            }

            throw $e;
        }

        if (!$uspech) {
            $kodChyby = (int) $insertDevice->errno;
            $insertDevice->close();

            if ($kodChyby === 1062) {
                $spojeni->rollback();

                return array('status' => 'duplicate');
            }

            throw new RuntimeException(
                'Prirazeni zarizeni selhalo.'
            );
        }

        $insertDevice->close();

        /*
         * Spotrebovani cekajici registrace.
         */
        $deletePending = $spojeni->prepare(
            'DELETE FROM SQM_registrace
             WHERE registrace_id = ?
               AND session_hash = ?'
        );

        if ($deletePending === false) {
            throw new RuntimeException(
                'Priprava dokonceni registrace selhala.'
            );
        }

        $deletePending->bind_param(
            'ss',
            $registraceId,
            $sessionHash
        );

        if (!$deletePending->execute()) {
            $deletePending->close();

            throw new RuntimeException(
                'Spotrebovani cekajici registrace selhalo.'
            );
        }

        if ($deletePending->affected_rows !== 1) {
            $deletePending->close();

            throw new RuntimeException(
                'Cekajici registrace nebyla jednoznacne spotrebovana.'
            );
        }

        $deletePending->close();

        /*
         * Zaznam registrace prvniho zarizeni
         * noveho uzivatele.
         */
        if (!zapisSqmUdalost(
            $spojeni,
            'user_registered',
            $userId,
            $sqmId
        )) {
            throw new RuntimeException(
                'Zapis udalosti registrace zarizeni selhal.'
            );
        }

        $spojeni->commit();

        return array(
            'status' => 'completed',
            'USER_id' => $userId
        );

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}
