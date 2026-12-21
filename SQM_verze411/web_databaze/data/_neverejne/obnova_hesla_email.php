<?php

/**
 * Sestavi obsah e-mailu pro obnovu hesla.
 *
 * $odkaz musi byt uplna HTTPS adresa.
 *
 * Vraci predmet, HTML a textovou podobu zpravy.
 */
function pripravEmailObnovyHesla($odkaz)
{
    if (
        !is_string($odkaz) ||
        filter_var($odkaz, FILTER_VALIDATE_URL) === false ||
        parse_url($odkaz, PHP_URL_SCHEME) !== 'https'
    ) {
        throw new InvalidArgumentException(
            'Neplatny odkaz pro obnovu hesla.'
        );
    }

    $bezpecnyOdkaz = htmlspecialchars(
        $odkaz,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

    $predmet = 'SQM - Obnova zapomenutého hesla';

    $html = '
        <p>Dobrý den,</p>

        <p>obdrželi jsme žádost o obnovení hesla
        k Vašemu účtu SQM.</p>

        <p>
            <a href="' . $bezpecnyOdkaz . '">
                Nastavit nové heslo
            </a>
        </p>

        <p>Odkaz je platný 15 minut a lze jej
        použít pouze jednou.</p>

        <p>Pokud jste o změnu hesla nežádali,
        tento e-mail ignorujte.</p>

        <p>S pozdravem<br>
        SQM</p>
    ';

    $text = "Dobrý den,\n\n"
        . "obdrželi jsme žádost o obnovení hesla "
        . "k Vašemu účtu SQM.\n\n"
        . "Nové heslo můžete nastavit zde:\n"
        . $odkaz . "\n\n"
        . "Odkaz je platný 15 minut a lze jej "
        . "použít pouze jednou.\n\n"
        . "Pokud jste o změnu hesla nežádali, "
        . "tento e-mail ignorujte.\n\n"
        . "S pozdravem\nSQM";

    return array(
        'predmet' => $predmet,
        'html' => $html,
        'text' => $text
    );
}


/**
 * Sestavi bezpecny HTTPS odkaz pro obnovu hesla.
 *
 * Vraci uplnou URL adresu s jednorazovym tokenem.
 */
function vytvorOdkazObnovyHesla($token)
{
    if (
        !is_string($token) ||
        preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1
    ) {
        throw new InvalidArgumentException(
            'Neplatny token obnovy hesla.'
        );
    }

    $konfigurace = require __DIR__ . '/obnova_hesla_config.php';

    if (
        !is_array($konfigurace) ||
        !isset($konfigurace['base_url']) ||
        !is_string($konfigurace['base_url'])
    ) {
        throw new RuntimeException(
            'Chybi konfigurace obnovy hesla.'
        );
    }

    $baseUrl = rtrim($konfigurace['base_url'], '/');

    if (
        filter_var($baseUrl, FILTER_VALIDATE_URL) === false ||
        parse_url($baseUrl, PHP_URL_SCHEME) !== 'https' ||
        parse_url($baseUrl, PHP_URL_HOST) === null ||
        parse_url($baseUrl, PHP_URL_USER) !== null ||
        parse_url($baseUrl, PHP_URL_PASS) !== null ||
        parse_url($baseUrl, PHP_URL_QUERY) !== null ||
        parse_url($baseUrl, PHP_URL_FRAGMENT) !== null
    ) {
        throw new RuntimeException(
            'Neplatna zakladni HTTPS adresa.'
        );
    }

    return $baseUrl
        . '/obnova_hesla.php?token='
        . $token;
}
