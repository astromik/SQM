<?php

require_once __DIR__ . '/_neverejne/prihlaseni_session.php';

spustSession();

// Jednorazove potvrzeni po zpracovani zadosti.
$obnovaPotvrzena = (
    isset($_SESSION['obnova_hesla_potvrzeni']) &&
    $_SESSION['obnova_hesla_potvrzeni'] === true
);

// Priznak ihned odstraníme, aby se potvrzeni
// pri dalsi navsteve automaticky neopakovalo.
unset($_SESSION['obnova_hesla_potvrzeni']);

?>


<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Obnova zapomenutého hesla – SQM</title>

    <link rel="stylesheet"
          href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>

<main class="obnova-hesla">

    <h1 class="nadpis1">Obnova zapomenutého hesla</h1>

    <?php if ($obnovaPotvrzena): ?>

        <section class="obnova-potvrzeni-zprava"
                 role="status">

            <h2 class="nadpis2">Žádost byla zpracována</h2>

            <p>
                Pokud zadané údaje odpovídají
                registrovanému účtu, obdržíte
                během několika minut e-mail
                s odkazem pro nastavení nového hesla.
            </p>

            <p>
                Zkontrolujte svou e-mailovou schránku
                a případně také složku nevyžádané
                pošty (spam).
            </p>

            <p>
                Pokud zpráva nedorazí, můžete žádost
                později zopakovat nebo kontaktovat
                administrátora systému.
            </p>

        </section>

        <p class="obnova-navrat">
            <a href="index.php"
               class="navrat-menu">
                Zpět na přihlášení
            </a>
        </p>

    <?php else: ?>

        <p class="obnova-uvod">
            Pokud jste zapomněli své přihlašovací heslo,
            můžete si nastavit nové. Pro ověření budete
            potřebovat e-mailovou adresu použitou při
            registraci a identifikační údaje jednoho
            ze svých zařízení SQM.
        </p>

        <h2 class="nadpis2">Údaje pro ověření</h2>

        <p>
            Vyplňte následující formulář. Po ověření údajů vám na registrovanou e-mailovou adresu zašleme odkaz pro nastavení nového hesla.
        </p>

        <form method="post"
              action="zadost_obnova_hesla.php"
              class="obnova-formular">

            <input
                type="hidden"
                name="csrf_token"
                value="<?php echo htmlspecialchars(
                    ziskejCsrfToken(),
                    ENT_QUOTES,
                    'UTF-8'
                ); ?>"
            >

            <div class="obnova-pole">
                <label for="email">E-mailová adresa:</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="254"
                    required
                    autocomplete="email"
                >
            </div>

            <div class="obnova-pole">
                <label for="SQM_id">
                    Identifikátor zařízení SQM_id:
                </label>
                <input
                    type="text"
                    id="SQM_id"
                    name="SQM_id"
                    maxlength="30"
                    required
                    autocomplete="off"
                >
            </div>

            <div class="obnova-pole">
                <label for="reg_key">
                    Tajný registrační klíč:
                </label>
                <input
                    type="text"
                    id="reg_key"
                    name="reg_key"
                    minlength="8"
                    maxlength="8"
                    pattern="[A-Za-z0-9]{8}"
                    required
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                >
            </div>

            <div class="obnova-potvrzeni">
                <button type="submit"
                        class="tlacitko-formulare">
                    Odeslat žádost
                </button>
            </div>

        </form>

        <section class="obnova-informace">

            <h2 class="nadpis2">Kde najdu údaje zařízení?</h2>

            <p>
                Identifikátor <strong>SQM_id</strong> a tajný registrační klíč lze zjistit přímo ze zařízení SQM.
            </p>

            <p>
                Připojte zařízení k počítači pomocí USB sériové linky a odešlete příkaz <strong><code>@+</code></strong>.<br>
                Podrobný postup naleznete v návodu k zařízení.
            </p>

            <h2 class="nadpis2">Co se stane po odeslání?</h2>

            <p>
                Pokud zadané údaje odpovídají registrovanému účtu, obdržíte během několika minut e-mail s odkazem pro nastavení nového hesla.
            </p>

            <p>
                Pokud zpráva nedorazí, zkontrolujte také složku nevyžádané pošty (spam).
            </p>

            <h2 class="nadpis2">Potřebujete pomoc?</h2>

            <p>
                Pokud se vám obnovení hesla nedaří, můžete kontaktovat administrátora systému admin[zavináč]astromik.org.
            </p>

        </section>

        <p class="obnova-navrat">
            <a href="index.php"
               class="navrat-menu">
                Zpět na přihlášení
            </a>
        </p>

    <?php endif; ?>

</main>

</body>
</html>
