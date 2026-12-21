<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';

// Pokud je uzivatel jiz prihlaseny,
// presmerujeme jej na uzivatelskou stranku.
$userId = overPrihlasenouSession($spojeni);

if ($userId !== null) {
    header('Location: uzivatel.php', true, 303);
    exit;
}

// Pro neprihlaseneho navstevnika pripravime CSRF token.
$csrfToken = ziskejCsrfToken();



$chybovaZprava = '';

if (isset($_GET['stav']) && is_string($_GET['stav'])) {

    if ($_GET['stav'] === 'failed') {
        $chybovaZprava =
            'Nesprávný e-mail nebo heslo.';
    }

    if ($_GET['stav'] === 'limited') {
        $chybovaZprava =
            'Příliš mnoho neúspěšných pokusů. '
            . 'Zkuste se přihlásit později.';
    }


    if ($_GET['stav'] === 'expired') {
        $chybovaZprava =
            'Vaše přihlášení vypršelo. '
            . 'Přihlaste se prosím znovu.';
    }


}


?>


<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Přihlášení – SQM</title>

    <link rel="stylesheet"
          href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
</head>
<body>

<div class="obsah-920">

<p align="center" class='nadpis1'>Veřejná databáze SQM záznamů</p>

  <center>
 <h2><A href="popis/index.php" target="_blank">O projektu / Nápověda</A></h2>
  </center>
  <br>
  <br>
  <br>


    <?php if ($chybovaZprava !== ''): ?>
        <p class="upozorneni" role="alert">
            <?php echo htmlspecialchars(
                $chybovaZprava,
                ENT_QUOTES,
                'UTF-8'
            ); ?>
        </p>
    <?php endif; ?>

    <?php if (
        isset($_GET['heslo_obnoveno']) &&
        is_string($_GET['heslo_obnoveno']) &&
        $_GET['heslo_obnoveno'] === '1'
    ): ?>
        <p class="prihlaseni-zprava" role="status">
            Heslo bylo úspěšně změněno.
            Nyní se můžete přihlásit novým heslem.
        </p>
    <?php endif; ?>

    <form action="prihlaseni.php" method="post"
          class="prihlaseni-formular">

        <div class="prihlaseni-pole">
            <label for="email">E-mail:</label>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="254"
                autocomplete="username"
                required
            >
        </div>

        <div class="prihlaseni-pole">
            <label for="heslo">Heslo:</label>
            <input
                type="password"
                id="heslo"
                name="heslo"
                autocomplete="current-password"
                required
            >
        </div>

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars(
                $csrfToken,
                ENT_QUOTES,
                'UTF-8'
            ); ?>"
        >

        <div class="prihlaseni-potvrzeni">
            <button type="submit" class="tlacitko-formulare">
                Přihlásit se
            </button>
        </div>

    </form>

    <div class="prihlaseni-odkazy">
        <p>
            <a href="zapomenute_heslo.php">
                Zapomenuté heslo?
            </a>
        </p>

        <p>
            Nemáte ještě účet?
            <a href="registrace.php">
                Zaregistrovat se
            </a>
        </p>
    </div>

</div>
</body>
</html>
