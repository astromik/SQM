<?php
ob_start(); // začni bufferovat výstup


// ze zadane skupiny zjisti ostatni data k zobrazeni. U datumu, casu a casove zony bere prvni zaznam ze skupiny
// u ostatnich dat provadi prumerovani a zaokrouhleni v ramci skupiny (teplota, tlak, elevace ...)
function ostatniData(mysqli $spojeni, int $mereni_skupina): array
  {
    $vysledek = [
        'datum'             => null,
        'cas'               => null,
        'zona'              => null,
        'stanoviste'        => null,                 // v textove podobe (s pripadnym znakem '*' pro prekryvajici se stanoviste)

        'teplota_c'         => null,
        'vlhkost_proc'      => null,
        'tlak'              => null,
        'elevace_slunce'    => null,
        'elevace_mesic'     => null,
        'osvetleni_mesice'  => null,
    ];

    $sql = "
        SELECT
            prvni.datum,
            prvni.cas,
            prvni.zona,
            prvni.stanoviste,

            AVG(s.teplota_c)        AS teplota_c,
            AVG(s.vlhkost_proc)     AS vlhkost_proc,
            AVG(s.tlak)             AS tlak,
            AVG(s.elevace_slunce)   AS elevace_slunce,
            AVG(s.elevace_mesic)    AS elevace_mesic,
            AVG(s.osvetleni_mesice) AS osvetleni_mesice

        FROM SQM_data s

        CROSS JOIN (
            SELECT datum, cas, zona, stanoviste
            FROM SQM_data
            WHERE mereni_skupina = ?
            AND (vyloucit IS NULL OR vyloucit = 0)
            ORDER BY sek_1970 ASC
            LIMIT 1
        ) prvni

        WHERE s.mereni_skupina = ?
          AND (s.vyloucit IS NULL OR s.vyloucit = 0)
    ";

    $stmt = $spojeni->prepare($sql);
    $stmt->bind_param('ii', $mereni_skupina, $mereni_skupina);
    $stmt->execute();

    $res = $stmt->get_result();

    if ($radek = $res->fetch_assoc()) {
        $vysledek = [
            'datum'             => $radek['datum'],
            'cas'               => $radek['cas'],
            'zona'              => $radek['zona'],
            'stanoviste'        => $radek['stanoviste'],                // textove

            'teplota_c'         => round($radek['teplota_c']         , 1),
            'vlhkost_proc'      => round($radek['vlhkost_proc']      , 0),
            'tlak'              => round($radek['tlak']              , 0),
            'elevace_slunce'    => round($radek['elevace_slunce']    , 0),
            'elevace_mesic'     => round($radek['elevace_mesic']     , 0),
            'osvetleni_mesice'  => round($radek['osvetleni_mesice']  , 0),
        ];
    }

    $stmt->close();

    return $vysledek;
  }




// vytahne data ze zadane skupiny a ulozi prumery do pole (serazene podle smeru)
function kratkodobePrumery(mysqli $spojeni, int $mereni_skupina): array
  {
    $vysledek = 
      [
        'sever'     => null,
        'jih'       => null,
        'vychod'    => null,
        'zapad'     => null,
        'zenit'     => null,
      ];

    $sql = "
        SELECT
            CASE
                WHEN smer LIKE 'zenit%' THEN 'zenit'
                ELSE smer
            END AS smer_norm,
            AVG(jas) AS prumer,
            COUNT(*) AS pocet
        FROM SQM_data
        WHERE mereni_skupina = ?
          AND smer IS NOT NULL
          AND smer <> ''
          AND (vyloucit IS NULL OR vyloucit = 0)
        GROUP BY smer_norm
    ";


    $stmt = $spojeni->prepare($sql);
    $stmt->bind_param('i', $mereni_skupina);
    $stmt->execute();

    $res = $stmt->get_result();

    while ($radek = $res->fetch_assoc()) 
      {
        $klic = mb_strtolower(trim($radek['smer_norm']));
        if (array_key_exists($klic, $vysledek)) 
          {
            $vysledek[$klic] = (float) $radek['prumer'];
          }
      }

    $stmt->close();

    return $vysledek;
  }

//Hlavní funkce: podle čísla skupiny vrátí kratkodobé průměry jasu pro zadanou skupinu.
function kratkodobePrumeryProSkupinu(mysqli $spojeni, int $mereni_skupina): array
  {
    $prazdne = [ 'sever' => null, 'jih' => null, 'vychod' => null, 'zapad' => null, 'zenit' => null, ];

    return kratkodobePrumery($spojeni, $mereni_skupina);
  }



// dlouhodobe prumery z konkretniho mista a smeru na zaklade aktualni skupiny

/**
 * Podle čísla skupiny zjistí SQM_id).
 * Vrací null, pokud skupina v databázi neexistuje.
 */
function zjistiSQM_id(mysqli $spojeni, int $mereni_skupina): ?string
  {
    $sql = "SELECT SQM_id FROM SQM_data WHERE mereni_skupina = ? LIMIT 1";
    $stmt = $spojeni->prepare($sql);
    $stmt->bind_param('i', $mereni_skupina);
    $stmt->execute();
    $stmt->bind_result($SQM_id);

    if (!$stmt->fetch()) 
      {
        $stmt->close();
        return null;
      }
    $stmt->close();

    return $SQM_id;
  }



