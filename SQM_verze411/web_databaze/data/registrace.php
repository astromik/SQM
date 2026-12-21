<?php

require_once __DIR__ . '/registrace_session.php';
require_once __DIR__ . '/_neverejne/registrace_zahajeni.php';
require_once __DIR__ . '/_neverejne/registrace_overeni.php';
require_once __DIR__ . '/_neverejne/registrace_zruseni.php';
require_once __DIR__ . '/_neverejne/registrace_limit.php';


zahajRegistracniSession();

$csrfToken = vratRegistracniCsrfToken();

$zprava = $_SESSION['registrace_zprava'] ?? '';

$emailuj_adminovi = $_SESSION['registrace_emailuj_adminovi'] ?? false;

unset($_SESSION['registrace_emailuj_adminovi']);

unset($_SESSION['registrace_zprava']);


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $prijatyToken = $_POST['csrf_token'] ?? null;

    if (!overRegistracniCsrfToken($prijatyToken)) {

        http_response_code(403);
        $zprava = 'Neplatný bezpečnostní token formuláře. [ErrCode 001]';
        $emailuj_adminovi = true;

    } else {

        $akce = $_POST['akce'] ?? null;

        if ($akce === 'zahajit_registraci') {

            if (($_POST['gdpr_potvrzeni'] ?? null) !== '1') {

                $zprava = 'Před zahájením registrace je nutné '
                    . 'potvrdit seznámení s informacemi '
                    . 'o zpracování osobních údajů.';

            } else {

        try {

                require_once __DIR__ . '/_neverejne/spojeni_db.php';

                $ipAdresa = $_SERVER['REMOTE_ADDR'] ?? null;

                $limit = zkontrolujLimitRegistrace(
                    $spojeni,
                    $ipAdresa
                );

                if ($limit['status'] === 'limited') {

                    $minuty = (int)ceil(
                        $limit['retry_after'] / 60
                    );

                    $zprava = 'Dočasné omezení registrace. '
                        . 'Z důvodu ochrany proti automatizovaným '
                        . 'požadavkům byl dosažen limit pěti '
                        . 'pokusů za 15 minut z vašeho '
                        . 'internetového připojení. '
                        . 'Nejedná se o chybu formuláře ani '
                        . 'o poruchu serveru. '
                        . 'Další pokus bude možný přibližně '
                        . 'za ' . $minuty . ' minut.';

                } elseif ($limit['status'] === 'allowed') {

                    $email = $_POST['email'] ?? null;
                    $heslo = $_POST['heslo'] ?? null;
                    $hesloPotvrzeni = $_POST['heslo_potvrzeni'] ?? null;
                    $sqmId = $_POST['sqm_id'] ?? null;
                    $regKlic = $_POST['reg_klic'] ?? null;

                    if (
                        !is_string($heslo) ||
                        !is_string($hesloPotvrzeni) ||
                        $heslo !== $hesloPotvrzeni
                    ) {

                        $zprava = 'Zadaná hesla se neshodují.';

                    } else {

                        $udaje = pripravUdajeRegistrace(
                            $email,
                            $heslo,
                            $sqmId,
                            $regKlic
                        );

                        if (!$udaje['valid']) {
                            $zprava = 'Neplatné registrační údaje.';

                            if (!empty($udaje['errors'])) {
                                $zprava .= ' (' .
                                           implode(' ', $udaje['errors']) .
                                           ')';
                            }
                        } else {

                            $vysledek = zahajRegistraci(
                                $spojeni,
                                session_id(),
                                $email,
                                $heslo,
                                $sqmId,
                                $regKlic
                            );

                            if (
                                isset($vysledek['status']) &&
                                $vysledek['status'] === 'created'
                            ) {

                                $_SESSION['registrace_id'] = bin2hex(
                                    $vysledek['registrace_id']
                                );

                                $zprava = 'Registrace byla zahájena. '
                                    . 'Na e-mail byl odeslán ověřovací kód.';

                            } else {

                                $zprava = 'Registraci se nepodařilo zahájit. '
                                    . 'Zkontroluj údaje nebo to zkus později.  [ErrCode 002]';
                                $emailuj_adminovi = true;
                            }
                        }
                    }

                } else {

                    $zprava = 'Registraci nyní nelze zahájit. '
                        . 'Zkus to prosím později. [ErrCode 003]';
                $emailuj_adminovi = true;
                }

            } catch (Throwable $e) {

                error_log(
                    'SQM: Chyba pri zahajeni registrace: '
                    . $e->getMessage()
                );

                $zprava = 'Registraci nyní nelze zahájit. '
                    . 'Zkus to prosím později.  [ErrCode 004]';
                $emailuj_adminovi = true;
            }


        } // Konec kontroly potvrzení GDPR

        } elseif ($akce === 'overit_kod') {

            $kod = $_POST['overovaci_kod'] ?? null;

            $registraceIdHex = $_SESSION['registrace_id'] ?? null;

            if (
                !is_string($kod) ||
                !preg_match('/^[0-9]{6}$/', $kod) ||
                !is_string($registraceIdHex) ||
                !preg_match('/^[0-9a-f]{32}$/', $registraceIdHex)
            ) {

                $zprava = 'Neplatný ověřovací kód nebo registrace.  [ErrCode 005]';
                $emailuj_adminovi = true;
            } else {

                $registraceId = hex2bin($registraceIdHex);

                require_once __DIR__ . '/_neverejne/spojeni_db.php';

                $vysledek = dokoncitRegistraciOverenimKodu(
                    $spojeni,
                    session_id(),
                    $registraceId,
                    $kod
                );

                $stav = $vysledek['status'] ?? 'invalid';

                switch ($stav) {

                    case 'completed':

                        unset($_SESSION['registrace_id']);
                        unset($_SESSION['registrace_zprava']);

                        header(
                            'Location: index.php',
                            true,
                            303
                        );
                        exit;

                    case 'wrong_code':

                        $zprava = 'Nesprávný ověřovací kód. (Pokud jste požádali o opakované zaslání kódu, použijte kód z nejnovějšího e-mailu. Starší kódy již nejsou platné.) [ErrCode 006] ';
                        $emailuj_adminovi = true;
                        break;

                    case 'sending':

                        $zprava = 'Právě probíhá odesílání e-mailu. '
                            . 'Zkus ověření za chvíli.';
                        break;

                    case 'expired':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Platnost registrace vypršela. '
                            . 'Zahaj novou registraci.';
                        break;

                    case 'locked':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Byl překročen povolený počet pokusů. '
                            . 'Zahaj novou registraci.';
                        break;

                    case 'not_found':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Čekající registrace již neexistuje. '
                            . 'Zahaj novou registraci.';
                        break;

                    case 'duplicate':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Registraci nelze dokončit, '
                            . 'protože účet nebo zařízení již existuje.';
                        break;

                    default:

                        $zprava = 'Ověření registrace se nezdařilo.  [ErrCode 007]';
                        $emailuj_adminovi = true;
                        break;
                }
            }

        } elseif ($akce === 'znovu_odeslat_kod') {

            $registraceIdHex = $_SESSION['registrace_id'] ?? null;

            if (
                !is_string($registraceIdHex) ||
                !preg_match('/^[0-9a-f]{32}$/', $registraceIdHex)
            ) {

                $zprava = 'Čekající registrace nebyla nalezena. [ErrCode 008]';
                $emailuj_adminovi = true;

            } else {

                $registraceId = hex2bin($registraceIdHex);

                require_once __DIR__ . '/_neverejne/spojeni_db.php';

                $vysledek = znovuOdesliOverovaciEmail(
                    $spojeni,
                    session_id(),
                    $registraceId
                );

                $stav = $vysledek['status'] ?? 'invalid';

                switch ($stav) {

                    case 'sent':

                        $zprava = 'Nový ověřovací kód byl odeslán '
                            . 'na e-mailovou adresu.';
                        break;

                    case 'cooldown':

                        $zprava = 'Nový kód lze odeslat nejdříve '
                            . '60 sekund po předchozím odeslání.';
                        break;

                    case 'sending':

                        $zprava = 'Odesílání e-mailu již probíhá. '
                            . 'Zkus to za chvíli.';
                        break;

                    case 'expired':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Platnost registrace vypršela. '
                            . 'Zahaj novou registraci.';
                        break;

                    case 'not_found':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Čekající registrace již neexistuje. '
                            . 'Zahaj novou registraci.';
                        break;

                    case 'email_limit':

                        $zprava = 'Byl dosažen maximální počet '
                            . 'pěti ověřovacích e-mailů pro tuto registraci. '
                            . 'Další kód již nelze odeslat. '
                            . 'Pokud máš platný ověřovací kód, '
                            . 'můžeš jím registraci dokončit.';
                        break;

                    case 'email_failed':

                        $zprava = 'Ověřovací e-mail se nepodařilo odeslat. '
                            . 'Zkus to později.';
                        break;

                    default:

                        $zprava = 'Nový ověřovací kód se nepodařilo odeslat. [ErrCode 009]';
                        $emailuj_adminovi = true;
                        break;
                }
            }


        } elseif ($akce === 'zrusit_registraci') {

            $registraceIdHex = $_SESSION['registrace_id'] ?? null;

            if (
                !is_string($registraceIdHex) ||
                !preg_match('/^[0-9a-f]{32}$/', $registraceIdHex)
            ) {

                $zprava = 'Čekající registrace nebyla nalezena. [ErrCode 010]';
                $emailuj_adminovi = true;

            } else {

                $registraceId = hex2bin($registraceIdHex);

                require_once __DIR__ . '/_neverejne/spojeni_db.php';

                $vysledek = zrusCekajiciRegistraci(
                    $spojeni,
                    session_id(),
                    $registraceId
                );

                $stav = $vysledek['status'] ?? 'invalid';

                switch ($stav) {

                    case 'cancelled':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Rozpracovaná registrace byla zrušena.';
                        break;

                    case 'not_found':

                        unset($_SESSION['registrace_id']);

                        $zprava = 'Čekající registrace již neexistuje.';
                        break;

                    default:

                        $zprava = 'Registraci se nepodařilo zrušit.';
                        break;
                }
            }

        } else {

            $zprava = 'Neznámá akce formuláře. [ErrCode 011]';
            $emailuj_adminovi = true;
        }
    }

    $_SESSION['registrace_zprava'] = $zprava;
    $_SESSION['registrace_emailuj_adminovi'] = $emailuj_adminovi;

    header('Location: registrace.php', true, 303);
    exit;
}

