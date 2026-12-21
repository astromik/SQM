<?php

require_once __DIR__ . '/registrace_hash.php';

/**
 * Zrusi cekajici registraci vazanou na danou session.
 *
 * Vysledky:
 * cancelled - registrace byla odstranena
 * not_found - odpovidajici registrace neexistuje
 * invalid   - neplatne vstupni udaje
 */
function zrusCekajiciRegistraci(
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

    $sql = '
        DELETE FROM SQM_registrace
        WHERE registrace_id = ?
          AND session_hash = ?
        LIMIT 1
    ';

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit zruseni registrace.'
        );
    }

    try {
        $stmt->bind_param(
            'ss',
            $registraceId,
            $sessionHash
        );

        if (!$stmt->execute()) {
            throw new RuntimeException(
                'Nepodarilo se zrusit cekajici registraci.'
            );
        }

        $pocetSmazanych = $stmt->affected_rows;

    } finally {
        $stmt->close();
    }

    if ($pocetSmazanych === 1) {
        return array('status' => 'cancelled');
    }

    return array('status' => 'not_found');
}