/**
 * Podle čísla skupiny zjistí identifikační označení stanoviště
 * Vrací null, pokud skupina v databázi neexistuje.
 */
function zjistiStanoviste(mysqli $spojeni, int $mereni_skupina): ?int
  {

    $sql = "
              SELECT stanoviste_skupina
              FROM SQM_data
              WHERE mereni_skupina = ?
                AND stanoviste_skupina IS NOT NULL
              ORDER BY sek_1970 ASC
              LIMIT 1
    ";
    $stmt = $spojeni->prepare($sql);
    $stmt->bind_param('i', $mereni_skupina);
    $stmt->execute();
    $stmt->bind_result($stanoviste_skupina);

    if (!$stmt->fetch()) 
      {
        $stmt->close();
        return null;
      }
    $stmt->close();

    return $stanoviste_skupina;
  }

/**
 * Spočítá dlouhodobé průměrné hodnoty jasu pro dané stanoviště,
 * zvlášť pro 5 směrů: sever, jih, vychod, zapad, zenit.
 *
 * Pravidla:
 *  - stanoviště se porovnává podle číselného identifikátoru stanoviste_skupina
 *  - do průměru se zahrnují pouze měření stejného zařízení SQM_id
 *  - záznamy bez určeného směru (NULL nebo prázdný řetězec) se vynechávají
 *  - "zenit (sever)" i "zenit (vychod)" apod. se sloučí do jednoho směru "zenit"
 *
 * Vrací asociativní pole:
 *   ['sever' => float|null, 'jih' => ..., 'vychod' => ..., 'zapad' => ..., 'zenit' => ...]
 * (hodnota null = pro daný směr nejsou na stanovišti žádná data)
 */
function dlouhodobePrumery(mysqli $spojeni, int $stanoviste_skupina, string $SQM_id): array
{
    $vysledek = [
        'sever'  => null,
        'jih'    => null,
        'vychod' => null,
        'zapad'  => null,
        'zenit'  => null,
    ];

    $sql = "
        SELECT
            CASE
                WHEN smer LIKE 'zenit%' THEN 'zenit'
                ELSE smer
            END AS smer_norm,
            AVG(jas) AS prumer,
            COUNT(*) AS pocet
        FROM SQM_data
        WHERE stanoviste_skupina = ?
          AND smer IS NOT NULL
          AND smer <> ''
          AND SQM_id = ?
          AND (vyloucit IS NULL OR vyloucit = 0)
        GROUP BY smer_norm
    ";


    $stmt = $spojeni->prepare($sql);
    $stmt->bind_param('is', $stanoviste_skupina, $SQM_id);
    $stmt->execute();

    $res = $stmt->get_result();

    while ($radek = $res->fetch_assoc()) 
      {
        $klic = mb_strtolower(trim($radek['smer_norm']));
        if (array_key_exists($klic, $vysledek)) 
          {
            $vysledek[$klic] = (float) $radek['prumer'];
          }
      }
    $stmt->close();
    return $vysledek;
  }

/**
 * Hlavní funkce: podle čísla skupiny vrátí dlouhodobé průměry jasu
 * pro stanoviště, které této skupině odpovídá.
 */
function dlouhodobePrumeryProSkupinu(mysqli $spojeni, int $mereni_skupina, string $SQM_id): array
  {
    $prazdne = ['sever' => null, 'jih' => null, 'vychod' => null, 'zapad' => null, 'zenit' => null, ];

    $stanoviste_skupina = zjistiStanoviste($spojeni, $mereni_skupina);  

    if ($stanoviste_skupina === null) 
      {
        return $prazdne; // skupina neexistuje / nemá stanoviste
      }
    return dlouhodobePrumery($spojeni, $stanoviste_skupina, $SQM_id);
  }


// Jednoduchá validace prijate barvy
// Funkce pro validaci hex barvy (3 nebo 6 znaků, bez #)
function is_valid_hex($hex)
  {
    return preg_match('/^[0-9a-fA-F]{3}$|^[0-9a-fA-F]{6}$/', $hex);
  }



require_once __DIR__ . '/_neverejne/spojeni_db.php';


// Kdyz nejsou barvy v adresni radce odeslane, nebo kdyz je nejaka predavana barva nevalidni, pouziji se defaultni barvy
$default = [
    'barva_graf'      =>  '#FF00FF',
    'barva_text'      =>  '#ffffaa',
    'barva_osa'       =>  '#808000',
    'barva_prumer'    =>  '#00FF00',
    'barva_plus'      =>  '#00FFFF',
    'barva_minus'     =>  '#FF0000',
    'barva_tab'       =>  '#A0A0A0',
    'barva_hlavicka'  =>  '#ff9933',
    'barva_txt_hlav'  =>  '#000000',
    'barva_podklad'   =>  '#000028',
           ];

$use_defaults = false;
$colors = [];

// Výchozí hodnoty + bezpečné načtení z GET
$mereni_skupina  = isset($_GET['skupina'])       ? (int) $_GET['skupina']       : 0;      // v adresni radce se bude 'mereni_skupina' oznacovat porad jednoduse 'skupina'

