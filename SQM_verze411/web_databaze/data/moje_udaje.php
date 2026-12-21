<?php

require_once __DIR__ . '/_neverejne/spojeni_db.php';
require_once __DIR__ . '/_neverejne/prihlaseni_session.php';
require_once __DIR__ . '/_neverejne/email_crypto.php';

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
        prava,
        max_zarizeni,
        stav_uctu,
        cas_registrace,
        cas_zmeny_hesla,
        verze_hesla,
        graf_nastaveni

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
    $prava,
    $maxZarizeni,
    $stavUctu,
    $casRegistrace,
    $casZmenyHesla,
    $verzeHesla,
    $grafNastaveni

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
    'prava' => $prava,
    'max_zarizeni' => $maxZarizeni,
    'stav_uctu' => $stavUctu,
    'cas_registrace' => $casRegistrace,
    'cas_zmeny_hesla' => $casZmenyHesla,
    'verze_hesla' => $verzeHesla,
    'graf_nastaveni' => $grafNastaveni
);



// Nacteni logovanych udalosti prihlaseneho uzivatele.
$sql = "
    SELECT
        cas_udalosti,
        typ_udalosti,
        USER_id,
        SQM_id
    FROM SQM_udalosti
    WHERE USER_id = ?
    ORDER BY cas_udalosti DESC, inx DESC
";

$stmt = $spojeni->prepare($sql);

if ($stmt === false) {
    throw new RuntimeException(
        'Nepodarilo se pripravit dotaz na udalosti.'
    );
}

$stmt->bind_param('i', $userId);
$stmt->execute();

$stmt->bind_result(
    $casUdalosti,
    $typUdalosti,
    $udalostUserId,
    $udalostSqmId
);

$udalosti = array();

while ($stmt->fetch()) {
    $udalosti[] = array(
        'cas_udalosti' => $casUdalosti,
        'typ_udalosti' => $typUdalosti,
        'USER_id' => $udalostUserId,
        'SQM_id' => $udalostSqmId
    );
}

$stmt->close();



// Textove popisy opravneni.
$popisyPrav = array(
    1 => 'Běžný uživatel',
    2 => 'Rozšířená oprávnění'
);

// Textove popisy stavu uctu.
$popisyStavu = array(
    1 => 'Aktivní',
    2 => 'Pozastavený',
    3 => 'Zablokovaný'
);

