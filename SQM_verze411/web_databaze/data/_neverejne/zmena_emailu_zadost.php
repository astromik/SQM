<?php

require_once __DIR__ . '/email_crypto.php';

/**
 * Založí žádost o zmìnu e-mailové adresy.
 *
 * Výsledky:
 * created       - žádost byla vytvoøena
 * invalid       - neplatné vstupní údaje
 * not_found     - uživatel neexistuje
 * same_email    - nová adresa je shodná se souèasnou
 * email_used    - nová adresa je již registrována
 * already_exists - uživatel již má rozpracovanou žádost
 * error         - databázová nebo jiná interní chyba
 *
 * Pøi úspìchu vrací také jednorázový token.
 */
function zalozZadostZmenyEmailu($spojeni, $userId, $novyEmail)
{
    if (
        !($spojeni instanceof mysqli) ||
        !is_int($userId) ||
        $userId <= 0 ||
        !is_string($novyEmail)
    ) {
        return array('stav' => 'invalid');
    }

    try {
        $novyEmail = normalizujEmail($novyEmail);
        $novyHmac = vypocitejEmailHmac($novyEmail);
    } catch (InvalidArgumentException $e) {
        return array('stav' => 'invalid');
    } catch (Throwable $e) {
        error_log('SQM: Chyba pøípravy zmìny e-mailu.');
        return array('stav' => 'error');
    }

    try {
        // Ovìøení existence uživatele a jeho souèasného e-mailu.
        $sql = "
            SELECT email_blind_index
            FROM SQM_uzivatele
            WHERE USER_id = ?
            LIMIT 1
        ";

        $stmt = $spojeni->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Chyba pøípravy dotazu.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Chyba dotazu.');
        }

        $stmt->bind_result($puvodniHmac);
        $nalezen = $stmt->fetch();
        $stmt->close();

        if (!$nalezen) {
            return array('stav' => 'not_found');
        }

        if (hash_equals($puvodniHmac, $novyHmac)) {
            return array('stav' => 'same_email');
        }

        // Kontrola již registrované nové adresy.
        $sql = "
            SELECT USER_id
            FROM SQM_uzivatele
            WHERE email_blind_index = ?
            LIMIT 1
        ";

        $stmt = $spojeni->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Chyba pøípravy dotazu.');
        }

        $stmt->bind_param('s', $novyHmac);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Chyba dotazu.');
        }

        $stmt->bind_result($existujiciUserId);
        $nalezen = $stmt->fetch();
        $stmt->close();

        if ($nalezen) {
            return array('stav' => 'email_used');
        }

        // Kontrola existující rozpracované žádosti.
        $sql = "
            SELECT USER_id
            FROM SQM_zmeny_emailu
            WHERE USER_id = ?
            LIMIT 1
        ";

        $stmt = $spojeni->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Chyba pøípravy dotazu.');
        }

        $stmt->bind_param('i', $userId);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException('Chyba dotazu.');
        }

        $stmt->bind_result($existujiciZadost);
        $nalezen = $stmt->fetch();
        $stmt->close();

        if ($nalezen) {
            return array('stav' => 'already_exists');
        }

        // Zašifrování nové adresy.
        $sifrovaneUdaje = zasifrujEmail($novyEmail);

        // Náhodný token o délce 32 bajtù.
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);

        // Uložení nové žádosti.
        $sql = "
            INSERT INTO SQM_zmeny_emailu (
                USER_id,
                novy_email_encrypted,
                novy_email_nonce,
                novy_email_blind_index,
                token_hash
            )
            VALUES (?, ?, ?, ?, ?)
        ";

        $stmt = $spojeni->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Chyba pøípravy dotazu.');
        }

        $stmt->bind_param(
            'issss',
            $userId,
            $sifrovaneUdaje['email_encrypted'],
            $sifrovaneUdaje['email_nonce'],
            $novyHmac,
            $tokenHash
        );

        $uspech = $stmt->execute();
        $stmt->close();

        if (!$uspech) {
            throw new RuntimeException('Žádost se nepodaøilo uložit.');
        }

        return array(
            'stav' => 'created',
            'token' => $token
        );

    } catch (Throwable $e) {
        error_log(
            'SQM: Nepodaøilo se založit žádost o zmìnu e-mailu: ' .
            $e->getMessage()
        );

        return array('stav' => 'error');
    }
}