/**
 * Overeni povoleni verejneho zobrazeni skupiny.
 *
 * Graf je pristupny komukoliv, ale pouze pokud
 * je skupina vyslovne oznacena jako verejna.
 */

$sql = "
    SELECT 1
    FROM SQM_povoleni_skupin
    WHERE mereni_skupina = ?
      AND verejna = 1
    LIMIT 1
";

$stmt = $spojeni->prepare($sql);

if ($stmt === false) {
    throw new RuntimeException(
        'Nepodarilo se pripravit kontrolu verejne viditelnosti.'
    );
}

try {
    if (
        !$stmt->bind_param('i', $mereni_skupina) ||
        !$stmt->execute() ||
        !$stmt->store_result()
    ) {
        throw new RuntimeException(
            'Nepodarilo se overit verejnou viditelnost.'
        );
    }

    $povoleno = $stmt->num_rows === 1;

} finally {
    $stmt->close();
}

if (!$povoleno) {
    ob_clean();
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    exit('404 Not Found');
}



$styl            = isset($_GET['styl'])          ? (int) $_GET['styl']          : 7;      // styl grafu (1=graf, 2=tabulka, 4=info pod tabulkou)

foreach ($default as $key => $default_value) 
  {
    if (!isset($_GET[$key]) || !is_valid_hex($_GET[$key]))  // klic chybi, nebo je nevalidni
      {
        $colors[$key] = $default[$key];
      }
    else                                                    // klic a jeho hodnota je v poradku
      {
        $colors[$key] = '#' . $_GET[$key];
      }
  }




$barva_graf      = $colors['barva_graf'];
$barva_hlavicka  = $colors['barva_hlavicka'];
$barva_text      = $colors['barva_text'];
$barva_osa       = $colors['barva_osa'];
$barva_prumer    = $colors['barva_prumer'];
$barva_plus      = $colors['barva_plus'];
$barva_minus     = $colors['barva_minus'];
$barva_tab       = $colors['barva_tab'];
$barva_txt_hlav  = $colors['barva_txt_hlav'];
$barva_podklad   = $colors['barva_podklad'];


// barvy se neprenasi. Tabulka detailu je zobrazena ve stylu stranky SQM
$odkaz_detail = "graf_detail.php?skupina=" . $mereni_skupina; 


$prumery         = kratkodobePrumeryProSkupinu($spojeni, $mereni_skupina);
$SQM_id          = zjistiSQM_id($spojeni, $mereni_skupina);

if ($SQM_id === null)
{
    $celkove_prumery = [
        'sever'  => null,
        'jih'    => null,
        'vychod' => null,
        'zapad'  => null,
        'zenit'  => null
    ];
}
else
{
    $celkove_prumery = dlouhodobePrumeryProSkupinu(
        $spojeni,
        $mereni_skupina,
        $SQM_id
    );
}

$ostatni_data    = ostatniData($spojeni, $mereni_skupina);


// cist z databaze
$sever  = $prumery['sever'];
$vychod = $prumery['vychod'];
$jih    = $prumery['jih'];
$zapad  = $prumery['zapad'];
$zenit  = $prumery['zenit'];

$prumer_sever  =  $celkove_prumery['sever'];
$prumer_vychod =  $celkove_prumery['vychod'];
$prumer_jih    =  $celkove_prumery['jih'];
$prumer_zapad  =  $celkove_prumery['zapad'];
$prumer_zenit  =  $celkove_prumery['zenit'];




// nastaveni stredove polohy
$xstred = 124;
$ystred = 115;

if ($sever > 0)  $ysever  = $ystred - ($sever  - 20)   * 50;            // 20 = stredove MSA; 50 = zvetseni
else             $ysever = 0;


if ($jih > 0)    $yjih = $ystred + ($jih    - 20)   * 50;               // 20 = stredove MSA; 50 = zvetseni
else             $yjih = 0;   

if ($vychod > 0) $xvychod = $xstred + ($vychod - 20)   * 50;            // 20 = stredove MSA; 50 = zvetseni
else             $xvychod = 0;

if ($zapad > 0)  $xzapad  = $xstred - ($zapad  - 20)   * 50;            // 20 = stredove MSA; 50 = zvetseni
else             $xzapad = 0;


$xzenit = $xstred;
$yzenit = $ystred;

if ($zenit !== null)
  {
    $xzenit = $xstred + ((($zenit - 20) * 50) / sqrt(2));
    $yzenit = $ystred - ((($zenit - 20) * 50) / sqrt(2));
  }


// ochrana pred preklopenim hodnoty na opacnou stranu od stredu grafu, nez je ocekavano
//    (napriklad $jih = 19,5 vypocte hodnotu $yjih nad stredovou osou, takze by se zobrazil na severni strane)
// v tom pripade se nastavi na tvrdo stredova hodnota
if ($ysever  > $ystred )   $ysever  = $ystred;
if ($xvychod < $xstred )   $xvychod = $xstred;
if ($yjih    < $ystred )   $yjih    = $ystred;
if ($xzapad  > $xstred )   $xzapad  = $xstred;

// stejna ochrana pred preklopenim hodnoty na opacnou stranu od stredu grafu, se provede i pro zenit
if ($xzenit < $xstred)
  {
    $xzenit = $xstred;
    $yzenit = $ystred;
  }

