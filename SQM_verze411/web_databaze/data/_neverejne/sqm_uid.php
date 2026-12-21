<?php

/**
 * Overi format a strukturu SQM_id odvozeneho
 * od 96bitoveho UID procesoru STM32F411.
 *
 * Funkce kontroluje pouze format a ocekavanou strukturu UID.
 * Nedokazuje pravost zarizeni ani jeho vlastnictvi.
 *  priklad:           ID1      ID2      ID3
 *                 0x00290031 30345109 32373331
 *                 0x0029.... ........ ........   // X souradnice na waferu (BCD format = 29)
 *                 0x....0031 ........ ........   // y souradnice na waferu (BCD format = 31)
 *                 0x........ 303451.. 32373331   // LOT number (ASCII = "04Q 2731" )
 *                 0x........ ......09 ........   // cislo waferu (HEX = 9)
 *
 * pro webovou registraci zarizeni s jinymi procesory pouzivam vlastni radu generovanych SQM_id,
 * ktera je vuci originalni rade STM nekolizni ale zachovava moznost testovani casti ciselnych formatu (BCD, ASCII)
 *  priklad:           ID1      ID2      ID3
 *                 0x99991234 643236ED 31313136
 *                 0x9999.... ........ ........   // oznaceni vlastni rady (BCD format = 9999)  (X souradnice na waferu nemuze byt realne nikdy tak velka)
 *                 0x....1234 ........ ........   // ciselna rada 0001 az 9999 (BCD format = 1234) , po dosazeni maxima zacina opet od 1 (0 neni povolena)
 *                 0x........ 643236.. 30393136   // datum generovani kodu ve formatu 'd' & YYMMDD: (ASCII = "d26 0916" = 16.zari 2026)
 *                 0x........ ......ED ........   // jednobajtove CRC vsech predeslych bajtu
 * Pro zachovani unikatnosti se predpoklada, ze za den nebude vygenerovano vice nez 9999 kodu
 */
function jePlatneSqmId($hex_uid)
{
    // Vstup musi byt retezec.
    if (!is_string($hex_uid)) {
        return false;
    }

    // Zakladni syntaxe: 0x + 24 hexadecimalnich znaku.
    if (!preg_match('/\A0x[0-9A-Fa-f]{24}\z/', $hex_uid)) {
        return false;
    }

    // Sjednoceni velikosti pismen.
    $hex = strtoupper(substr($hex_uid, 2));

    // Samé nuly.
    if ($hex === str_repeat('0', 24)) {
       return false;
    }

    // Samé F.
    if ($hex === str_repeat('F', 24)) {
        return false;
    }

    // Jeden opakovany znak.
    if (preg_match('/\A(.)\1{23}\z/', $hex)) {
        return false;
    }

    // Alespon ctyri ruzne hexadecimalni znaky.
    if (count(array_unique(str_split($hex))) < 4) {
        return false;
    }

    // UID[31:0] = souradnice X a Y.
    // Podle pravidel SQM musi byt obe ctyrmistne hodnoty
    // zapisovatelne pouze desetinnymi cislicemi.
    $xy_bcd = substr($hex, 0, 8);

    if (!preg_match('/\A[0-9]{8}\z/', $xy_bcd)) {
        return false;
    }

    $x = (int) substr($xy_bcd, 0, 4);
    $y = (int) substr($xy_bcd, 4, 4);

    if ($x === 0 || $y === 0) {
        return false;
    }

    // UID[39:32] = cislo waferu.
    $wafer = hexdec(substr($hex, 14, 2));

    // LOT NUMBER (je rozdelen na 2 casti UID[63:40] a UID[95:64]): 
    $lot_hex1 = substr($hex, 8, 6);
    $lot_hex2 = substr($hex, 16);
    $lot_hex = $lot_hex1 . $lot_hex2;
    $printable = 0;

    for ($i = 0; $i < strlen($lot_hex); $i += 2) {
        $byte = hexdec(substr($lot_hex, $i, 2));

        if ($byte >= 32 && $byte <= 126) {
            $printable++;
        }
    }

    // vsech 7 bajtu musi byt tisknutelne ASCII.
    if ($printable != 7) {
        return false;
    }


    // pokud se jedná o specialni vlastni řadu (začíná znaky "9999") provádí se ještě další testy
    $x = intval(substr($xy_bcd, 0, 4));

    if ($x == 9999)
    {
        $y = intval(substr($xy_bcd, 4, 4));       // ve vlastní řadě obsahuje tato část pořadové číslo v BCD kódování

        if (($y < 1) || ($y > 9999))
        {
            return false;
        }

        // tvar dYYMMDD
        $lot = '';

        for ($i = 0; $i < strlen($lot_hex); $i += 2)
        {
            $lot .= chr(hexdec(substr($lot_hex, $i, 2)));
        }

        if (!preg_match('/^d\d{6}$/', $lot))      // místo LOT number je tady znak 'd' a datum ve formátu yymmdd
        {
            return false;
        }

        // výpočet CRC
        $crc_calc = crc8($xy_bcd . $lot);          // kontrolní součet se počítá z podpisu ("9999"), pořadového čísla (nnnn) a datumu ve formátu 'd' & "yymmdd"

        $crc_uid = hexdec(substr($hex, 14, 2));        // jednobajtové CRC (dva hexa znaky) se nachází v pozici čísla waferu u originálního kódování UID od ST

        if ($crc_uid != $crc_calc)
        {
            return false;
        }
    }



    return true;
}


