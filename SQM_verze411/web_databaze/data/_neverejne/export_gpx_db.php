<?php

/**
 * Nacte podklady pro GPX export mericich skupin.
 *
 * Skupina musi:
 * - patrit do vybraneho roku podle prvniho mereni v UTC,
 * - pochazet ze zarizeni aktualne vlastneneho uzivatelem,
 * - nemit prirazene stanoviste,
 * - obsahovat alespon jeden zaznam s platnymi GPS souradnicemi.
 *
 * Pro kazdou skupinu vraci posledni platny GPS zaznam.
 *
 * Priznak 'vyloucit' se nezohlednuje.
 */
function nactiSkupinyProGpx(
    mysqli $spojeni,
    int $userId,
    int $rok
): array {

    if ($userId <= 0 || $rok < 2000 || $rok > 2100) {
        throw new InvalidArgumentException(
            'Neplatne parametry GPX exportu.'
        );
    }

    $od = sprintf('%04d-01-01 00:00:00', $rok);
    $do = sprintf('%04d-01-01 00:00:00', $rok + 1);

    $sql = "
        SELECT
            d.mereni_skupina,
            d.SQM_id,
            d.geo_lat,
            d.geo_lon,
            d.datum,
            d.cas,
            d.sek_1970
        FROM SQM_data AS d

        INNER JOIN SQM_zarizeni AS z
            ON z.SQM_id = d.SQM_id

        INNER JOIN SQM_povoleni_skupin AS p
            ON p.mereni_skupina = d.mereni_skupina
           AND p.SQM_id = d.SQM_id

        WHERE z.USER_id = ?
          AND p.cas_prvniho_mereni >= ?
          AND p.cas_prvniho_mereni < ?
          AND d.stanoviste_skupina IS NULL
          AND d.mereni_skupina IS NOT NULL
          AND d.geo_lat BETWEEN -90 AND 90
          AND d.geo_lon BETWEEN -180 AND 180

          AND NOT EXISTS (
              SELECT 1
              FROM SQM_data AS d2
              WHERE d2.mereni_skupina = d.mereni_skupina
                AND d2.SQM_id = d.SQM_id
                AND d2.stanoviste_skupina IS NULL
                AND d2.geo_lat BETWEEN -90 AND 90
                AND d2.geo_lon BETWEEN -180 AND 180
                AND (
                    d2.sek_1970 > d.sek_1970
                    OR (
                        d2.sek_1970 = d.sek_1970
                        AND d2.id > d.id
                    )
                )
          )

        ORDER BY
            d.mereni_skupina ASC
    ";

    $stmt = mysqli_prepare($spojeni, $sql);

    if ($stmt === false) {
        throw new RuntimeException(
            'Nepodarilo se pripravit GPX export.'
        );
    }

    try {

        if (
            !mysqli_stmt_bind_param(
                $stmt,
                'iss',
                $userId,
                $od,
                $do
            ) ||
            !mysqli_stmt_execute($stmt)
        ) {
            throw new RuntimeException(
                'Nepodarilo se nacist data pro GPX export.'
            );
        }

        mysqli_stmt_bind_result(
            $stmt,
            $cisloSkupiny,
            $sqmId,
            $geoLat,
            $geoLon,
            $datum,
            $cas,
            $sek1970
        );

        $skupiny = array();

        while (mysqli_stmt_fetch($stmt)) {

            $skupiny[] = array(
                'mereni_skupina' => (int) $cisloSkupiny,
                'SQM_id' => $sqmId,
                'geo_lat' => (string) $geoLat,
                'geo_lon' => (string) $geoLon,
                'datum' => $datum,
                'cas' => $cas,
                'sek_1970' => (int) $sek1970
            );
        }

        return $skupiny;

    } finally {
        mysqli_stmt_close($stmt);
    }
}
