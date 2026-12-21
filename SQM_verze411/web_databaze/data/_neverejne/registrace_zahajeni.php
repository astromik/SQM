<?php

require_once __DIR__ . '/registrace_validace.php';
require_once __DIR__ . '/registrace_hash.php';

/**
 * Odstrani cekajici registrace, jejichz patnactiminutova
 * platnost jiz vyprsela.
 *
 * Vraci true pri uspechu, jinak vyvola vyjimku.
 */
function odstranProsleRegistrace($spojeni)
{
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    $sql = '
        DELETE FROM SQM_registrace
        WHERE cas_expirace <= UTC_TIMESTAMP()
    ';

    $vysledek = $spojeni->query($sql);

    if ($vysledek === false) {
        throw new RuntimeException(
            'Odstraneni proslych registraci selhalo.'
        );
    }

    return true;
}



/**
 * Zjisti, zda jiz existuje uzivatel s danym e-mailem.
 */
function existujeRegistrovanyEmail($spojeni, $emailBlindIndex)
{
    $sql = '
        SELECT USER_id
        FROM SQM_uzivatele
        WHERE email_blind_index = ?
        LIMIT 1
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava kontroly e-mailu selhala.'
        );
    }

    $stmt->bind_param('s', $emailBlindIndex);

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Kontrola e-mailu selhala.'
        );
    }

    $stmt->store_result();
    $existuje = ($stmt->num_rows > 0);
    $stmt->close();

    return $existuje;
}

/**
 * Zjisti, zda jiz existuje registrovane zarizeni.
 */
function existujeRegistrovaneSqmId($spojeni, $sqmId)
{
    $sql = '
        SELECT inx
        FROM SQM_zarizeni
        WHERE SQM_id = ?
        LIMIT 1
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
    $existuje = ($stmt->num_rows > 0);
    $stmt->close();

    return $existuje;
}




/**
 * Zjisti, zda jiz existuje cekajici registrace
 * se stejnym e-mailem nebo SQM ID.
 */
function existujeCekajiciRegistrace(
    $spojeni,
    $emailBlindIndex,
    $sqmId
) {
    $sql = '
        SELECT registrace_id
        FROM SQM_registrace
        WHERE email_blind_index = ?
           OR SQM_id = ?
        LIMIT 1
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Priprava kontroly cekajici registrace selhala.'
        );
    }

    $stmt->bind_param(
        'ss',
        $emailBlindIndex,
        $sqmId
    );

    if (!$stmt->execute()) {
        $stmt->close();

        throw new RuntimeException(
            'Kontrola cekajici registrace selhala.'
        );
    }

    $stmt->store_result();
    $existuje = ($stmt->num_rows > 0);
    $stmt->close();

    return $existuje;
}



/**
 * Zvaliduje a pripravi udaje pro zahajeni registrace.
 *
 * Pri neuspechu vraci valid=false a seznam chyb.
 * Pri uspechu vraci valid=true a normalizovane udaje.
 */
function pripravUdajeRegistrace(
    $email,
    $heslo,
    $sqmId,
    $regKlic
) {
    return validujRegistracniUdaje(
        $email,
        $heslo,
        $sqmId,
        $regKlic
    );
}



/**
 * Pripravi bezpecne hodnoty pro ulozeni cekajici registrace.
 * Zatim nic nezapisuje do databaze.
 */
function pripravBezpecneUdajeRegistrace($udaje, $kod)
{
    if (
        !is_array($udaje) ||
        !isset($udaje['valid']) ||
        $udaje['valid'] !== true ||
        !isset($udaje['data']) ||
        !is_array($udaje['data'])
    ) {
        throw new InvalidArgumentException(
            'Registracni udaje nebyly validovany.'
        );
    }

    $data = $udaje['data'];

    if (
        !isset(
            $data['email'],
            $data['heslo'],
            $data['SQM_id'],
            $data['reg_klic']
        )
    ) {
        throw new InvalidArgumentException(
            'V registracnich udajich neco chybi.'
        );
    }

    if (!is_string($kod) || !preg_match('/^[0-9]{6}$/', $kod)) {
        throw new InvalidArgumentException(
            'Neplatny overovaci kod.'
        );
    }

    $email = zasifrujEmail($data['email']);

    return array(
        'email' => $data['email'],
        'overovaci_kod' => $kod,
        'email_encrypted' => $email['email_encrypted'],
        'email_nonce' => $email['email_nonce'],
        'email_blind_index' => vypocitejEmailHmac($data['email']),
        'password_hash' => vytvorHashHesla($data['heslo']),
        'reg_key_hash' => vytvorHashRegistracnihoKlice($data['reg_klic']),
        'SQM_id' => $data['SQM_id'],
        'overovaci_kod_hash' => vypocitejOverovaciKodHmac($kod)
    );
}