$ysever_prumer = $ystred;
$yjih_prumer = $ystred;
$xvychod_prumer = $xstred;
$xzapad_prumer = $xstred;

if ($prumer_sever !== null)
{
    $ysever_prumer = $ystred - ($prumer_sever - 20) * 50;
}

if ($prumer_jih !== null)
{
    $yjih_prumer = $ystred + ($prumer_jih - 20) * 50;
}

if ($prumer_vychod !== null)
{
    $xvychod_prumer = $xstred + ($prumer_vychod - 20) * 50;
}

if ($prumer_zapad !== null)
{
    $xzapad_prumer = $xstred - ($prumer_zapad - 20) * 50;
}


$xzenit_prumer = $xstred;
$yzenit_prumer = $ystred;

if ($prumer_zenit !== null)
  {
    $xzenit_prumer = $xstred + ((($prumer_zenit - 20) * 50) / sqrt(2));
    $yzenit_prumer = $ystred - ((($prumer_zenit - 20) * 50) / sqrt(2));
  }

// popis sikme cary s hodnotou $zenit - nad koncem cary
$zenit_txt_posun_x = 10;                                                // posun textu ve smeru cary za jeji konec (px)
$zenit_txt_posun_y = 6;                                                 // posun textu kolmo od cary nahoru (px)
$zenit_txt_x = $xzenit + ($zenit_txt_posun_x - $zenit_txt_posun_y) / sqrt(2);
$zenit_txt_y = $yzenit - ($zenit_txt_posun_x + $zenit_txt_posun_y) / sqrt(2);

// Omezeni polohy popisku zenitu uvnitr SVG.
// Rezerva zohlednuje natoceni textu a jeho delku.
if ($zenit_txt_y < 25)
{
    $posun = 25 - $zenit_txt_y;

    $zenit_txt_y = 25;
    $zenit_txt_x = $zenit_txt_x - $posun;
}


ob_clean(); // zahoď cokoliv, co uniklo z include (BOM, warningy...)
header('Content-Type: image/svg+xml; charset=UTF-8');
echo '<?xml version="1.0" encoding="UTF-8"?>';

switch ($styl)
  {
    case 1:              // jenom tercovy graf
      $x_velikost = 240;
      $y_velikost = 240;
      break;

    case 2:              // jenom tabulka
      $x_velikost = 460;
      $y_velikost = 135;
      break;

    case 3:              // graf + tabulka
      $x_velikost = 240 + 460;
      $y_velikost = 240;
      break;

    case 4:              // jenom info
      $x_velikost = 460;
      $y_velikost = 105;
      break;

    case 5:              // graf + info
      $x_velikost = 240 + 460;
      $y_velikost = 240;
      break;

    case 6:              // tabulka + info
      $x_velikost = 460;
      $y_velikost = 240;
      break;

    case 7:              // graf, tabulka a infotext
    default:
      $x_velikost = 240 + 460;
      $y_velikost = 240;
      $styl = 7;

      break;

  }

echo '<svg width="' . $x_velikost . '" height="' . $y_velikost . '" xmlns="http://www.w3.org/2000/svg">';

// pod celym obrazkem je podkladovy obdelnik se zadanou barvou
echo '<rect x="0" y="0" width="' . $x_velikost . '" height="' . $y_velikost . '" fill="' . $barva_podklad . '"/>';


