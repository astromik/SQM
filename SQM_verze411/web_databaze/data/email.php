<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/email_crypto.php';
require_once __DIR__ . '/_neverejne/mailgun.php';


// Overeni prihlaseni uzivatele.
$sessionVyprsela = false;

$userId = overPrihlasenouSession(
    $spojeni,
    $sessionVyprsela
);

if ($userId === null) {
    header(
        'Location: index.php',
        true,
        303
    );
    exit;
}

// Nacteni udaju pouze prihlaseneho uzivatele.
$sql = "
    SELECT
        USER_id,
        email_encrypted,
        email_nonce,
        max_zarizeni

    FROM SQM_uzivatele
    WHERE USER_id = ?
    LIMIT 1
";

$stmt = $spojeni->prepare($sql);

if ($stmt === false) {
    throw new RuntimeException(
        'Nepodarilo se pripravit dotaz na uzivatele.'
    );
}

$stmt->bind_param('i', $userId);
$stmt->execute();

$stmt->bind_result(
    $dbUserId,
    $emailEncrypted,
    $emailNonce,
    $max_zarizeni
     
);

$nalezeno = $stmt->fetch();
$stmt->close();

if (!$nalezeno) {
    http_response_code(404);
    exit('Uzivatelsky ucet nebyl nalezen.');
}

// Desifrovani e-mailove adresy.
$email = desifrujEmail(
    $emailEncrypted,
    $emailNonce
);

// Priprava udaju pro HTML vystup.
$udaje = array(
    'USER_id' => $dbUserId,
    'email' => $email,
    'max_zarizeni' => $max_zarizeni

);


$csrfToken = ziskejCsrfToken();


