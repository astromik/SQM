<?php
 // Ochrana citliveho odkazu uz od zacatku pozadavku.
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, private');


require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_token.php';
require_once __DIR__ . '/_neverejne/obnova_hesla_overeni.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';

// Spustime session pro ochranu CSRF.
spustSession();

// Token prichazi v odkazu z e-mailu.
$token = isset($_GET['token'])
    ? $_GET['token']
    : null;

// Overime pouze format tokenu.
// Jeho platnost v databazi overime pozdeji.
$tokenHash = ziskejHashTokenuObnovy($token);

if ($tokenHash === false) {
    http_response_code(400);
    exit('Neplatny odkaz pro obnovu hesla.');
}


// Overime, zda token existuje, nevyprsel
// a patri aktivnimu uzivatelskemu uctu.
$userId = overTokenObnovyHesla(
    $spojeni,
    $token
);

if ($userId === null) {
    http_response_code(400);
    exit(
        'Odkaz pro obnovu hesla je neplatny ' .
        'nebo jeho platnost vyprsela.'
    );
}


?>

<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Nastavení nového hesla – SQM</title>

    <link rel="stylesheet"
          href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body class="stranka-nove-heslo">

<main class="nove-heslo-obsah">

    <h1 class="nadpis1">Nastavení nového hesla</h1>

    <p class="nove-heslo-uvod">
        Zadejte nové heslo pro svůj účet SQM.
        Heslo musí obsahovat alespoň 8 znaků.
    </p>

    <form method="post"
          action="dokonceni_obnovy_hesla.php"
          class="nove-heslo-formular">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(
                ziskejCsrfToken(),
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <input
            type="hidden"
            name="token"
            value="<?php echo htmlspecialchars(
                $token,
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <div class="nove-heslo-pole">
            <label for="nove_heslo">
                Nové heslo:
            </label>
            <input
                type="password"
                id="nove_heslo"
                name="nove_heslo"
                required
                minlength="8"
                autocomplete="new-password"
            >
        </div>

        <div class="nove-heslo-pole">
            <label for="potvrzeni_hesla">
                Potvrzení nového hesla:
            </label>
            <input
                type="password"
                id="potvrzeni_hesla"
                name="potvrzeni_hesla"
                required
                minlength="8"
                autocomplete="new-password"
            >
        </div>

        <div class="nove-heslo-potvrzeni">
            <button type="submit"
                    class="tlacitko-formulare">
                Nastavit nové heslo
            </button>
        </div>

    </form>

</main>

<script>
(function () {
    'use strict';

    // Odstranime token z adresniho radku,
    // ale zachovame jej ve skrytem poli formulare.
    if (window.history.replaceState) {
        window.history.replaceState(
            null,
            '',
            window.location.pathname
        );
    }
})();
</script>

</body>
</html>
