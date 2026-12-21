
<?php

/**
 * Automaticka kontrola nezkontrolovanych stanovist.
 *
 * Tento soubor spousti cron_uklid.php
 * po uspesnem overeni pristupoveho tokenu.
 */

require_once __DIR__ . '/spojeni_db.php';
require_once __DIR__ . '/admin_stanoviste.php';

try {
    $pocetStanovist =
        spocitejNekontrolovanaStanoviste($spojeni);

    if ($pocetStanovist > 0) {

        require_once __DIR__ . '/mailgun.php';

        $konfigurace = require __DIR__
            . '/tajne/cron_config.php';

        if (
            !is_array($konfigurace) ||
            !isset($konfigurace['admin_email']) ||
            !is_string($konfigurace['admin_email']) ||
            filter_var(
                $konfigurace['admin_email'],
                FILTER_VALIDATE_EMAIL
            ) === false
        ) {
            throw new RuntimeException(
                'Neplatna administratorska e-mailova adresa.'
            );
        }

        $prijemce = $konfigurace['admin_email'];

        $predmet = 'SQM - Upozorneni na zmeny stanovist';

        $odkaz =
            'https://sqm.astromik.org/data/admin_fce/kontrola_stanovist.php';

        $zprava =
            'Od posledni administratorske kontroly bylo ' .
            'vytvoreno nebo upraveno ' .
            $pocetStanovist . ' stanovist.';

        $html =
            '<html><body>' .
            '<p>' . htmlspecialchars(
                $zprava,
                ENT_QUOTES,
                'UTF-8'
            ) . '</p>' .
            '<p><a href="' . htmlspecialchars(
                $odkaz,
                ENT_QUOTES,
                'UTF-8'
            ) . '">Otevrit administratorsky prehled</a></p>' .
            '</body></html>';

        $text = $zprava . "\n\n" . $odkaz;

        if (!odesliEmail(
            $prijemce,
            $predmet,
            $html,
            $text
        )) {
            throw new RuntimeException(
                'Odeslani upozorneni pres Mailgun selhalo.'
            );
        }
    }


} catch (Throwable $e) {

    error_log(
        'SQM CRON kontrola stanovist: ' .
        $e->getMessage()
    );
}