if ( ($styl & 0b001) == 0b001)       // nahozeny nejnizsi bit stylu vykresluje tercovy graf
  {
    // osovy kriz ve stredove poloze
    echo '<line x1="' . ($xstred-100) . '" y1="' . $ystred . '"   x2="' . ($xstred+100)  . '" y2="' . $ystred . '" stroke=" ' . $barva_osa . '" stroke-width="1"/>';
    echo '<line x1="' . $xstred . '" y1="' . ($ystred-100) . '"   x2="' . $xstred  . '" y2="' . ($ystred+100)   . '" stroke=" ' . $barva_osa . '" stroke-width="1"/>';

    //----------------------------------------------------

    // 1. Zjistíme, které směry máme k dispozici (true/false)
    $hasS = ($sever !== null);
    $hasV = ($vychod !== null);
    $hasJ = ($jih !== null);
    $hasZ = ($zapad !== null);
    $hasN = ($zenit !== null);

    // Existuje alespon jedna aktualni hodnota pod 20 MSA?
    $mimo_rozsah =
        ($sever !== null && $sever < 20) ||
        ($vychod !== null && $vychod < 20) ||
        ($jih !== null && $jih < 20) ||
        ($zapad !== null && $zapad < 20) ||
        ($zenit !== null && $zenit < 20);




    $hasprumS = ($prumer_sever !== null && $prumer_sever >= 20);
    $hasprumV = ($prumer_vychod !== null && $prumer_vychod >= 20);
    $hasprumJ = ($prumer_jih !== null && $prumer_jih >= 20);
    $hasprumZ = ($prumer_zapad !== null && $prumer_zapad >= 20);
    $hasprumN = ($prumer_zenit !== null && $prumer_zenit >= 20);



    // 45 stupnu sikma zenitova cara (pouze pokud byl nejaky zenit zmereny)
        if ($hasN) echo '<line x1="' . $xstred . '" y1="' . $ystred . '"   x2="' . $xzenit  . '" y2="' . $yzenit . '" stroke="' . $barva_graf . '"  stroke-width="3"/>';



    $count = ($hasS ? 1 : 0) + ($hasV ? 1 : 0) + ($hasJ ? 1 : 0) + ($hasZ ? 1 : 0);

    // 2. Vykreslení podle počtu bodů
    if ($count === 4) 
      {
        // Všechny 4 body -> uzavřený čtyřúhelník (pořadí S -> V -> J -> Z)
        $points = "$xstred,$ysever  $xvychod,$ystred  $xstred,$yjih  $xzapad,$ystred";
        echo '<polygon points="' . $points . '" stroke="' . $barva_graf . '" stroke-width="3" fill="none" />';
      } 
    elseif ($count === 3)
      {
        // Chybí právě 1 bod. Podle toho, který chybí, určíme správné pořadí,
        // aby lomená čára nikde nekřížila střed grafu.
        if (!$hasS) $points = "$xvychod,$ystred  $xstred,$yjih  $xzapad,$ystred";    // Chybí Sever -> Východ-Jih-Západ (tvar písmena V)
        if (!$hasV) $points = "$xstred,$yjih  $xzapad,$ystred  $xstred,$ysever";     // Chybí Východ -> Jih-Západ-Sever (tvar sipky vlevo)
        if (!$hasJ) $points = "$xzapad,$ystred  $xstred,$ysever  $xvychod,$ystred";  // Chybí Jih -> Západ-Sever-Východ (tvar písmena A)
        if (!$hasZ) $points = "$xstred,$ysever  $xvychod,$ystred  $xstred,$yjih";    // Chybí Západ -> Sever-Východ-Jih (tvar sipky vpravo)

        echo '<polyline points="' . $points . '" stroke="' . $barva_graf . '" stroke-width="3" fill="none" />';
      }
    elseif ($count === 2) 
      {
        // Chybí 2 body. Zde se čára křížit nemůže, takže stačí vybrat jen ty existující.
        $validPoints = [];
        if ($hasS) $validPoints[] = "$xstred,$ysever";
        if ($hasV) $validPoints[] = "$xvychod,$ystred";
        if ($hasJ) $validPoints[] = "$xstred,$yjih";
        if ($hasZ) $validPoints[] = "$xzapad,$ystred";
        
        $points = implode(" ", $validPoints);
        echo '<polyline points="' . $points . '" stroke="' . $barva_graf . '" stroke-width="3" fill="none" />';
      }
    elseif ($count === 1)
      {
        // Pouze 1 bod -> čára ze středu k danému bodu
        if ($hasS) echo '<line x1="'.$xstred.'" y1="'.$ystred.'" x2="'.$xstred.'" y2="'.$ysever.'"  stroke="' . $barva_graf . '" stroke-width="3" />';
        if ($hasV) echo '<line x1="'.$xstred.'" y1="'.$ystred.'" x2="'.$xvychod.'" y2="'.$ystred.'" stroke="' . $barva_graf . '" stroke-width="3" />';
        if ($hasJ) echo '<line x1="'.$xstred.'" y1="'.$ystred.'" x2="'.$xstred.'" y2="'.$yjih.'"    stroke="' . $barva_graf . '" stroke-width="3" />';
        if ($hasZ) echo '<line x1="'.$xstred.'" y1="'.$ystred.'" x2="'.$xzapad.'" y2="'.$ystred.'"  stroke="' . $barva_graf . '" stroke-width="3" />';
      }



    //-------------------------------------------------
    // soustredne kruznice na kazdem z vrcholu smeru
    if ($hasS) echo '<circle r="' . ($ystred - $ysever)  . '" cx="' . $xstred . '" cy="' . $ystred . '" fill="none" stroke=" ' . $barva_osa . '" stroke-width="1" />';
    if ($hasV) echo '<circle r="' . ($xvychod - $xstred) . '" cx="' . $xstred . '" cy="' . $ystred . '" fill="none" stroke=" ' . $barva_osa . '" stroke-width="1" />';
    if ($hasJ) echo '<circle r="' . ($yjih - $ystred)    . '" cx="' . $xstred . '" cy="' . $ystred . '" fill="none" stroke=" ' . $barva_osa . '" stroke-width="1" />';
    if ($hasZ) echo '<circle r="' . ($xstred-$xzapad)    . '" cx="' . $xstred . '" cy="' . $ystred . '" fill="none" stroke=" ' . $barva_osa . '" stroke-width="1" />';

    // popisy hodnot v grafu (vychod a zapad je otoceny o 27 stupnu, zenit je otoceny o 45 stupnu)
    if ($hasS) echo '<text x="' . $xstred . '" y="12"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">S=' . round($sever,3) . '</text>';
    if ($hasV) echo '<text x="237" y="' . $ystred . '" font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '" transform="rotate(-90 237 ' . $ystred . ')">V=' . round($vychod,3) . '</text>';
    if ($hasJ) echo '<text x="' . $xstred . '" y="228" font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">J=' . round($jih,3) . '</text>';
    if ($hasZ) echo '<text x="20" y="' . $ystred . '"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '" transform="rotate(-90 20 ' . $ystred . ')">Z=' . round($zapad,3) . '</text>';


    if ($hasN) echo '<text x="' . $zenit_txt_x . '" y="' . $zenit_txt_y . '" font-family="Arial" text-anchor="middle" font-size="14" fill="' . $barva_graf . '" transform="rotate(-45 ' . $zenit_txt_x . ' ' . $zenit_txt_y . ')">' . round($zenit,3) . '</text>';



    // kratke kolme usecky pro zobrazeni prumernych hodnot na osach a na zenitove care (pouze pokud nejake prumery pro stanoviste a smer existuji)
    if ($hasprumS) echo '<line x1="' . ($xstred-5) . '" y1="' . $ysever_prumer . '"   x2="' . ($xstred+5)  . '" y2="' . $ysever_prumer . '" stroke=" ' . $barva_prumer . '" stroke-width="3"/>';
    if ($hasprumV) echo '<line x1="' . $xvychod_prumer . '" y1="' . ($ystred + 5) . '"   x2="' . $xvychod_prumer . '" y2="' . ($ystred-5) . '" stroke=" ' . $barva_prumer . '" stroke-width="3"/>';
    if ($hasprumJ) echo '<line x1="' . ($xstred-5) . '" y1="' . $yjih_prumer . '"   x2="' . ($xstred+5) . '" y2="' . $yjih_prumer   . '" stroke=" ' . $barva_prumer . '"  stroke-width="3"/>';
    if ($hasprumZ) echo '<line x1="' . $xzapad_prumer . '" y1="' . ($ystred+5) . '"   x2="' . $xzapad_prumer  . '" y2="' . ($ystred-5) . '" stroke=" ' . $barva_prumer . '"  stroke-width="3"/>';
    if ($hasprumN) echo '<line x1="' . ($xzenit_prumer-3) . '" y1="' . ($yzenit_prumer-3) . '"   x2="' . ($xzenit_prumer+3)  . '" y2="' . ($yzenit_prumer+3) . '" stroke=" ' . $barva_prumer . '"  stroke-width="3"/>';



    // znacka konce aktualni zenitove cary
    if ($hasN) echo '<line x1="' . ($xzenit-3) . '" y1="' . ($yzenit-3) . '"   x2="' . ($xzenit+3)  . '" y2="' . ($yzenit+3) . '" stroke="' . $barva_graf . '"  stroke-width="3"/>';

    // Upozorneni na hodnoty mimo rozsah grafu
    if ($mimo_rozsah)
    {
        echo '<text x="' . $xstred . '" y="' . ($ystred + 30) . '"
              font-family="Arial"
              font-size="11"
              text-anchor="middle"
              fill="' . $barva_text . '">hodnoty mimo rozsah</text>';
    }
    
    $xroh_tabulky = $xstred + 128;   // kdyz se zobrazuje tercovy graf, posouva se pripadna tabulka az za graf
  }
