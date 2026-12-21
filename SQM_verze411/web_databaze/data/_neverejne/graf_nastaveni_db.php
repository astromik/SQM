
<?php

/**
 * Nacte uzivatelske nastaveni vzhledu grafu.
 *
 * Vraci:
 *   NULL   - uzivatel nema vlastni nastaveni
 *   string - ulozeny retezec parametru grafu
 *
 * Pri chybe vyvola vyjimku.
 */
function nactiGrafNastaveni(mysqli $spojeni, int $userId)
{
    if ($userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    $sql = "
        SELECT graf_nastaveni
        FROM SQM_uzivatele
        WHERE USER_id = ?
        LIMIT 1
    ";

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit nacteni nastaveni grafu.'
        );
    }

    try {
        if (
            !$stmt->bind_param('i', $userId) ||
            !$stmt->execute()
        ) {
            throw new RuntimeException(
                'Nepodarilo se nacist nastaveni grafu.'
            );
        }

        $stmt->bind_result($nastaveni);

        if (!$stmt->fetch()) {
            throw new RuntimeException(
                'Uzivatel nebyl nalezen.'
            );
        }

        return $nastaveni;

    } finally {
        $stmt->close();
    }
}


/**
 * Ulozi uzivatelske nastaveni vzhledu grafu.
 *
 * $nastaveni:
 *   NULL   - obnoveni vychoziho nastaveni
 *   string - retezec parametru grafu
 *
 * Vraci true pri uspesnem provedeni.
 * Pri chybe vyvola vyjimku.
 */
function ulozGrafNastaveni(
    mysqli $spojeni,
    int $userId,
    $nastaveni
): bool {

    if ($userId <= 0) {
        throw new InvalidArgumentException(
            'Neplatny identifikator uzivatele.'
        );
    }

    if (
        $nastaveni !== null &&
        (
            !is_string($nastaveni) ||
            strlen($nastaveni) > 255
        )
    ) {
        throw new InvalidArgumentException(
            'Neplatne nastaveni grafu.'
        );
    }

    $sql = "
        UPDATE SQM_uzivatele
        SET graf_nastaveni = ?
        WHERE USER_id = ?
    ";

    $stmt = $spojeni->prepare($sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit ulozeni nastaveni grafu.'
        );
    }

    try {
        if (
            !$stmt->bind_param('si', $nastaveni, $userId) ||
            !$stmt->execute()
        ) {
            throw new RuntimeException(
                'Nepodarilo se ulozit nastaveni grafu.'
            );
        }

        return true;

    } finally {
        $stmt->close();
    }
}