/**
 * Ulozi novou cekajici registraci do databaze.
 *
 * E-mailovy kod se do databaze uklada pouze jako HMAC.
 * Funkce zatim neodesila e-mail.
 */

function ulozCekajiciRegistraci(
    $spojeni,
    $sessionId,
    $bezpecneUdaje
) {
    if (!($spojeni instanceof mysqli)) {
        throw new InvalidArgumentException(
            'Neplatne databazove spojeni.'
        );
    }

    if (!is_string($sessionId) || $sessionId === '') {
        throw new InvalidArgumentException(
            'Neplatny identifikator session.'
        );
    }

    if (!is_array($bezpecneUdaje)) {
        throw new InvalidArgumentException(
            'Neplatne bezpecne udaje.'
        );
    }

    $povinnaPole = array(
        'email_encrypted',
        'email_nonce',
        'email_blind_index',
        'password_hash',
        'reg_key_hash',
        'SQM_id',
        'overovaci_kod_hash'
    );

    foreach ($povinnaPole as $pole) {
        if (
            !isset($bezpecneUdaje[$pole]) ||
            !is_string($bezpecneUdaje[$pole])
        ) {
            throw new InvalidArgumentException(
                'Chybi povinna bezpecna hodnota.'
            );
        }
    }

    $registraceId = vytvorRegistracniId();
    $sessionHash = vypocitejSessionHmac($sessionId);

    // Token vlastni rezervace prvniho odeslani.
    $odesilaniToken = random_bytes(16);

    odstranProsleRegistrace($spojeni);

    $spojeni->begin_transaction();

    try {
        if (
            existujeRegistrovanyEmail(
                $spojeni,
                $bezpecneUdaje['email_blind_index']
            )
        ) {
            $spojeni->rollback();
            return array('status' => 'duplicate');
        }

        if (
            existujeRegistrovaneSqmId(
                $spojeni,
                $bezpecneUdaje['SQM_id']
            )
        ) {
            $spojeni->rollback();
            return array('status' => 'duplicate');
        }

        if (
            existujeCekajiciRegistrace(
                $spojeni,
                $bezpecneUdaje['email_blind_index'],
                $bezpecneUdaje['SQM_id']
            )
        ) {
            $spojeni->rollback();
            return array('status' => 'duplicate');
        }

        $sql = '
            INSERT INTO SQM_registrace (
                registrace_id,
                session_hash,
                email_encrypted,
                email_nonce,
                email_blind_index,
                password_hash,
                reg_key_hash,
                SQM_id,
                overovaci_kod_hash,
                cas_expirace,
                cas_posledniho_odeslani,
                pocet_odeslanych_emailu,
                odesilani_probiha,
                odesilani_token
            ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?,
                UTC_TIMESTAMP() + INTERVAL 15 MINUTE,
                UTC_TIMESTAMP(),
                1,
                1,
                ?
            )        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava zapisu registrace selhala.'
            );
        }

        $stmt->bind_param(
            'ssssssssss',
            $registraceId,
            $sessionHash,
            $bezpecneUdaje['email_encrypted'],
            $bezpecneUdaje['email_nonce'],
            $bezpecneUdaje['email_blind_index'],
            $bezpecneUdaje['password_hash'],
            $bezpecneUdaje['reg_key_hash'],
            $bezpecneUdaje['SQM_id'],
            $bezpecneUdaje['overovaci_kod_hash'],
            $odesilaniToken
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
                'Zapis cekajici registrace selhal.'
            );
        }

        $stmt->close();
        $spojeni->commit();

        return array(
            'status' => 'created',
            'registrace_id' => $registraceId,
            'odesilani_token' => $odesilaniToken
        );

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }
}