?>


<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Registrace SQM</title>

    <link rel="stylesheet"
          href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>

<main class="registrace-obsah">

    <h1 class="nadpis1">Registrace SQM</h1>

    <?php if ($zprava !== ''): ?>
        <div class="registrace-zprava" role="status">
            <?php
                echo htmlspecialchars(
                    $zprava,
                    ENT_QUOTES,
                    'UTF-8'
                );

                if ($emailuj_adminovi) {
                    echo '<p>';
                    echo htmlspecialchars(
                        'Pokud problém přetrvává, kontaktujte '
                        . 'administrátora systému (e-mailovou adresu '
                        . 'naleznete na stránce Kontakty) a uveďte '
                        . 'zobrazený kód chyby (ErrCode).',
                        ENT_QUOTES,
                        'UTF-8'
                    );
                    echo '</p>';
                }
            ?>
        </div>
    <?php endif; ?>

    <?php if (
        isset($_SESSION['registrace_id']) &&
        is_string($_SESSION['registrace_id']) &&
        preg_match('/^[0-9a-f]{32}$/', $_SESSION['registrace_id'])
    ): ?>

        <!-- OVERENI E-MAILOVE ADRESY -->

        <h2 class="nadpis2">Ověření e-mailové adresy</h2>

        <p>
            Na e-mailovou adresu zadanou při registraci
            jsme odeslali šestimístný ověřovací kód.
            Zadejte jej do následujícího formuláře.
        </p>

        <p>
            Pokud zpráva nedorazí během několika minut,
            zkontrolujte také složku nevyžádané pošty (spam).
        </p>

        <form method="post"
              action="registrace.php"
              class="registrace-formular">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars(
                    $csrfToken,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <input
                type="hidden"
                name="akce"
                value="overit_kod"
            >

            <div class="registrace-pole">
                <label for="overovaci_kod">
                    Ověřovací kód:
                </label>

                <input
                    type="text"
                    id="overovaci_kod"
                    name="overovaci_kod"
                    inputmode="numeric"
                    pattern="[0-9]{6}"
                    maxlength="6"
                    autocomplete="one-time-code"
                    required
                >
            </div>

            <div class="registrace-tlacitko">
                <button type="submit"
                        class="tlacitko-formulare">
                    Dokončit registraci
                </button>
            </div>

        </form>

        <section class="registrace-dalsi-akce">

            <h2 class="nadpis2">Nedorazil ověřovací kód?</h2>

            <p>
                Pokud vám ověřovací e-mail nedorazil,
                můžete požádat o zaslání nového kódu.
                Další kód lze odeslat nejdříve 60 sekund
                po předchozím odeslání.
            </p>

            <form method="post" action="registrace.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars(
                        $csrfToken,
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                >

                <input
                    type="hidden"
                    name="akce"
                    value="znovu_odeslat_kod"
                >

                <button type="submit"
                        class="tlacitko-formulare">
                    Odeslat nový ověřovací kód
                </button>

            </form>

            <h2 class="nadpis2">Zrušení registrace</h2>

            <p>
                Pokud nechcete v registraci pokračovat,
                můžete rozpracovanou registraci zrušit.
                Poté bude možné zahájit novou registraci.
            </p>

            <form method="post" action="registrace.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?php echo htmlspecialchars(
                        $csrfToken,
                        ENT_QUOTES,
                        'UTF-8'
                    ); ?>"
                >

                <input
                    type="hidden"
                    name="akce"
                    value="zrusit_registraci"
                >

                <button type="submit"
                        class="tlacitko-formulare">
                    Zrušit registraci
                </button>

            </form>

        </section>

    <?php else: ?>

        <!-- ZADANI REGISTRACNICH UDAJU -->

        <p class="registrace-uvod">
            Pro vytvoření uživatelského účtu vyplňte
            následující údaje. K registraci budete
            potřebovat také identifikátor a registrační
            klíč svého zařízení SQM.
        </p>

        <form method="post"
              action="registrace.php"
              class="registrace-formular">

            <input
                type="hidden"
                name="akce"
                value="zahajit_registraci"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars(
                    $csrfToken,
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <section class="registrace-sekce">

                <h2 class="nadpis2">E-mailová adresa</h2>

                <div class="registrace-pole">
                    <label for="email">E-mail:</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="254"
                        autocomplete="email"
                        required
                    >
                </div>

                <div class="registrace-napoveda">
                    <p>
                        E-mailová adresa bude sloužit
                        k přihlašování do systému a případně
                        také k obnovení zapomenutého hesla.
                    </p>

                    <p>
                        V databázi je ukládána v šifrované
                        podobě. Nebude využívána k rozesílání
                        nevyžádané pošty.
                    </p>

                    <p>
                        Po zahájení registrace vám na tuto
                        adresu zašleme šestimístný ověřovací
                        kód, kterým registraci dokončíte.
                    </p>
                </div>

            </section>

            <section class="registrace-sekce">

                <h2 class="nadpis2">Přístupové heslo</h2>

                <div class="registrace-pole">
                    <label for="heslo">Heslo:</label>
                    <input
                        type="password"
                        id="heslo"
                        name="heslo"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="registrace-pole">
                    <label for="heslo_potvrzeni">
                        Potvrzení hesla:
                    </label>
                    <input
                        type="password"
                        id="heslo_potvrzeni"
                        name="heslo_potvrzeni"
                        minlength="8"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="registrace-napoveda">
                    <p>
                        Heslo musí obsahovat alespoň
                        8 znaků. Další pravidla pro jeho
                        složení nejsou vyžadována.
                    </p>

                    <p>
                        Hesla se neukládají v čitelné podobě,
                        ale jako bezpečné kryptografické
                        hashe. <br>Původní heslo z nich nedokáže
                        zpětně zjistit ani administrátor.
                    </p>
                </div>

            </section>

            <section class="registrace-sekce">

                <h2 class="nadpis2">Registrace zařízení SQM</h2>

                <div class="registrace-pole">
                    <label for="sqm_id">
                        Identifikátor zařízení (SQM_id):
                    </label>
                    <input
                        type="text"
                        id="sqm_id"
                        name="sqm_id"
                        required
                    >
                </div>

                <div class="registrace-pole">
                    <label for="reg_klic">
                        Tajný registrační klíč:
                    </label>
                    <input
                        type="text"
                        id="reg_klic"
                        name="reg_klic"
                        maxlength="8"
                        autocomplete="off"
                        autocapitalize="off"
                        spellcheck="false"
                        required
                    >
                </div>

                <div class="registrace-napoveda">
                    <p>
                        Identifikátor <strong>SQM_id</strong> a tajný registrační klíč zjistíte přímo ze svého zařízení SQM.<br>
                        Vyžaduje se alespoň verze FW: 2026-12-12.
                   </p>

                    <p>
                        Připojte zařízení k počítači pomocí USB sériové linky a odešlete příkaz <strong><code>@+</code></strong>.<br>
                        Podrobný postup naleznete v návodu k zařízení.
                    </p>

                    <p>
                        <strong>Důležité:</strong>
                        Tyto údaje budete potřebovat také při obnově zapomenutého hesla nebo při opětovné aktivaci deaktivovaného zařízení.
                    </p>

                    <p>
                        Identifikátor a registrační klíč jsou trvale uloženy v zařízení a zůstávají zachovány i po aktualizaci jeho firmwaru.
                    </p>

                    <p>
                        V případě problémů s registrací, nebo pokud máte vlastní zařízení a chcete se také zapojit do systému, kontaktujte mě na e-mailu: admin[zavináč]astromik.org 
                    </p>


                </div>

            </section>


            <div class="registrace-pole">
                <label for="gdpr_potvrzeni">
                    <input
                        type="checkbox"
                        id="gdpr_potvrzeni"
                        name="gdpr_potvrzeni"
                        value="1"
                        required
                    >
                    Potvrzuji, že jsem se seznámil(a) s
                    <a href="ochrana_osobnich_udaju.php"
                       target="_blank"
                       rel="noopener noreferrer">
                        informacemi o zpracování osobních údajů
                    </a>
                    v systému SQM.
                </label>
            </div>

            <div class="registrace-tlacitko">
                <button type="submit"
                        id="tlacitko_registrace"
                        class="tlacitko-formulare"
                        disabled>
                    Zahájit registraci
                </button>
            </div>

            <script>
            (function () {
                const potvrzeni = document.getElementById('gdpr_potvrzeni');
                const tlacitko = document.getElementById('tlacitko_registrace');

                function aktualizujTlacitko() {
                    tlacitko.disabled = !potvrzeni.checked;
                }

                potvrzeni.addEventListener('change', aktualizujTlacitko);
                aktualizujTlacitko();
            })();
            </script>


        </form>

        <p class="registrace-navrat">
            <a href="index.php"
               class="navrat-menu">
                Zpět na přihlášení
            </a>
        </p>

    <?php endif; ?>

</main>

</body>
</html>
