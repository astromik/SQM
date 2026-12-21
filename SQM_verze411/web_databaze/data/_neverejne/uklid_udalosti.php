<?php

/**
 * Automaticky uklid tabulky SQM_udalosti.
 *
 * Odstrani udalosti starsi nez 30 dni.
 * Skript je urcen pro spousteni z cron_uklid.php.
 */

require_once __DIR__ . '/spojeni_db.php';

$sql = "
    DELETE FROM SQM_udalosti
    WHERE cas_udalosti < (
        NOW() - INTERVAL 30 DAY
    )
";

$prikaz = $spojeni->prepare($sql);

if ($prikaz === false) {
    throw new RuntimeException(
        'Nepodarilo se pripravit uklid udalosti.'
    );
}

if (!$prikaz->execute()) {
    $prikaz->close();

    throw new RuntimeException(
        'Nepodarilo se provest uklid udalosti.'
    );
}

$pocetSmazanych = $prikaz->affected_rows;

$prikaz->close();

error_log(
    'SQM CRON: Uklid udalosti dokoncen. '
    . 'Smazano zaznamu: '
    . $pocetSmazanych
);