else 
  {
    $xroh_tabulky = 0;   // kdyz se tercovy graf nezobrazuje, zacina se kreslit pripadna tabulka hned od kraje
  }




//-------------------------------------------------
// tabulka databazovych hodnot
//
if ( ($styl & 0b010) == 0b010)       // nahozeny bit1 stylu vykresluje tabulku
  {
    // kresleni bunek

    for ($yrow = 0; $yrow < 5 ; $yrow++)
      {
        if ($yrow == 0)  $startx = 87 + $xroh_tabulky;     // prvni linka je kratsi
        else             $startx = 17 + $xroh_tabulky;     // ostatni linky zacinaji vice vlevo
        echo '<line x1="'.$startx.'" y1="'. (($yrow * 27) + 20) .'" x2="'. ($xroh_tabulky + 439) .'" y2="'. (($yrow * 27) + 20) .'" stroke="' . $barva_tab . '" stroke-width="2" />';
      }

    for ($xrow = 0; $xrow < 7 ; $xrow++)
      {
        if ($xrow == 0)  $starty = 27 + 20;     // prvni linka je kratsi
        else             $starty = 20;          // ostatni linky zacinaji vice nahore
        echo '<line x1="'. (($xrow * 70) + $xroh_tabulky + 18) .'" y1="'. $starty .'" x2="'.  (($xrow * 70) + $xroh_tabulky + 18) .'" y2="'. 128 .'" stroke="' . $barva_tab . '" stroke-width="2" />';
      }



    // Barevne podklady hlavicky tabulky

    // Horni radek - sever, vychod, jih, zapad, zenit
    for ($i = 0; $i < 5; $i++)
    {
        echo '<rect x="' . ($xroh_tabulky + 89 + $i * 70) .
             '" y="21" width="68" height="25" fill="' .
             $barva_hlavicka . '"/>';
    }

    // Levy sloupec - aktualne, prumer, rozdil
    for ($i = 0; $i < 3; $i++)
    {
        echo '<rect x="' . ($xroh_tabulky + 19) .
             '" y="' . (48 + $i * 27) .
             '" width="68" height="25" fill="' .
             $barva_hlavicka . '"/>';
    }


    // textove popisy sloupcu a radek
    echo '<text x="' . ($xroh_tabulky + 120) . '" y="38"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">sever </text>';
    echo '<text x="' . ($xroh_tabulky + 190) . '" y="38"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">východ</text>';
    echo '<text x="' . ($xroh_tabulky + 260) . '" y="38"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">jih</text>';
    echo '<text x="' . ($xroh_tabulky + 330) . '" y="38"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">západ</text>';
    echo '<text x="' . ($xroh_tabulky + 400) . '" y="38"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">zenit</text>';

    echo '<text x="' . ($xroh_tabulky + 50) . '" y="65"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">aktuálně</text>';
    echo '<text x="' . ($xroh_tabulky + 50) . '" y="92"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">průměr</text>';
    echo '<text x="' . ($xroh_tabulky + 50) . '" y="119" font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="12"    fill=" ' . $barva_txt_hlav . '">rozdíl</text>';



    // vetsi cislo skupiny do leveho horniho rohu
    echo '<text x="' . ($xroh_tabulky + 50) . '" y="38"  font-family="Arial" font-weight="bold" text-anchor="middle"   font-size="15"    fill=" ' . $barva_text . '">' . $mereni_skupina . '</text>';




    $sever = ($sever === null) ? '-' : round($sever, 3);
    $vychod = ($vychod === null) ? '-' : round($vychod, 3);
    $jih    = ($jih === null)    ? '-' : round($jih, 3);
    $zapad  = ($zapad === null)  ? '-' : round($zapad, 3);
    $zenit  = ($zenit === null)  ? '-' : round($zenit, 3);


    $prumer_sever  = ($prumer_sever === null)  ? '-' : round($prumer_sever, 3);
    $prumer_vychod = ($prumer_vychod === null) ? '-' : round($prumer_vychod, 3);
    $prumer_jih    = ($prumer_jih === null)    ? '-' : round($prumer_jih, 3);
    $prumer_zapad  = ($prumer_zapad === null)  ? '-' : round($prumer_zapad, 3);
    $prumer_zenit  = ($prumer_zenit === null)  ? '-' : round($prumer_zenit, 3);


    // zaplneni hodnotami z databaze
    //   aktualni hodnoty na prvni radce
    echo '<text x="' . ($xroh_tabulky + 120) . '" y="65"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $sever . '</text>';
    echo '<text x="' . ($xroh_tabulky + 190) . '" y="65"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $vychod . '</text>';
    echo '<text x="' . ($xroh_tabulky + 260) . '" y="65"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $jih . '</text>';
    echo '<text x="' . ($xroh_tabulky + 330) . '" y="65"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $zapad . '</text>';
    echo '<text x="' . ($xroh_tabulky + 400) . '" y="65"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $zenit . '</text>';

    //   dlouhodobe prumery na druhe radce
    echo '<text x="' . ($xroh_tabulky + 120) . '" y="92"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $prumer_sever . '</text>';
    echo '<text x="' . ($xroh_tabulky + 190) . '" y="92"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $prumer_vychod . '</text>';
    echo '<text x="' . ($xroh_tabulky + 260) . '" y="92"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $prumer_jih . '</text>';
    echo '<text x="' . ($xroh_tabulky + 330) . '" y="92"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $prumer_zapad . '</text>';
    echo '<text x="' . ($xroh_tabulky + 400) . '" y="92"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_text . '">' . $prumer_zenit . '</text>';

    //   rozdily na posledni radce
    $rozdil_sever = (
        is_numeric($sever) && is_numeric($prumer_sever)
    ) ? round($sever - $prumer_sever, 3) : '-';

    $rozdil_vychod = (
        is_numeric($vychod) && is_numeric($prumer_vychod)
    ) ? round($vychod - $prumer_vychod, 3) : '-';

    $rozdil_jih = (
        is_numeric($jih) && is_numeric($prumer_jih)
    ) ? round($jih - $prumer_jih, 3) : '-';

    $rozdil_zapad = (
        is_numeric($zapad) && is_numeric($prumer_zapad)
    ) ? round($zapad - $prumer_zapad, 3) : '-';

    $rozdil_zenit = (
        is_numeric($zenit) && is_numeric($prumer_zenit)
    ) ? round($zenit - $prumer_zenit, 3) : '-';



    // tady je rozdil od prumeru znazornen samostatnymi barvami
    $barva_sever = !is_numeric($rozdil_sever)
        ? $barva_text
        : ($rozdil_sever >= 0 ? $barva_plus : $barva_minus);

    $barva_vychod = !is_numeric($rozdil_vychod)
        ? $barva_text
        : ($rozdil_vychod >= 0 ? $barva_plus : $barva_minus);

    $barva_jih = !is_numeric($rozdil_jih)
        ? $barva_text
        : ($rozdil_jih >= 0 ? $barva_plus : $barva_minus);

    $barva_zapad = !is_numeric($rozdil_zapad)
        ? $barva_text
        : ($rozdil_zapad >= 0 ? $barva_plus : $barva_minus);

    $barva_zenit = !is_numeric($rozdil_zenit)
        ? $barva_text
        : ($rozdil_zenit >= 0 ? $barva_plus : $barva_minus);


    echo '<text x="' . ($xroh_tabulky + 120) . '" y="119"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_sever . '">'  . $rozdil_sever . '</text>';
    echo '<text x="' . ($xroh_tabulky + 190) . '" y="119"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_vychod . '">' . $rozdil_vychod . '</text>';
    echo '<text x="' . ($xroh_tabulky + 260) . '" y="119"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_jih . '">'    . $rozdil_jih . '</text>';
    echo '<text x="' . ($xroh_tabulky + 330) . '" y="119"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_zapad . '">'  . $rozdil_zapad . '</text>';
    echo '<text x="' . ($xroh_tabulky + 400) . '" y="119"  font-family="Arial"  text-anchor="middle"   font-size="12"    fill=" ' . $barva_zenit . '">'  . $rozdil_zenit . '</text>';
    $yroh_info = 136;   // tabulka se zobrazuje, infotexty se zobrazuji az pod tabulkou
  }
