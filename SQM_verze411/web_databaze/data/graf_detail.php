<?php
ob_start();
?><html>
<HEAD>
<TITLE></TITLE>
<base target="_blank">
<link href="styl.css" rel="stylesheet" type="text/css">
<meta charset="UTF-8"> </HEAD>

<BODY>
<?php

// Jednoduchá validace prijate barvy
// Funkce pro validaci hex barvy (3 nebo 6 znaků, bez #)
function is_valid_hex($hex)
  {
    return preg_match('/^[0-9a-fA-F]{3}$|^[0-9a-fA-F]{6}$/', $hex);
  }


// Připojení k databázi
require_once __DIR__ . '/_neverejne/spojeni_db.php';



// vzdy se pouziji defaultni barvy obvykle na SQM webu
$default = [
    'barva_tab'       =>  '#FFFFFF',
    'barva_text'      =>  '#ffffaa',
    'barva_hlavicka'  =>  '#ff9933',
    'barva_txt_hlav'  =>  '#000000',
    'barva_podklad'   =>  '#000028',
           ];

$colors = [];

// Výchozí hodnoty + bezpečné načtení z GET
$mereni_skupina       = isset($_GET['skupina'])       ? (int) $_GET['skupina']       : 0;

/**
 * Kontrola povoleni verejneho zobrazeni skupiny.
 * Neexistujici a neverejne skupiny vraceji HTTP 404.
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
    header('Cache-Control: no-store');
    exit;
}



foreach ($default as $key => $default_value) 
  {
    if (!isset($_GET[$key]) || !is_valid_hex($_GET[$key]))  // klic je nevalidni
      {
        $colors[$key] = $default[$key];
      }
    else                                                    // klic a jeho hodnota je v poradku
      {
        $colors[$key] = '#' . $_GET[$key];
      }
  }

$barva_tab      = $colors['barva_tab'];
$barva_text     = $colors['barva_text'];
$barva_hlavicka = $colors['barva_hlavicka'];
$barva_txt_hlav = $colors['barva_txt_hlav'];


// 1. Bezpečnostní kontrola parametru 'skupina'
if (!isset($_GET['skupina']) || !ctype_digit($_GET['skupina'])) {
    echo '<p style="color: red; font-weight: bold;">Varování: Parametr "skupina" musí být zadán a musí obsahovat pouze celé číslo!</p>';
    exit;
}

$mereni_skupina = (int)$_GET['skupina'];

// 2. Test počtu záznamů v databázi pro danou skupinu
$sql_count = "SELECT COUNT(*) AS pocet FROM `SQM_data` WHERE `mereni_skupina` = ?";
$stmt_count = mysqli_prepare($spojeni,$sql_count);

if ($stmt_count) {
    mysqli_stmt_bind_param($stmt_count, "i", $mereni_skupina);
    mysqli_stmt_execute($stmt_count);
    $res_count = mysqli_stmt_get_result($stmt_count);
    $row_count = mysqli_fetch_assoc($res_count);
    $pocet_zaznamu =$row_count['pocet'];
    mysqli_stmt_close($stmt_count);
} else {
    echo '<p style="color: red;">Chyba při přípravě dotazu.</p>';
    exit;
}

// Pokud nebyly nalezeny žádné záznamy, nezobrazovat nic (ani hlavičku)
if ($pocet_zaznamu == 0) {
    exit;
}

// Pokud je záznamů více než 100, vypsat varování a tabulku nezobrazovat
if ($pocet_zaznamu > 100) {
    echo '<p style="color: red; font-weight: bold;">Varování: Počet záznamů (' . $pocet_zaznamu . ') překročil povolenou hranici 100 záznamů.</p>';
    exit;
}

// 3. Výběr dat se řazením podle 'sek_1970' vzestupně, navstevnikovi se zobrazuji jen vybrane sloupce
$sql_data = "SELECT
                CONCAT_WS(' ',
                    datum,
                    cas,
                    zona,
                    CONCAT('(', den_v_tydnu, ')')
                ) AS `Datum a cas mereni`,
                    jas,
                    infra,
                    full_spektrum,
                    citlivost,
                    smer,
                    stanoviste,
                    vyloucit

              FROM `SQM_data` WHERE `mereni_skupina` = ? ORDER BY `sek_1970` ASC";




$stmt_data = mysqli_prepare($spojeni,$sql_data);

if ($stmt_data) {
    mysqli_stmt_bind_param($stmt_data, "i", $mereni_skupina);
    mysqli_stmt_execute($stmt_data);
    $result = mysqli_stmt_get_result($stmt_data);

    // Načtení názvů sloupců pro hlavičku tabulky
    $fields = mysqli_fetch_fields($result);

    // CSS styly pro nezalamování textu v buňkách (white-space: nowrap) a přehledné zobrazení
    echo '<style>
        .table-container {
            padding: 20px; /* Odsazení od okrajů stránky */
            overflow-x: auto; /* Povolí posuvník, pokud je tabulce úzká obrazovka */
        }
        .db-table {
            border-collapse: collapse;
            font-family: sans-serif;
            font-size: 14px;
            color: ' . $barva_text . ';
        }
        .db-table th, .db-table td {
            border: 1px solid ' . $barva_tab . ';
            padding: 6px 10px;
            white-space: nowrap; /* Zajišťuje nezalamování textu */
            text-align: center;
        }
        .db-table th {
            background-color: ' . $barva_hlavicka . ';
            text-align: center;
            color: ' . $barva_txt_hlav . ';
        }
    </style>';

    // Zobrazení obalového divu a tabulky
    echo '<div class="table-container">';
    echo '<table class="db-table">';
    // Generování hlavičky z názvů sloupců databáze
    echo '<thead><tr>';
    foreach ($fields as$field) {
        echo '<th>' . htmlspecialchars($field->name) . '</th>';
    }
    echo '</tr></thead>';

    // Výpis jednotlivých řádků s daty
    echo '<tbody>';
    while ($row = mysqli_fetch_assoc($result)) {
        echo '<tr>';

        foreach ($row as $nazev_sloupce => $value)
        {
            if ($nazev_sloupce === 'vyloucit')
            {
                $value = ((string)$value === '1')
                    ? 'vyloučeno'
                    : '';
            }

            echo '<td>' . htmlspecialchars(
                (string)($value ?? ''),
                ENT_QUOTES,
                'UTF-8'
            ) . '</td>';
        }


        echo '</tr>';
    }
    echo '</tbody>';

    echo '</table>';
    echo '</div>'; // Uzavření kontejneru

    mysqli_stmt_close($stmt_data);
} else {
    echo '<p style="color: red;">Chyba při načítání dat.</p>';
}

// Uzavření spojení
mysqli_close($spojeni);
?>


</BODY>
</HTML>
