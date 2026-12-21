<?php

declare(strict_types=1);

/**
 * Mapa sloupců CSV souboru: název DB sloupce => [počáteční pozice (1-based), délka].
 * Pozice odpovídají vzorovému souboru 20250919.csv (ověřeno na celém souboru -
 * všechny řádky mají přesně 256 znaků). Platí bez ohledu na to, jaký oddělovač
 * je nastavený (středník/čárka/tabulátor), pokud je to vždy jeden znak -
 * šířka polí se tím nemění.
 */
const CSV_SLOUPCE = 
  [
    'polozka'          => [2,   5],
    'adresa_eeprom'    => [10,  6],
    'sek_1970'         => [19, 10],
    'datum'            => [32, 10],
    'cas'              => [45,  8],
    'den_v_tydnu'      => [56,  2],
    'zona'             => [61,  4],
    'jas_pocet'        => [68,  5],
    'jas'              => [76,  6],
    'adresa'           => [85,  2],
    'cidlo'            => [90,  2],
    'poznamka'         => [95,  5],
    'stabilita_mereni' => [103, 8],
    'infra'            => [114, 5],
    'full_spektrum'    => [122, 5],
    'integrace_ms'     => [130, 3],
    'citlivost'        => [136, 5],
    'teplota_raw'      => [144, 5],
    'teplota_c'        => [152, 6],
    'vlhkost_raw'      => [161, 5],
    'vlhkost_proc'     => [169, 6],
    'tlak'             => [178, 6],
    'geo_lat'          => [187, 10],
    'geo_lon'          => [200, 11],
    'geo_alt'          => [214, 5],
    'naklon'           => [222, 6],
    'azimut'           => [231, 3],
    'elevace_slunce'   => [237, 4],
    'elevace_mesic'    => [244, 4],
    'osvetleni_mesice' => [251, 4],
    'SQM_id'           => [258, 26],
    'system'           => [287, 11],
    'extra1'           => [301,  6],           // nepovinný sloupec
    'extra2'           => [310,  6],           // nepovinný sloupec
    'extra3'           => [319,  6],           // nepovinný sloupec
    'extra4'           => [328,  6]            // nepovinný sloupec

  ];

/** Datový typ jednotlivých sloupců - řídí, jak se převádí syrový text na hodnotu. */
const CSV_TYP = 
  [
    'polozka'          => 'int',
    'adresa_eeprom'    => 'int',
    'sek_1970'         => 'int',
    'datum'            => 'text',
    'cas'              => 'text',
    'den_v_tydnu'      => 'text',
    'zona'             => 'text',
    'jas_pocet'        => 'int',
    'jas'              => 'float',
    'adresa'           => 'int',
    'cidlo'            => 'int',
    'poznamka'         => 'text',
    'stabilita_mereni' => 'text',
    'infra'            => 'int',
    'full_spektrum'    => 'int',
    'integrace_ms'     => 'int',
    'citlivost'        => 'text',
    'teplota_raw'      => 'int',
    'teplota_c'        => 'float',
    'vlhkost_raw'      => 'int',
    'vlhkost_proc'     => 'float',
    'tlak'             => 'int',
    'geo_lat'          => 'float',
    'geo_lon'          => 'float',
    'geo_alt'          => 'int',
    'naklon'           => 'float',
    'azimut'           => 'int',
    'elevace_slunce'   => 'int',
    'elevace_mesic'    => 'int',
    'osvetleni_mesice' => 'int',
    'SQM_id'           => 'text',
    'system'           => 'text',
    'extra1'           => 'text',           // nepovinný sloupec
    'extra2'           => 'text',           // nepovinný sloupec
    'extra3'           => 'text',           // nepovinný sloupec
    'extra4'           => 'text'            // nepovinný sloupec
  ];

const POVOLENE_POZNAMKY = ['tl_OK', 'tl_UP', 'tl_DN', 'auto'];


// --- pomocné funkce pro parsování ---------------------------------------

/** Hodnota tvořená jen pomlčkami (případně prázdná) = chybějící údaj. */
function jeChybejiciHodnota(string $hodnota): bool
  {
    return $hodnota === '' || preg_match('/^-+$/', $hodnota) === 1;
  }

/** Převede syrový (oříznutý) text na hodnotu podle typu sloupce, nebo null. */
function prevedHodnotu(string $hodnota, string $typ)
  {
    $hodnota = trim($hodnota);

    if (jeChybejiciHodnota($hodnota)) 
      {
        return null;
      }

    switch ($typ) 
      {
        case 'int':
            return (int) $hodnota;
        case 'float':
            // desetinný oddělovač může být čárka i tečka - sjednotíme na tečku
            return (float) str_replace(',', '.', $hodnota);
        case 'text':
        default:
            return $hodnota;
      }
  }

/**
 * Rozparsuje jeden řádek CSV (bez konce řádku) podle pevných pozic
 * na asociativní pole [název_sloupce => hodnota].
 */
function rozparsujRadek(string $radek): array
  {
    $vysledek = [];

    $delkaRadky = strlen($radek);

    foreach (CSV_SLOUPCE as $nazev => $pozice) 
      {
        [$start, $delka] = $pozice;

        if ($start >= $delkaRadky && $start >= 301 )         // Ve smycce foreach se jedna o nepovinne "extra" sloupce, ale skutecna radka je kratsi
          {
            break;                                           // proto se zbyle sloupce preskoci bez vyvolani chyby 
          }

        $syrovaHodnota = substr($radek, $start - 1, $delka);
        if ( $syrovaHodnota === false || strlen($syrovaHodnota) !== $delka)
          {
            throw new InvalidArgumentException('Neuplny nebo poskozeny CSV radek.  ' . $start . '...' . $delka . '...' . $delkaRadky);
          }
        $vysledek[$nazev] = prevedHodnotu($syrovaHodnota, CSV_TYP[$nazev]);
      }

    return $vysledek;
  }


/**
 * Zjisti, zda prvni radek CSV obsahuje hlavicku.
 *
 * Prvni sloupec obsahuje cislo polozky.
 * Pokud neni ciselny, povazujeme radek za hlavicku.
 */
function maCsvHlavicku(string $radek): bool
{
    $polozka = trim(substr($radek, 1, 5));

    return !ctype_digit($polozka);
}



