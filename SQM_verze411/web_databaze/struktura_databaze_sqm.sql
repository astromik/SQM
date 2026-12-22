-- Adminer 6.3.3 MariaDB 11.8.9-MariaDB-ubu2404-log dump

SET NAMES utf8;
SET time_zone = '+00:00';
SET foreign_key_checks = 0;
SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';

SET NAMES utf8mb4;

CREATE TABLE `SQM_admin_kontrola_stanovist` (
  `id` tinyint(3) unsigned NOT NULL,
  `posledni_kontrola` datetime DEFAULT NULL COMMENT 'Cas posledni dokoncene kontroly v UTC',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;

INSERT INTO `SQM_admin_kontrola_stanovist` (`id`, `posledni_kontrola`) VALUES
(1,	'2026-12-18 05:15:58');

CREATE TABLE `SQM_data` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `polozka` smallint(5) unsigned DEFAULT NULL,
  `adresa_eeprom` int(10) unsigned DEFAULT NULL,
  `sek_1970` int(10) unsigned DEFAULT NULL,
  `datum` char(10) DEFAULT NULL,
  `cas` char(8) DEFAULT NULL,
  `den_v_tydnu` varchar(5) DEFAULT NULL,
  `zona` varchar(10) DEFAULT NULL,
  `jas_pocet` int(11) DEFAULT NULL,
  `jas` decimal(10,3) DEFAULT NULL,
  `adresa` tinyint(3) unsigned DEFAULT NULL,
  `cidlo` tinyint(3) unsigned DEFAULT NULL,
  `poznamka` varchar(20) DEFAULT NULL,
  `stabilita_mereni` varchar(20) DEFAULT NULL,
  `infra` int(11) DEFAULT NULL,
  `full_spektrum` int(11) DEFAULT NULL,
  `integrace_ms` smallint(5) unsigned DEFAULT NULL,
  `citlivost` varchar(10) DEFAULT NULL,
  `teplota_raw` int(11) DEFAULT NULL,
  `teplota_c` decimal(5,2) DEFAULT NULL,
  `vlhkost_raw` int(11) DEFAULT NULL,
  `vlhkost_proc` decimal(6,2) DEFAULT NULL,
  `tlak` int(11) DEFAULT NULL,
  `geo_lat` decimal(9,6) DEFAULT NULL,
  `geo_lon` decimal(9,6) DEFAULT NULL,
  `geo_alt` smallint(6) DEFAULT NULL,
  `naklon` decimal(5,1) DEFAULT NULL,
  `azimut` smallint(6) DEFAULT NULL,
  `elevace_slunce` smallint(6) DEFAULT NULL,
  `elevace_mesic` smallint(6) DEFAULT NULL,
  `osvetleni_mesice` smallint(6) DEFAULT NULL,
  `SQM_id` varchar(30) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  `USER_id` int(10) unsigned DEFAULT NULL,
  `system` varchar(12) DEFAULT NULL,
  `extra1` varchar(10) DEFAULT NULL,
  `extra2` varchar(10) DEFAULT NULL,
  `extra3` varchar(10) DEFAULT NULL,
  `extra4` varchar(10) DEFAULT NULL,
  `smer` varchar(30) DEFAULT NULL,
  `stanoviste` varchar(50) DEFAULT NULL,
  `stanoviste_skupina` int(10) unsigned DEFAULT NULL,
  `mereni_skupina` int(10) unsigned DEFAULT NULL,
  `vyloucit` tinyint(1) unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_sqm_cas` (`SQM_id`,`sek_1970`),
  KEY `idx_user_sqm` (`USER_id`,`SQM_id`),
  KEY `idx_stanoviste_skupina` (`stanoviste_skupina`),
  KEY `idx_sqm_datum_cas` (`SQM_id`,`datum`,`cas`),
  KEY `idx_mereni_skupina` (`mereni_skupina`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci;


CREATE TABLE `SQM_merici_skupiny` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_obnova_hesla` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `USER_id` int(10) unsigned NOT NULL,
  `token_hash` binary(32) NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_token_hash` (`token_hash`),
  KEY `idx_user_id` (`USER_id`),
  KEY `idx_expires_at` (`expires_at`),
  CONSTRAINT `fk_obnova_hesla_uzivatel` FOREIGN KEY (`USER_id`) REFERENCES `SQM_uzivatele` (`USER_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_obnova_hesla_email_limit` (
  `USER_id` int(10) unsigned NOT NULL,
  `posledni_odeslani` datetime NOT NULL,
  `pokus_id` binary(16) DEFAULT NULL,
  PRIMARY KEY (`USER_id`),
  CONSTRAINT `fk_obnova_email_limit_uzivatel` FOREIGN KEY (`USER_id`) REFERENCES `SQM_uzivatele` (`USER_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_obnova_hesla_pokusy` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip_hash` binary(32) NOT NULL,
  `created_at` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ip_created` (`ip_hash`,`created_at`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_pamet` (
  `identifikace_n` int(1) unsigned NOT NULL AUTO_INCREMENT COMMENT 'jedinečně číslované řádky',
  `popis` tinytext NOT NULL COMMENT 'popis paměťové položky',
  `hodnota` int(11) NOT NULL COMMENT 'zapamatovaná hodnota',
  PRIMARY KEY (`identifikace_n`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `SQM_pamet` (`identifikace_n`, `popis`, `hodnota`) VALUES
(1,	'počítadlo vlastních unikátních SQM_id',	1);

CREATE TABLE `SQM_povoleni_skupin` (
  `mereni_skupina` int(10) unsigned NOT NULL COMMENT 'Jedinecne cislo merici skupiny',
  `USER_id` int(10) unsigned NOT NULL COMMENT 'Uzivatel, ktery skupinu importoval',
  `SQM_id` varchar(30) NOT NULL COMMENT 'Identifikator mericiho zarizeni',
  `verejna` tinyint(1) unsigned NOT NULL DEFAULT 0 COMMENT '0 = neverejna, 1 = verejna',
  `cas_prvniho_mereni` datetime NOT NULL COMMENT 'Datum a cas prvniho mereni ve skupine',
  PRIMARY KEY (`mereni_skupina`),
  KEY `idx_povoleni_user_rok` (`USER_id`,`cas_prvniho_mereni`),
  CONSTRAINT `fk_povoleni_uzivatel` FOREIGN KEY (`USER_id`) REFERENCES `SQM_uzivatele` (`USER_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Sprava verejneho zobrazeni mericich skupin';


CREATE TABLE `SQM_prepocet_stanovist` (
  `USER_id` int(10) unsigned NOT NULL,
  `pozadovano` timestamp NOT NULL DEFAULT current_timestamp(),
  `verze` bigint(20) unsigned NOT NULL DEFAULT 1,
  PRIMARY KEY (`USER_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_prihlasovaci_pokusy` (
  `ip_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `pocet_pokusu` int(10) unsigned NOT NULL DEFAULT 0,
  `zacatek_okna` datetime NOT NULL,
  PRIMARY KEY (`ip_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_registrace` (
  `registrace_id` binary(16) NOT NULL COMMENT 'Náhodný jedinečný identifikátor registrační relace',
  `session_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC identifikátoru session pro vazbu na prohlížeč',
  `email_encrypted` varbinary(512) NOT NULL COMMENT 'Zašifrovaná e-mailová adresa pro zasílání ověřovacích zpráv',
  `email_nonce` binary(12) NOT NULL COMMENT 'Nonce použité při šifrování e-mailové adresy',
  `email_blind_index` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC e-mailu pro kontrolu duplicitních registrací',
  `password_hash` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Hash hesla zadaného při registraci',
  `reg_key_hash` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Hash tajného registračního klíče přístroje',
  `SQM_id` varchar(30) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Identifikační číslo přístroje požadovaného k registraci',
  `overovaci_kod_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC ověřovacího kódu zaslaného e-mailem',
  `cas_vytvoreni` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Datum a čas zahájení registrace',
  `cas_expirace` datetime NOT NULL COMMENT 'Datum a čas, po kterém registrace přestává být platná',
  `cas_posledniho_odeslani` datetime NOT NULL COMMENT 'Datum a čas posledního odeslání ověřovacího kódu',
  `pocet_odeslanych_emailu` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT 'Pocet overovacich e-mailu prijatych k odeslani',
  `pocet_chybnych_pokusu` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT 'Počet chybných zadání ověřovacího kódu',
  `odesilani_probiha` tinyint(1) unsigned NOT NULL DEFAULT 0 COMMENT 'Právě probíhá odesílání ověřovacího e-mailu',
  `odesilani_token` binary(16) DEFAULT NULL COMMENT 'Identifikator aktualniho pokusu odeslani',
  PRIMARY KEY (`registrace_id`),
  UNIQUE KEY `uq_registrace_email_blind_index` (`email_blind_index`),
  UNIQUE KEY `uq_registrace_sqm_id` (`SQM_id`),
  KEY `idx_registrace_session_hash` (`session_hash`),
  KEY `idx_registrace_email_blind_index` (`email_blind_index`),
  KEY `idx_registrace_sqm_id` (`SQM_id`),
  KEY `idx_registrace_expirace` (`cas_expirace`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Dočasné registrační relace čekající na ověření e-mailu';


CREATE TABLE `SQM_registrace_limity` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `cas_pokusu` datetime NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ip_cas` (`ip_hash`,`cas_pokusu`),
  KEY `idx_cas` (`cas_pokusu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_stanoviste` (
  `STANOVISTE_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Unikátní primárni index stanoviště',
  `stanoviste_skupina` int(10) unsigned DEFAULT NULL,
  `stanoviste_nazev` varchar(50) NOT NULL COMMENT 'název stanoviště v čistém textu',
  `geo_lat` decimal(9,6) NOT NULL COMMENT 'zeměpisná šířka ve stupních',
  `geo_lon` decimal(9,6) NOT NULL COMMENT 'zeměpisná délka ve stupních',
  `geo_alt` int(4) NOT NULL COMMENT 'nadmořská výška',
  `polomer_m` smallint(5) unsigned DEFAULT NULL COMMENT 'poloměr v okolí souřadnic, který patří ještě ke stanovišti',
  `fotografie` text DEFAULT NULL COMMENT 'odkaz na soubor s panoramatickou fotografií stanoviště',
  `html_popis` text DEFAULT NULL COMMENT 'Popis stanoviště s možností vlkádání odkazů a dalších jednoduchých HTML značek',
  `SQM_id` varchar(30) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'Pro jaké SQM bylo stanoviště založeno',
  `USER_id` int(10) unsigned DEFAULT NULL COMMENT 'Stanoviště může upravovat jen ten uživatel, který ho založil',
  `datum_vytvoreni` datetime DEFAULT NULL COMMENT 'Datum a cas zalozeni stanoviste v UTC',
  `posledni_aktualizace` datetime DEFAULT NULL COMMENT 'Datum a cas posledni upravy stanoviste v UTC',
  PRIMARY KEY (`STANOVISTE_id`),
  UNIQUE KEY `uq_stanoviste_skupina_sqm` (`stanoviste_skupina`,`SQM_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci COMMENT='Tabulka s pozorovacími stanovišti od všech uživatelů';


CREATE TABLE `SQM_stanoviste_skupiny` (
  `stanoviste_skupina` int(10) unsigned NOT NULL AUTO_INCREMENT,
  PRIMARY KEY (`stanoviste_skupina`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;


CREATE TABLE `SQM_udalosti` (
  `inx` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cas_udalosti` timestamp NOT NULL DEFAULT current_timestamp(),
  `typ_udalosti` varchar(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `USER_id` int(10) unsigned DEFAULT NULL,
  `SQM_id` varchar(30) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
  PRIMARY KEY (`inx`),
  KEY `idx_udalosti_cas` (`cas_udalosti`),
  KEY `idx_udalosti_user` (`USER_id`),
  KEY `idx_udalosti_sqm` (`SQM_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE `SQM_uzivatele` (
  `USER_id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Jedinečné interní ID uživatele',
  `email_encrypted` varbinary(512) NOT NULL COMMENT 'Zašifrovaná e-mailová adresa včetně autentizačního tagu',
  `email_nonce` binary(12) NOT NULL COMMENT 'Nonce použité při šifrování e-mailové adresy',
  `email_blind_index` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC-SHA-256 e-mailu pro vyhledávání a kontrolu duplicit',
  `password_hash` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Bezpečný hash uživatelského hesla',
  `prava` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT 'Oprávnění: 1 běžný uživatel, 2 rozšířená oprávnění',
  `max_zarizeni` int(10) unsigned NOT NULL DEFAULT 3 COMMENT 'Maximalni povoleny pocet zarizeni uzivatele',
  `stav_uctu` tinyint(3) unsigned NOT NULL DEFAULT 1 COMMENT 'Stav účtu: 1 aktivní, 2 pozastavený, 3 zablokovaný',
  `cas_registrace` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Datum a čas dokončení registrace',
  `cas_zmeny_hesla` timestamp NULL DEFAULT NULL COMMENT 'Datum a čas poslední změny hesla',
  `verze_hesla` int(10) unsigned NOT NULL DEFAULT 1,
  `graf_nastaveni` varchar(255) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'Uzivatelske nastaveni stylu a barev grafu',
  `zadost_id` timestamp NULL DEFAULT NULL COMMENT 'Při žádosti o generování SQM_id se tu poznamená čas',
  `posledni_generovane_id` tinytext CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL COMMENT 'Poslední ručně vygenerované SQM_id + klíč',
  PRIMARY KEY (`USER_id`),
  UNIQUE KEY `uq_uzivatele_email_blind_index` (`email_blind_index`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Dokončené uživatelské účty';


CREATE TABLE `SQM_zarizeni` (
  `inx` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'Jedinečný interní index záznamu přístroje',
  `SQM_id` varchar(30) NOT NULL COMMENT 'Veřejné unikátní identifikační číslo měřicího přístroje',
  `poznamka` varchar(30) NOT NULL DEFAULT '' COMMENT 'Textovy popis konkretniho zarizeni',
  `reg_key_hash` varchar(255) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'Hash tajného registračního klíče konkrétního přístroje',
  `USER_id` int(10) unsigned NOT NULL COMMENT 'ID vlastníka přístroje, odkaz na SQM_uzivatele.USER_id',
  `cas_prirazeni` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Datum a čas přiřazení přístroje uživateli',
  `aktivni` tinyint(1) unsigned NOT NULL DEFAULT 1 COMMENT 'Možnost deaktivace při poškození nebo ztrátě',
  PRIMARY KEY (`inx`),
  UNIQUE KEY `uq_zarizeni_sqm_id` (`SQM_id`),
  KEY `idx_zarizeni_user_id` (`USER_id`),
  CONSTRAINT `fk_zarizeni_uzivatel` FOREIGN KEY (`USER_id`) REFERENCES `SQM_uzivatele` (`USER_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Měřicí přístroje a jejich přiřazení uživatelům';


CREATE TABLE `SQM_zmeny_emailu` (
  `USER_id` int(10) unsigned NOT NULL COMMENT 'Uživatel, který žádá o změnu e-mailu',
  `novy_email_encrypted` varbinary(512) NOT NULL COMMENT 'Zašifrovaná nová e-mailová adresa',
  `novy_email_nonce` binary(12) NOT NULL COMMENT 'Nonce nové e-mailové adresy',
  `novy_email_blind_index` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'HMAC nové e-mailové adresy',
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL COMMENT 'SHA-256 hash jednorázového tokenu',
  `pocet_pokusu` tinyint(3) unsigned NOT NULL DEFAULT 0 COMMENT 'Počet chybných ověření registračního klíče',
  `cas_vytvoreni` timestamp NOT NULL DEFAULT current_timestamp() COMMENT 'Čas vytvoření žádosti',
  PRIMARY KEY (`USER_id`),
  UNIQUE KEY `uq_zmeny_emailu_token` (`token_hash`),
  CONSTRAINT `fk_zmeny_emailu_uzivatel` FOREIGN KEY (`USER_id`) REFERENCES `SQM_uzivatele` (`USER_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Čekající žádosti o změnu e-mailové adresy';


-- 2026-12-22 05:45:26 UTC