else
  {
    $yroh_info = 0;  // kdyz se tabulka nezobrazuje, infotexty se zobrazuji od nulove vysky
  }



// ostatni data pod tabulkou
if ( ($styl & 0b100) == 0b100)       // nahozeny bit2 stylu vykresluje ostatni informace
  {
    echo '<text x="' . ($xroh_tabulky + 20) .  '" y="' . ($yroh_info + 14) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">Datum a čas: </text>';
    echo '<text x="' . ($xroh_tabulky + 130) . '" y="' . ($yroh_info + 14) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['datum'] . '&#160;&#160;&#160;' . $ostatni_data['cas'] . '&#160;&#160;&#160;' . $ostatni_data['zona'] .'</text>';

//  echo '<text x="' . ($xroh_tabulky + 410) . '" y="' . ($yroh_info + 14) . '"  font-family="Arial"  text-anchor="end"     font-size="12"    fill=" ' . $barva_text . '" text-decoration="underline">' . $ostatni_data['stanoviste'] .'</text>';
    echo '<text x="' . ($xroh_tabulky + 410) . '" y="' . ($yroh_info + 14) . '"  font-family="Arial" text-decoration="underline" text-anchor="end"     font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['stanoviste'] .'</text>';


    echo '<text x="' . ($xroh_tabulky + 20) .  '" y="' . ($yroh_info + 34) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">Teplota: </text>';
    echo '<text x="' . ($xroh_tabulky + 130) . '" y="' . ($yroh_info + 34) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['teplota_c'] .'°C</text>';

    echo '<text x="' . ($xroh_tabulky + 230) . '" y="' . ($yroh_info + 34) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">Vlhkost: </text>';
    echo '<text x="' . ($xroh_tabulky + 300) . '" y="' . ($yroh_info + 34) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['vlhkost_proc'] .' %</text>';

    echo '<text x="' . ($xroh_tabulky + 20) .  '" y="' . ($yroh_info + 54) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">Tlak: </text>';
    echo '<text x="' . ($xroh_tabulky + 130) . '" y="' . ($yroh_info + 54) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . number_format($ostatni_data['tlak'], 0, '', ' ') .' Pa</text>';  // do tlaku se přidá jeste kvuli prehlednosti mezera na oddeleni radu

    echo '<text x="' . ($xroh_tabulky + 20) .  '" y="' . ($yroh_info + 74) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">Měsíc elevace:</text>';
    echo '<text x="' . ($xroh_tabulky + 130) . '" y="' . ($yroh_info + 74) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['elevace_mesic'] .'°</text>';

    echo '<text x="' . ($xroh_tabulky + 230) . '" y="' . ($yroh_info + 74) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">osvětlení: </text>';
    echo '<text x="' . ($xroh_tabulky + 300) . '" y="' . ($yroh_info + 74) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['osvetleni_mesice'] .' %</text>';


    echo '<text x="' . ($xroh_tabulky + 20) .  '" y="' . ($yroh_info + 94) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">Slunce elevace: </text>';
    echo '<text x="' . ($xroh_tabulky + 130) . '" y="' . ($yroh_info + 94) . '"  font-family="Arial"  text-anchor="start"   font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['elevace_slunce'] .'°</text>';


  }


// klikací oblast pro detailni vypis dat z databaze
echo '<a href="' . $odkaz_detail . '" target="_blank">';
echo '<rect x="0" y="0" width="' . $x_velikost . '" height="' . $y_velikost . '" fill="transparent"/>';
echo '</a>';

if ( ($styl & 0b100) == 0b100)       // nahozeny bit2 stylu vykresluje ostatni informace
  {
    if ($ostatni_data['stanoviste'] != "")     // odkaz na stanoviste se zobrazuje jen v pripade, ze ma stanoviste nejaky nazev
      {
        echo '<text x="' . ($xroh_tabulky + 410) . '" y="' . ($yroh_info + 14) . '"  font-family="Arial"  text-anchor="end"     font-size="12"    fill=" ' . $barva_text . '">' . $ostatni_data['stanoviste'] .'</text>';

        echo '<a href="stanoviste_verejne.php?skupina=' . (int) $mereni_skupina . '" target="_blank">';

        echo '<rect x="' . ($xroh_tabulky + 300) . '" y="' . $yroh_info . '"   width="150" height="20" fill="transparent"/>';
        echo '</a>';
      }

  }


echo '</svg>';

?>