/**
 * Pripravi overovaci e-mail pro cekajici registraci.
 *
 * Vraci adresata, predmet, HTML a textovou verzi zpravy.
 * E-mail zatim neodesila.
 */
function pripravEmailCekajiciRegistrace($bezpecneUdaje)
{
    if (
        !is_array($bezpecneUdaje) ||
        !isset(
            $bezpecneUdaje['email'],
            $bezpecneUdaje['overovaci_kod']
        ) ||
        !is_string($bezpecneUdaje['email']) ||
        !is_string($bezpecneUdaje['overovaci_kod'])
    ) {
        throw new InvalidArgumentException(
            'Chybi udaje pro overovaci e-mail.'
        );
    }

    if (
        !preg_match(
            '/^[0-9]{6}$/',
            $bezpecneUdaje['overovaci_kod']
        )
    ) {
        throw new InvalidArgumentException(
            'Neplatny overovaci kod.'
        );
    }

    return array(
        'prijemce' => $bezpecneUdaje['email'],
        'predmet' => 'Ověření e-mailové adresy',
        'html' => pripravOverovaciEmail(
            $bezpecneUdaje['overovaci_kod']
        ),
        'text' => pripravOverovaciEmailText(
            $bezpecneUdaje['overovaci_kod']
        )
    );
}



/**
 * Odesle overovaci e-mail cekajici registrace.
 *
 * Pri uspechu vraci true, pri chybe vyvola vyjimku.
 */
function odesliEmailCekajiciRegistrace($bezpecneUdaje)
{
    $email = pripravEmailCekajiciRegistrace(
        $bezpecneUdaje
    );

    try {
        $uspech = odesliEmail(
            $email['prijemce'],
            $email['predmet'],
            $email['html'],
            $email['text']
        );
    } catch (Throwable $e) {
        error_log(
            'SQM: Odeslani overovaciho e-mailu vyvolalo chybu.'
        );

        throw new RuntimeException(
            'Overovaci e-mail se nepodarilo odeslat.'
        );
    }

    if ($uspech !== true) {
        error_log(
            'SQM: Mailgun nepotvrdil odeslani overovaciho e-mailu.'
        );

        throw new RuntimeException(
            'Overovaci e-mail se nepodarilo odeslat.'
        );
    }

    return true;
}




/**
 * Zpracuje zahajeni nove registrace.
 *
 * Pripravi udaje, ulozi cekajici registraci a pri uspechu
 * odesle overovaci e-mail se stejnym kodem.
 *
 * Pri duplicite e-mail neposila.
 */