// Pomocna funkce pro bezpecny HTML vystup.
function vypisUdaj($hodnota)
{
    if ($hodnota === null || $hodnota === '') {
        return 'Neuvedeno';
    }

    return htmlspecialchars(
        (string) $hodnota,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Částečně zamaskuje viditelný e-mail hvězdičkami.
// Ponechá jen první a poslední písmeno ze jména a domény.
// Ostatní znaky nahradí příslušným počten hvězdiček.
//  Jména a domény kratší než 3 znaky nehvězdičkují.
// TLD se zobrazuje vždy celá bez maskování
// příklady: 
//  'jon.snow@north.com'              --->>> 'j******w@n***h.com'
//  'im@theking.uk'                   --->>> 'im@t*****g.uk'
//  'very_long_name@sub.domain.co.uk' --->>> 'v************e@s***********o.uk'
//  'a@b.shop'                        --->>> 'a@b.shop'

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



$popisPrav = isset($popisyPrav[(int) $udaje['prava']])
    ? $popisyPrav[(int) $udaje['prava']]
    : 'Neznámá hodnota';

$popisStavu = isset($popisyStavu[(int) $udaje['stav_uctu']])
    ? $popisyStavu[(int) $udaje['stav_uctu']]
    : 'Neznámá hodnota';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Moje osobní údaje</title>
    <link rel="stylesheet" href="styl.css?v=<?php
        echo filemtime(__DIR__ . '/styl.css');
    ?>">
</head>
<body>

<div class="obsah-920">

    <h1 class="nadpis1">Moje osobní údaje</h1>

    <p>
        Přehled údajů uložených ve vašem uživatelském účtu.
        Bezpečnostní hodnoty, například hash hesla
        a šifrovací údaje, nejsou zobrazovány.
    </p>

    <table class="tabulka-stanovist tabulka-osobni-udaje">
        <thead>
            <tr>
                <th scope="col">Položka</th>
                <th scope="col">Hodnota</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <th scope="row">USER_id</th>
                <td><?php echo (int) $udaje['USER_id']; ?></td>
            </tr>
            <tr>
                <th scope="row">E-mailová adresa<br>(z bezpečnostních důvodů ji zde částečně skrýváme)</th>
                <td><?php echo vypisUdaj(maskEmail($udaje['email'])); ?></td>
            </tr>
            <tr>
                <th scope="row">Oprávnění</th>
                <td>
                    <?php echo (int) $udaje['prava']; ?>
                    – <?php echo vypisUdaj($popisPrav); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Maximální počet zařízení</th>
                <td><?php echo (int) $udaje['max_zarizeni']; ?></td>
            </tr>
            <tr>
                <th scope="row">Stav účtu</th>
                <td>
                    <?php echo (int) $udaje['stav_uctu']; ?>
                    – <?php echo vypisUdaj($popisStavu); ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Datum registrace</th>
                <td><?php echo vypisUdaj($udaje['cas_registrace']); ?></td>
            </tr>
            <tr>
                <th scope="row">Poslední změna hesla</th>
                <td>
                    <?php echo $udaje['cas_zmeny_hesla'] === null
                        ? 'Dosud nezměněno'
                        : vypisUdaj($udaje['cas_zmeny_hesla']);
                    ?>
                </td>
            </tr>
            <tr>
                <th scope="row">Verze hesla</th>
                <td><?php echo (int) $udaje['verze_hesla']; ?></td>
            </tr>
            <tr>
                <th scope="row">Nastavení grafu</th>
                <td>
                    <?php echo $udaje['graf_nastaveni'] === null
                        ? 'Nenastaveno'
                        : nl2br(
                            vypisUdaj(
                                str_replace(
                                    '&',
                                    "\n",
                                    $udaje['graf_nastaveni']
                                )
                            )
                        );
                    ?>
                </td>
            </tr>
        </tbody>
    </table>



    <hr>

    <h2 class="nadpis2">Zaznamenané události</h2>

    <p>
        Přehled událostí zaznamenaných
        v souvislosti s vaším uživatelským účtem.<br>
        Po 30 dnech jsou záznamy automaticky mazány.
    </p>

    <?php if (empty($udalosti)): ?>

        <p>Pro váš účet nejsou zaznamenány žádné události.</p>

    <?php else: ?>

        <div class="obal-tabulky-udalosti">
            <table class="tabulka-stanovist tabulka-udalosti">
                <thead>
                    <tr>
                        <th scope="col">Datum a čas</th>
                        <th scope="col">Typ události</th>
                        <th scope="col">USER_id</th>
                        <th scope="col">SQM_id</th>
                    </tr>
                </thead>
                <tbody>

                    <?php foreach ($udalosti as $udalost): ?>

                        <tr>
                            <td><?php echo vypisUdaj(
                                $udalost['cas_udalosti']
                            ); ?></td>

                            <td><?php echo vypisUdaj(
                                $udalost['typ_udalosti']
                            ); ?></td>

                            <td><?php echo (int) $udalost['USER_id']; ?></td>

                            <td><?php
                                echo $udalost['SQM_id'] === null
                                    ? ''
                                    : vypisUdaj($udalost['SQM_id']);
                            ?></td>
                        </tr>

                    <?php endforeach; ?>

                </tbody>
            </table>
        </div>

    <?php endif; ?>

    <p>
Ostatní zaznamenané údaje jsou v kompletní podobě přístupné v hlavním menu (Správa stanovišť, Správa zařízení, Prohlížení měření).
    </p>


<P class='nadpis2'>Tabulka rolí v systému</p>

<div class="obal-tabulky-role">
            <table class="tabulka-role">

<TR><TD>Administrátor</TD><TD>Správce webových stránek s přístupem ke zdrojovým kódům a databázovým záznamům.<br>
Osobně řeší výjimečné situace jako převody zařízení mezi uživateli, změny e-mailů a určování správců.</TD></TR>

<TR><TD>Správci</TD><TD>Úzká skupina uživatelů, pracujících na základě smlouvy, která se stará o celkové statistické zpracování všech měřících záznamů všech uživatelů a tvorbu souhrnných anonymizovaných reportů.</TD></TR>

<TR><TD>Uživatelé</TD><TD>Zaregistrovaný majitel měřícího zařízení, který do systému vkládá změřená data a zakládá svá měřící stanoviště.
Může určit, které měřící záznamy (skupiny měření) budou zveřejněny pro návštěvníky formou grafického nebo tabulkového výstupu.<br>
Uživatelé mají plný přístup pouze ke svým datům. 
</TD></TR>

<TR><TD>Návštěvníci</TD><TD>Neregistrované osoby, které si mohou v omezené formě prohlížet změřené hodnoty, které uživatel uvolní pro grafické výstupy</TD></TR>

</table>
</div>

<P class='nadpis2'>Viditelnost informací a důvody jejich shromažďování</p>

<div class="obal-tabulky-role">
            <table class="tabulka-role">
                <thead>

<TR><TH>informace</TH><TH>administrátor</TH><TH>správci</TH><TH>návštěvníci</TH></TR>
                </thead>

<TR><TD><B>Měřící záznamy</B><br>
Hlavní funkce systému - dlouhodobě shromažďovat měřící data.<br>
Součástí mohou být i GPS souřadnice a přesné časy měření.</TD><TD>ANO</TD><TD>ANO</TD><TD>V omezeném rozsahu<br> a jen výslovně povolené<br>skupiny měření.</TD></TR>



<TR><TD><B>ID zařízení a jejich počet</B><br>
Pro správné statistické vyhodnocování měřících záznamů konkrétních přístrojů.</TD><TD>ANO</TD><TD>ANO</TD><TD>ne</TD></TR>

<TR><TD><B>Detail stanoviště</B><br>
Nepovinné upřesnění pozorovacího místa pro samotného uživatele,<br>
nebo pro návštěvníky kterým uživatel měření zpřístupní.
</TD><TD>ANO</TD><TD>ne<br>(jen GPS)</TD><TD>V omezeném rozsahu<br> a jen výslovně povolené<br>skupiny měření.</TD></TR>


<TR><TD><B>E-mailové adresy uživatelů</B><br>
Jako unikátní přihlašovací identifikace uživatele místo uživatelského jména.<br>
Pro možnost obnovení zapomenutého hesla.<br>
Pro osobní kontakt při výjimečných situacích jako je převod zařízení.<br>
Z bezpečnostních důvodů jako jediný ověřený osobní údaj.</TD><TD>ANO</TD><TD>ne</TD><TD>ne</TD></TR>


<TR><TD><B>Uživatelské ID</B><br>
Pro přiřazení měřících záznamů ze společné databáze uživateli.</TD><TD>ANO</TD><TD>ne</TD><TD>ne</TD></TR>



<TR><TD><B>Kopie nahrávaných CSV záznamů</B><br>
Pouze pro zálohovací účely, nebo při zpětné kontrole kalibrace - v systému nepoužito.
</TD><TD>ANO</TD><TD>ne</TD><TD>ne</TD></TR>

<TR><TD><B>Statistiky návštěvnosti</B><br>
Jsou součástí webhostingu, v systému se ale nezpracovávají.</TD><TD>ANO</TD><TD>ne</TD><TD>ne</TD></TR>

<TR><TD><B>Logy provozních událostí</B><br>
Jen pro kontrolu správné funkce systému - registrace, deaktivace zařízení.</TD><TD>ANO<br>(max. 30 dní)</TD><TD>ne</TD><TD>ne</TD></TR>


<TR><TD><B>IP adresa</B><br>
Pouze při registraci jako ochrana před automatickými roboty.</TD><TD>ne</TD><TD>ne</TD><TD>ne</TD></TR>



</table>
</div>
Celá databáze se 1x denně zálohuje na cizí server v zašifrovaném stavu.<br>
Její dešifrování a obnovu v případě havárie může provádět jen administrátor (má kopii klíče).<br>


    <p><a href="uzivatel.php" class="navrat-menu">Návrat do menu</a></p>

<p>
    Podrobné informace o zpracování a ochraně osobních údajů
    naleznete v dokumentu
    <a href="ochrana_osobnich_udaju.php"
       target="_blank"
       rel="noopener noreferrer">
        Informace o zpracování osobních údajů
    </a>.
</p>

</div>

</body>
</html>