/*
 * Zpracovani formulare a odeslani e-mailu.
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Overeni CSRF tokenu.
    if (!overCsrfToken($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        exit('Neplatny bezpecnostni token.');
    }

    if (($_POST['akce'] ?? '') === 'odeslat') {
        $extra = '';
        $zprava = trim($_POST['zprava'] ?? '');
        $predmet = $_POST['predmet'] ?? '';

        if ($predmet === 'jine') {

            $predmet = trim($_POST['vlastni_predmet'] ?? '');

            if ($predmet === '' || mb_strlen($predmet) > 150) {
                header('Location: email.php?stav=beztextu', true, 303);
                exit;
            }

        } else {

            $povolenePredmety = array(
                'Žádost o navýšení limitu aktivních zařízení',
                'Žádost o smazání účtu',
                'Žádost o změnu e-mailu',
                'Žádost o převod zařízení mezi uživateli'
            );

            if (!in_array($predmet, $povolenePredmety, true)) {
                header('Location: email.php', true, 303);
                exit;
            }



            if ($predmet == 'Žádost o navýšení limitu aktivních zařízení')
              {
                if ($max_zarizeni < 5)           // do celkoveho poctu 5 zarizeni se zvysuje automaticky
                  {
                    // -------------------------------------
                    // automaticky navysit hodnotu v databazi
                    mysqli_query(
                        $spojeni,
                        "UPDATE SQM_uzivatele
                         SET max_zarizeni = LAST_INSERT_ID(max_zarizeni + 1)
                         WHERE USER_id = $dbUserId"
                    );

                    mysqli_insert_id($spojeni);
                    
                    //----------------------------
                    $extra = '&extra=navyseno';
                  }
                else
                  {
                    $extra = '&extra=nad5';
                  }
              }

            

        }


        $odesilatel = $udaje['email'];

        if ($zprava !== '') {

            $zprava = "ODESILATEL: " . $odesilatel . "  \n\n  " . $zprava;

            // Odeslani e-mailu a vyhodnoceni vysledku.
            $odeslano = odesliEmail(
                "admin@astromik.org",
                $predmet,
                $zprava,
                null
            );

            // Presmerovani podle vysledku.
            if ($odeslano === true) {

                $adresa_url = "Location: email.php?stav=uspech" . $extra;
                header($adresa_url, true, 303);

            } else {

                header('Location: email.php?stav=chyba', true, 303);

            }

            exit;


        }
      else
        {
            header('Location: email.php?stav=beztextu' . $extra, true, 303);
            exit;
        }
    }

    header('Location: email.php', true, 303);
    exit;
}




// Částečně zamaskuje viditelný e-mail hvězdičkami.
// Ponechá jen první a poslední písmeno ze jména a domény.
// Ostatní znaky nahradí příslušným počten hvězdiček.
//  Jména a domény kratší než 3 znaky nehvězdičkují.
// TLD se zobrazuje vždy celá bez maskování
function maskEmail(string $email): string
{
    $atPos = strpos($email, '@');
    if ($atPos === false) {
        return $email;
    }

    $local  = substr($email, 0, $atPos);
    $domain = substr($email, $atPos + 1);

    $lastDot = strrpos($domain, '.');
    if ($lastDot === false) {
        $domainName = $domain;
        $tld        = '';
    } else {
        $domainName = substr($domain, 0, $lastDot);
        $tld        = substr($domain, $lastDot);
    }

    return maskPart($local) . '@' . maskPart($domainName) . $tld;
}

function maskPart(string $part): string
{
    $length = strlen($part);

    if ($length < 3) {
        return $part;
    }

    return $part[0] . str_repeat('*', $length - 2) . $part[$length - 1];
}




header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Odeslat e-mail</title>
    <link rel="stylesheet" href="styl.css?v=<?php
        echo filemtime(__DIR__ . '/styl.css');
    ?>">
</head>
<body>

<div class="obsah-920">

    <h1 class="nadpis1">Odeslat e-mail administrátorovi</h1>

    <?php

    $stavOdeslani = $_GET['stav'] ?? '';
    $extra = $_GET['extra'] ?? '';

    if ($extra === 'navyseno'): ?>

        <p style="
            color: green;
            font-weight: bold;
            text-align: center;
            margin: 20px 0;
        ">
            Do 5 aktivních zařízení je limit navyšován automaticky.
        </p>
    <?php elseif ($extra === 'nad5'): ?>

        <p style="
            color: red;
            font-weight: bold;
            text-align: center;
            margin: 20px 0;
        ">
            Vyšší počet zařízení musí být schválen administrátorem.
        </p>


    <?php endif;



    if ($stavOdeslani === 'uspech'):

    ?>

        <p style="
            color: green;
            font-weight: bold;
            text-align: center;
            margin: 20px 0;
        ">
            Zpráva byla úspěšně předána k odeslání.
        </p>

    <?php elseif ($stavOdeslani === 'beztextu'): ?>

        <p style="
            color: red;
            font-weight: bold;
            text-align: center;
            margin: 20px 0;
        ">
            Chybí text zprávy.
        </p>


    <?php elseif ($stavOdeslani === 'chyba'): ?>

        <p style="
            color: red;
            font-weight: bold;
            text-align: center;
            margin: 20px 0;
        ">
            Zprávu se nepodařilo odeslat. Zkuste to prosím později.
        </p>


    <?php endif; ?>




<form method="POST">

    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars( $csrfToken, ENT_QUOTES,'UTF-8' ); ?>" >

<center>
<table width='500' border='1'>

<tr><td>Příjemce</td><td>admin@astromik.org</td></tr>
<tr><td>Odesílatel</td><td><?php echo maskEmail($udaje['email']); ?></td></tr>
<tr><td>Předmět</td><td>

<select name="predmet" id="predmet">
    <option value="Žádost o navýšení limitu aktivních zařízení">
        Žádost o navýšení limitu aktivních zařízení
    </option>
    <option value="Žádost o smazání účtu">
        Žádost o smazání účtu
    </option>
    <option value="Žádost o změnu e-mailu">
        Žádost o změnu e-mailu
    </option>
    <option value="Žádost o převod zařízení mezi uživateli">
        Žádost o převod zařízení mezi uživateli
    </option>
    <option value="jine">
        Jiné
    </option>
</select>

<div id="vlastniPredmet" style="display: none; margin-top: 10px;">
    <input
        type="text"
        name="vlastni_predmet"
        id="vlastni_predmet"
        placeholder="Zadejte vlastní předmět"
        maxlength="150"
        style="width: 95%;"
    >
</div>



</td></tr>
</table>
<textarea id="zprava" name="zprava" rows="20" cols="100">
</textarea><br>
<button name="akce" value="odeslat" type="submit" class="tlacitko-formulare">Odeslat</button>
</center>
</form>


    <hr>




    <p><a href="uzivatel.php" class="navrat-menu">Návrat do menu</a></p>

</div>


<script>
document.getElementById('predmet').addEventListener('change', function () {

    const vlastni = document.getElementById('vlastniPredmet');
    const vstup = document.getElementById('vlastni_predmet');

    if (this.value === 'jine') {
        vlastni.style.display = 'block';
        vstup.required = true;
    } else {
        vlastni.style.display = 'none';
        vstup.required = false;
        vstup.value = '';
    }

});
</script>


</body>
</html>