function zahajRegistraci(
    $spojeni,
    $sessionId,
    $email,
    $heslo,
    $sqmId,
    $regKlic
) {
    $udaje = pripravUdajeRegistrace(
        $email,
        $heslo,
        $sqmId,
        $regKlic
    );

    if (!$udaje['valid']) {
        return array(
            'status' => 'invalid',
            'errors' => $udaje['errors']
        );
    }

    $kod = vygenerujOverovaciKod();

    $bezpecneUdaje = pripravBezpecneUdajeRegistrace(
        $udaje,
        $kod
    );

    $vysledek = ulozCekajiciRegistraci(
        $spojeni,
        $sessionId,
        $bezpecneUdaje
    );

    if (
        !isset($vysledek['status']) ||
        $vysledek['status'] !== 'created'
    ) {
        return $vysledek;
    }

    $registraceId = $vysledek['registrace_id'];
    $odesilaniToken = $vysledek['odesilani_token'];
    $sessionHash = vypocitejSessionHmac($sessionId);

    try {
        odesliEmailCekajiciRegistrace($bezpecneUdaje);
    } catch (Throwable $e) {
        /*
         * Rezervaci uvolnime pouze tehdy, pokud stale
         * patri tomuto konkretnimu pokusu.
         */
        try {
            $reset = $spojeni->prepare(
                'UPDATE SQM_registrace
                 SET odesilani_probiha = 0,
                     odesilani_token = NULL
                 WHERE registrace_id = ?
                   AND session_hash = ?
                   AND odesilani_probiha = 1
                   AND odesilani_token = ?'
            );

            if ($reset !== false) {
                $reset->bind_param(
                    'sss',
                    $registraceId,
                    $sessionHash,
                    $odesilaniToken
                );

                $reset->execute();
                $reset->close();
            }
        } catch (Throwable $chybaResetu) {
            error_log(
                'SQM: Nepodarilo se uvolnit rezervaci prvniho odeslani.'
            );
        }

        error_log(
            'SQM: Prvni overovaci e-mail se nepodarilo odeslat.'
        );

        return array(
            'status' => 'email_failed',
            'registrace_id' => $registraceId
        );
    }

    /*
     * Mailgun prijal pozadavek.
     * Pred uvolnenim rezervace overime vlastnictvi tokenu.
     */
    try {
        $spojeni->begin_transaction();

        $sql = '
            SELECT
                odesilani_probiha,
                odesilani_token,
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
                'Priprava kontroly prvniho odeslani selhala.'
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
                'Kontrola prvniho odeslani selhala.'
            );
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->commit();

            return array('status' => 'not_found');
        }

        $stmt->bind_result(
            $odesilaniProbiha,
            $aktualniToken,
            $jeProsla
        );

        $stmt->fetch();
        $stmt->close();

        if ((int) $jeProsla === 1) {
            $delete = $spojeni->prepare(
                'DELETE FROM SQM_registrace
                 WHERE registrace_id = ?
                   AND session_hash = ?'
            );

            if ($delete === false) {
                throw new RuntimeException(
                    'Priprava odstraneni prosle registrace selhala.'
                );
            }

            $delete->bind_param(
                'ss',
                $registraceId,
                $sessionHash
            );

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

        /*
         * Pokud token uz nepatri tomuto pokusu,
         * nesmime menit stav novější rezervace.
         */
        if (
            (int) $odesilaniProbiha !== 1 ||
            !is_string($aktualniToken) ||
            !hash_equals($odesilaniToken, $aktualniToken)
        ) {
            $spojeni->commit();

            return array('status' => 'sending');
        }

        $update = $spojeni->prepare(
            'UPDATE SQM_registrace
             SET odesilani_probiha = 0,
                 odesilani_token = NULL
             WHERE registrace_id = ?
               AND session_hash = ?
               AND odesilani_probiha = 1
               AND odesilani_token = ?'
        );

        if ($update === false) {
            throw new RuntimeException(
                'Priprava uvolneni prvniho odeslani selhala.'
            );
        }

        $update->bind_param(
            'sss',
            $registraceId,
            $sessionHash,
            $odesilaniToken
        );

        if (!$update->execute()) {
            $update->close();

            throw new RuntimeException(
                'Uvolneni prvniho odeslani selhalo.'
            );
        }

        if ($update->affected_rows !== 1) {
            $update->close();

            throw new RuntimeException(
                'Rezervaci prvniho odeslani se nepodarilo uvolnit.'
            );
        }

        $update->close();
        $spojeni->commit();

    } catch (Throwable $e) {
        $spojeni->rollback();

        /*
         * E-mail mohl byt prijat.
         * Pri chybe databaze rezervaci neuvolnujeme
         * bez overeni vlastnictvi.
         */
        error_log(
            'SQM: Prvni e-mail byl prijat sluzbou Mailgun, '
            . 'ale rezervaci odeslani se nepodarilo uvolnit.'
        );

        return array(
            'status' => 'email_failed',
            'registrace_id' => $registraceId
        );
    }

    return array(
        'status' => 'created',
        'registrace_id' => $registraceId
    );
}




/**
 * Znovu odesle overovaci kod cekajici registrace.
 *
 * Novy kod se aktivuje az po potvrzeni prijeti e-mailu
 * sluzbou Mailgun.
 *
 * Ochrany:
 * - vazba na puvodni PHP session,
 * - kontrola expirace registrace,
 * - minimalni interval 60 sekund,
 * - ochrana proti soubeznemu odesilani,
 * - obnova preruseneho odesilani po 60 sekundach.
 *
 * Pri chybe odeslani zustava puvodni kod a expirace zachovana.
 * Pri chybe aktivace noveho kodu zustane odesilani rezervovane,
 * aby bylo mozne pozdeji bezpecne provest obnovovaci pokus.
 */

