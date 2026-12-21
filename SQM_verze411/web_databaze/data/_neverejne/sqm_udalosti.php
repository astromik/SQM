<?php

/**
 * Zapise provozni udalost do tabulky SQM_udalosti.
 *
 * $userId a $sqmId mohou byt NULL.
 *
 * Funkce vraci true pri uspechu, jinak false.
 */
function zapisSqmUdalost(
    $spojeni,
    $typUdalosti,
    $userId = null,
    $sqmId = null
) {
    if (!($spojeni instanceof mysqli)) {
        return false;
    }

    if (
        !is_string($typUdalosti) ||
        $typUdalosti === '' ||
        strlen($typUdalosti) > 40
    ) {
        return false;
    }

    if ($userId !== null && (!is_int($userId) || $userId <= 0)) {
        return false;
    }

    if ($sqmId !== null && (!is_string($sqmId) || strlen($sqmId) > 30)) {
        return false;
    }

    $sql = "
        INSERT INTO SQM_udalosti
            (typ_udalosti, USER_id, SQM_id)
        VALUES (?, ?, ?)
    ";

    $stmt = $spojeni->prepare($sql);

    if (!$stmt) {
        return false;
    }

    $stmt->bind_param(
        'sis',
        $typUdalosti,
        $userId,
        $sqmId
    );

    $uspech = $stmt->execute();
    $stmt->close();

    return $uspech;
}