/**
 * Overi SQM_id a vrati jej v jednotnem tvaru:
 * 0x + 24 velkych hexadecimalnich znaku.
 *
 * Pri neplatnem vstupu vraci false.
 */
function normalizujSqmId($hex_uid)
{
    if (!jePlatneSqmId($hex_uid)) {
        return false;
    }

    return '0x' . strtoupper(substr($hex_uid, 2));
}






/**
 * Pri generovani vlastni unikatni rady se jako jedna z ochran pouzije CRC-8
 */
function crc8(string $data): int
{
    $crc = 0x00;

    for ($i = 0; $i < strlen($data); $i++)
    {
        $crc ^= ord($data[$i]);

        for ($j = 0; $j < 8; $j++)
        {
            if ($crc & 0x80)
            {
                $crc = (($crc << 1) ^ 0x07) & 0xFF;
            }
            else
            {
                $crc = ($crc << 1) & 0xFF;
            }
        }
    }

    return $crc;
}




/**
 * Vygeneruje vlastní UID na zaklade poradoveho cisla
 * Poradove cislo se uklada v pomocne databazove tabulce SQM_pamet na radce 1 s popisem "počítadlo vlastních unikátních SQM_id"
 * Funkce je volana rucne primo administratorem (soubor data/generuj_sqm_id.php) 
 *    a jeji vystup je zobrazen na strance a zaroven zkontrolovan pres funkci jePlatneSqmId()
 */
function generuj_uid(int $n): string
{
    // podpis + poradove cislo
    $xy = sprintf("9999%04d", $n);

    // LOT = dYYMMDD
    $lot = 'd' . date('ymd');

    // ASCII bez CRC
    $lot_hex =
          sprintf("%02X", ord($lot[0]))        // 'd'
        . sprintf("%02X", ord($lot[1]))        //  Y
        . sprintf("%02X", ord($lot[2]))        //  Y
        . sprintf("%02X", ord($lot[3]))        //  m
        . sprintf("%02X", ord($lot[4]))        //  m
        . sprintf("%02X", ord($lot[5]))        //  d
        . sprintf("%02X", ord($lot[6]));       //  d

    // CRC z XY + LOT
    $crc = crc8($xy . $lot);

    // rozdělení LOT na 3+4 znaky
    $lot1 = substr($lot_hex, 0, 6);
    $lot2 = substr($lot_hex, 6);

    return sprintf(
        "0x%s%s%02X%s",
        $xy,
        $lot1,
        $crc,
        $lot2
    );
}


/**
 * Převádí číslo 0 až 61 na znak '0'-'9', 'A'-'Z' nebo 'a'-'z'.
 */
function prevod_na_char(int $vstup): string
{
    if ($vstup < 10) {
        return chr(ord('0') + $vstup);
    } elseif ($vstup < 36) {
        return chr(ord('A') + $vstup - 10);
    } else {
        return chr(ord('a') + $vstup - 36);
    }
}

/**
 * Vygeneruje 8znakový klíč: 7 náhodných znaků + 1 znak kontrolního součtu.
 */
function web_reg(): string
{
    $soucet = 0;
    $klic = '';

    for ($pozice = 0; $pozice < 7; $pozice++) {
        $nahoda = random_int(0, 61);      // 62 možností
        $soucet += $nahoda;
        $klic .= prevod_na_char($nahoda);
    }

    $soucet = $soucet % 62;
    $klic .= prevod_na_char($soucet);

    return $klic;
}