function znovuOdesliOverovaciEmail(
    $spojeni,
    $sessionId,
    $registraceId
) {
    if (
        !($spojeni instanceof mysqli) ||
        !is_string($sessionId) ||
        $sessionId === '' ||
        !is_string($registraceId) ||
        strlen($registraceId) !== 16
    ) {
        return array('status' => 'invalid');
    }

    $sessionHash = vypocitejSessionHmac($sessionId);

    /*
     * FAZE 1:
     * Zamkneme registraci, zkontrolujeme stav
     * a rezervujeme novy pokus vlastnim tokenem.
     */
    $spojeni->begin_transaction();

    try {
        $sql = '
            SELECT
                email_encrypted,
                email_nonce,
                odesilani_probiha,
                odesilani_token,
                pocet_odeslanych_emailu,
                UTC_TIMESTAMP() >= cas_expirace AS je_prosla,
                TIMESTAMPDIFF(
                    SECOND,
                    cas_posledniho_odeslani,
                    UTC_TIMESTAMP()
                ) AS vek_odeslani
            FROM SQM_registrace
            WHERE registrace_id = ?
              AND session_hash = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava opakovaneho odeslani selhala.'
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
                'Nacteni registrace pro odeslani selhalo.'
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
                    $odesilaniProbiha,
                    $puvodniToken,
                    $pocetOdeslanychEmailu,
                    $jeProsla,
                    $vekOdeslani
                );



        $stmt->fetch();
        $stmt->close();

        if ((int) $jeProsla === 1) {
            $delete = $spojeni->prepare(
                'DELETE FROM SQM_registrace
                 WHERE registrace_id = ?
                   AND session_hash = ?'
            );

            if ($delete === false) {
                throw new RuntimeException(
                    'Priprava odstraneni prosle registrace selhala.'
                );
            }

            $delete->bind_param(
                'ss',
                $registraceId,
                $sessionHash
            );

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

        $vek = (int) $vekOdeslani;

        if (
            (int) $odesilaniProbiha === 1 &&
            $vek < 60
        ) {
            $spojeni->commit();

            return array('status' => 'sending');
        }

        if (
            (int) $odesilaniProbiha !== 1 &&
            $vek < 60
        ) {
            $spojeni->commit();

            return array('status' => 'cooldown');
        }

        if ((int)$pocetOdeslanychEmailu >= 5) {
            $spojeni->commit();

            return array('status' => 'email_limit');
        }

        /*
         * Vytvorime novy token. Tim predchozi pokus
         * ztrati pravo menit stav registrace.
         */
        $novyToken = random_bytes(16);

        $update = $spojeni->prepare(
            'UPDATE SQM_registrace
             SET odesilani_probiha = 1,
                 odesilani_token = ?,
                 cas_posledniho_odeslani = UTC_TIMESTAMP(),
                 pocet_odeslanych_emailu =
                     pocet_odeslanych_emailu + 1
             WHERE registrace_id = ?
               AND session_hash = ?
               AND pocet_odeslanych_emailu < 5'
        );

        if ($update === false) {
            throw new RuntimeException(
                'Priprava rezervace odeslani selhala.'
            );
        }

        $update->bind_param(
            'sss',
            $novyToken,
            $registraceId,
            $sessionHash
        );

        if (!$update->execute()) {
            $update->close();

            throw new RuntimeException(
                'Rezervace odeslani selhala.'
            );
        }

        if ($update->affected_rows !== 1) {
            $update->close();

            throw new RuntimeException(
                'Rezervaci odeslani se nepodarilo potvrdit.'
            );
        }

        $update->close();
        $spojeni->commit();

    } catch (Throwable $e) {
        $spojeni->rollback();
        throw $e;
    }

    /*
     * FAZE 2:
     * Mimo transakci odesleme novy kod.
     */
    try {
        $email = desifrujEmail(
            $emailEncrypted,
            $emailNonce
        );

        $kod = vygenerujOverovaciKod();

        odesliEmailCekajiciRegistrace(
            array(
                'email' => $email,
                'overovaci_kod' => $kod
            )
        );

    } catch (Throwable $e) {
        /*
         * Rezervaci uvolnime pouze tehdy, pokud token
         * stale patri tomuto pokusu.
         */
        try {


        $reset = $spojeni->prepare(
            'UPDATE SQM_registrace
             SET odesilani_probiha = 0,
                 odesilani_token = NULL
             WHERE registrace_id = ?
               AND session_hash = ?
               AND odesilani_probiha = 1
               AND odesilani_token = ?'
        );


            if ($reset !== false) {
                $reset->bind_param(
                    'sss',
                    $registraceId,
                    $sessionHash,
                    $novyToken
                );

                $reset->execute();
                $reset->close();
            }
        } catch (Throwable $chybaResetu) {
            error_log(
                'SQM: Nepodarilo se uvolnit rezervaci opakovaneho odeslani.'
            );
        }

        error_log(
            'SQM: Opakovane odeslani overovaciho e-mailu selhalo.'
        );

        return array('status' => 'email_failed');
    }

    /*
     * FAZE 3:
     * Aktivujeme kod pouze tehdy, pokud rezervaci
     * stale vlastni tento pokus.
     */
    $novyKodHmac = vypocitejOverovaciKodHmac($kod);

    $spojeni->begin_transaction();

    try {
        $sql = '
            SELECT
                UTC_TIMESTAMP() >= cas_expirace AS je_prosla,
                odesilani_probiha,
                odesilani_token
            FROM SQM_registrace
            WHERE registrace_id = ?
              AND session_hash = ?
            LIMIT 1
            FOR UPDATE
        ';

        $stmt = $spojeni->prepare($sql);

        if ($stmt === false) {
            throw new RuntimeException(
                'Priprava potvrzeni odeslani selhala.'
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
                'Kontrola registrace po odeslani selhala.'
            );
        }

        $stmt->store_result();

        if ($stmt->num_rows !== 1) {
            $stmt->close();
            $spojeni->commit();

            return array('status' => 'not_found');
        }

        $stmt->bind_result(
            $jeProsla,
            $odesilaniProbiha,
            $aktualniToken
        );

        $stmt->fetch();
        $stmt->close();

        if ((int) $jeProsla === 1) {
            $delete = $spojeni->prepare(
                'DELETE FROM SQM_registrace
                 WHERE registrace_id = ?
                   AND session_hash = ?'
            );

            if ($delete === false) {
                throw new RuntimeException(
                    'Priprava odstraneni prosle registrace selhala.'
                );
            }

            $delete->bind_param(
                'ss',
                $registraceId,
                $sessionHash
            );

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

        if (
            (int) $odesilaniProbiha !== 1 ||
            !is_string($aktualniToken) ||
            !hash_equals($novyToken, $aktualniToken)
        ) {
            $spojeni->commit();

            return array('status' => 'sending');
        }

        $update = $spojeni->prepare(
            'UPDATE SQM_registrace
             SET overovaci_kod_hash = ?,
                 pocet_chybnych_pokusu = 0,
                 cas_expirace = UTC_TIMESTAMP() + INTERVAL 15 MINUTE,
                 odesilani_probiha = 0,
                 odesilani_token = NULL
             WHERE registrace_id = ?
               AND session_hash = ?
               AND odesilani_probiha = 1
               AND odesilani_token = ?'
        );

        if ($update === false) {
            throw new RuntimeException(
                'Priprava aktivace noveho kodu selhala.'
            );
        }

        $update->bind_param(
            'ssss',
            $novyKodHmac,
            $registraceId,
            $sessionHash,
            $novyToken
        );

        if (!$update->execute()) {
            $update->close();

            throw new RuntimeException(
                'Aktivace noveho kodu selhala.'
            );
        }

        if ($update->affected_rows !== 1) {
            $update->close();

            throw new RuntimeException(
                'Novy overovaci kod nebyl jednoznacne aktivovan.'
            );
        }

        $update->close();
        $spojeni->commit();

        return array('status' => 'sent');

    } catch (Throwable $e) {
        $spojeni->rollback();

        /*
         * Rezervaci zamerne neuvolnujeme.
         * E-mail mohl byt prijat. Po 60 sekundach
         * lze rezervaci prevzit novym pokusem.
         */
        error_log(
            'SQM: E-mail byl odeslan, '
            . 'ale aktivace noveho kodu selhala.'
        );

        throw $e;
    }
}
