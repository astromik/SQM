
<?php

/**
 * Zmeni verejnou viditelnost merici skupiny.
 *
 * Zmenu smi provest pouze puvodni importujici uzivatel,
 * pokud je stale vlastnikem prislusneho zarizeni.
 *
 * Vraci:
 * true  - zmena byla provedena
 * false - uzivatel nema opravneni nebo skupina neexistuje
 */

function nastavVerejnostSkupiny(
    mysqli $spojeni,
    int $userId,
    int $cisloSkupiny,
    bool $verejna
): bool {

    if ($userId <= 0 || $cisloSkupiny <= 0) {
        return false;
    }

    $sql = "
        UPDATE SQM_povoleni_skupin AS p
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = p.SQM_id
        SET p.verejna = ?
        WHERE p.mereni_skupina = ?
          AND p.USER_id = ?
          AND z.USER_id = ?
    ";

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit zmenu viditelnosti skupiny.'
        );
    }

    try {
        $hodnota = $verejna ? 1 : 0;

        if (!mysqli_stmt_bind_param(
            $stmt,
            'iiii',
            $hodnota,
            $cisloSkupiny,
            $userId,
            $userId
        )) {
            throw new RuntimeException(
                'Nepodarilo se pripravit parametry.'
            );
        }

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException(
                'Nepodarilo se zmenit viditelnost skupiny.'
            );
        }

        if (mysqli_stmt_affected_rows($stmt) > 0) {
            return true;
        }

    } finally {
        mysqli_stmt_close($stmt);
    }

    // Pokud se hodnota nezmenila, overime,
    // zda ma uzivatel ke skupine opravneni.

    $sql = "
        SELECT 1
        FROM SQM_povoleni_skupin AS p
        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = p.SQM_id
        WHERE p.mereni_skupina = ?
          AND p.USER_id = ?
          AND z.USER_id = ?
        LIMIT 1
    ";

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit kontrolu opravneni.'
        );
    }

    try {
        mysqli_stmt_bind_param(
            $stmt,
            'iii',
            $cisloSkupiny,
            $userId,
            $userId
        );

        if (!mysqli_stmt_execute($stmt)) {
            throw new RuntimeException(
                'Nepodarilo se overit opravneni.'
            );
        }

        mysqli_stmt_store_result($stmt);

        return mysqli_stmt_num_rows($stmt) > 0;

    } finally {
        mysqli_stmt_close($stmt);
    }
}



/**
 * Nacte merici skupiny puvodne importovane uzivatelem.
 *
 * lze_upravit = 1 pouze pokud uzivatel stale
 * vlastni zarizeni, ze ktereho skupina pochazi.
 */
function nactiViditelnostSkupin(
    mysqli $spojeni,
    int $userId,
    int $rok
): array{

   $sql = "
       SELECT
           p.mereni_skupina,
           p.SQM_id,
           z.poznamka,
           p.verejna,
           p.cas_prvniho_mereni,

           (
               SELECT COUNT(*)
               FROM SQM_data AS d
               WHERE d.mereni_skupina = p.mereni_skupina
           ) AS pocet_zaznamu,

           (
               SELECT s.stanoviste_nazev
               FROM SQM_data AS d
               INNER JOIN SQM_stanoviste AS s
                   ON s.stanoviste_skupina = d.stanoviste_skupina
                  AND s.SQM_id = d.SQM_id
               WHERE d.mereni_skupina = p.mereni_skupina
               ORDER BY d.sek_1970 ASC, d.id ASC
               LIMIT 1
           ) AS stanoviste_nazev,

           (
               SELECT COUNT(DISTINCT s.STANOVISTE_id)
               FROM SQM_data AS d
               INNER JOIN SQM_stanoviste AS s
                   ON s.stanoviste_skupina = d.stanoviste_skupina
                  AND s.SQM_id = d.SQM_id
               WHERE d.mereni_skupina = p.mereni_skupina
           ) AS pocet_stanovist,

           CASE
               WHEN z.USER_id = p.USER_id THEN 1
               ELSE 0
           END AS lze_upravit

       FROM SQM_povoleni_skupin AS p

       LEFT JOIN SQM_zarizeni AS z
           ON z.SQM_id = p.SQM_id

       WHERE p.USER_id = ?
         AND p.cas_prvniho_mereni >= ?
         AND p.cas_prvniho_mereni < ?

       ORDER BY
           p.cas_prvniho_mereni DESC,
           p.mereni_skupina DESC
   ";

    $od = sprintf('%04d-01-01 00:00:00', $rok);
    $do = sprintf('%04d-01-01 00:00:00', $rok + 1);

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit nacteni mericich skupin.'
        );
    }

    try {
        if (
            !mysqli_stmt_bind_param($stmt, 'iss', $userId, $od, $do) ||
            !mysqli_stmt_execute($stmt)
        ) {
            throw new RuntimeException(
                'Nepodarilo se nacist merici skupiny.'
            );
        }

        mysqli_stmt_bind_result(
            $stmt,
            $cisloSkupiny,
            $sqmId,
            $poznamka,
            $verejna,
            $casPrvnihoMereni,
            $pocetZaznamu,
            $stanovisteNazev,
            $pocetStanovist,
            $lzeUpravit
        );


        $skupiny = array();

        while (mysqli_stmt_fetch($stmt)) {
            $skupiny[] = array(
                'mereni_skupina' => (int) $cisloSkupiny,
                'SQM_id' => $sqmId,
                'poznamka' => $poznamka,
                'verejna' => (int) $verejna,
                'cas_prvniho_mereni' => $casPrvnihoMereni,
                'pocet_zaznamu' => (int) $pocetZaznamu,
                'stanoviste_nazev' => $stanovisteNazev,
                'pocet_stanovist' => (int) $pocetStanovist,
                'lze_upravit' => (int) $lzeUpravit
            );
        }

        return $skupiny;

    } finally {
        mysqli_stmt_close($stmt);
    }
}
