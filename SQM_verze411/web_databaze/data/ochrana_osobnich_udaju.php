<?php
// Veřejná informační stránka; nevyžaduje přihlášení ani připojení k databázi.
?>
<!DOCTYPE html>
<html lang="cs">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ochrana osobních údajů – SQM</title>
    <link rel="stylesheet" href="styl.css?v=<?php echo filemtime(__DIR__ . '/styl.css'); ?>">
    <style>
        .gdpr-dokument { max-width: 850px; margin: 0 auto; line-height: 1.65; }
        .gdpr-dokument h2 { margin-top: 2rem; }
        .gdpr-dokument h3 { margin-top: 1.25rem; margin-bottom: .35rem; }
        .gdpr-dokument p { margin-top: .5rem; }
        .gdpr-dokument li { margin-bottom: .3rem; }
        .gdpr-dokument a { overflow-wrap: anywhere; }
        .gdpr-podnadpis { color: #666; }
    </style>
</head>
<body>
<main class="registrace-obsah gdpr-dokument">
<h1 class="nadpis1">Ochrana osobních údajů v systému SQM</h1>
<p class="gdpr-podnadpis">Informace o zpracování osobních údajů podle nařízení Evropského parlamentu a Rady (EU) 2016/679 (GDPR)</p>
<h2>1. Provozovatel systému</h2>
<p>Systém SQM je nekomerční projekt zaměřený na dlouhodobé sledování a vyhodnocování světelného znečištění noční oblohy. Jeho účelem je shromažďování měření prováděných dobrovolnými uživateli, jejich odborné vyhodnocování, sledování dlouhodobých změn a poskytování informací využitelných například při výběru vhodných astronomických pozorovacích stanovišť. Správcem osobních údajů je: Milan Krúpa Kontaktní e-mail:                 <a href="mailto:admin@astromik.org">admin@astromik.org</a> Provozovatel odpovídá za způsob zpracování osobních údajů v systému SQM a za vyřizování žádostí týkajících se jejich ochrany.</p>
<h2>2. Jaké údaje systém shromažďuje</h2>
<p>Při registraci uživatele je vyžadována pouze platná e-mailová adresa a vytvoření přístupového hesla. Systém nevyžaduje skutečné jméno uživatele, adresu bydliště, datum narození, telefonní číslo ani jiné obdobné identifikační údaje. V souvislosti s provozem systému mohou být zpracovávány následující údaje:</p>
<h3>E-mailová adresa</h3>
<p>Slouží jako jednoznačný přihlašovací identifikátor, k obnově zapomenutého hesla, ověřování změn účtu a k nezbytné komunikaci s uživatelem. E-mailové adresy jsou v databázi ukládány v šifrované podobě.</p>
<h3>Přístupové heslo</h3>
<p>Slouží k ověření oprávnění uživatele při přihlašování. Hesla nejsou ukládána v čitelné podobě, ale prostřednictvím zabezpečených kryptografických otisků.</p>
<h3>Interní identifikátor uživatele</h3>
<p>Každému účtu je přiřazeno jedinečné číselné označení, které umožňuje propojit uživatelský účet s jeho zařízeními, stanovišti a měřenými záznamy.</p>
<h3>Informace o měřicích zařízeních</h3>
<p>Systém eviduje identifikátory zařízení přiřazených jednotlivým uživatelům a údaje nezbytné pro jejich správu.</p>
<h3>Měřené záznamy</h3>
<p>Základním účelem systému je dlouhodobé uchovávání výsledků měření. Tyto záznamy mohou obsahovat přesné datum a čas měření, GPS souřadnice, identifikátor zařízení a naměřené hodnoty.</p>
<h3>Informace o měřicích stanovištích</h3>
<p>Uživatel může dobrovolně vytvořit měřicí stanoviště a doplnit jeho název, popis, zeměpisné souřadnice nebo fotografii.</p>
<h3>Provozní události</h3>
<p>Systém zaznamenává vybrané události související se správou uživatelských účtů a zařízení, například registraci uživatele, aktivaci či deaktivaci zařízení nebo změnu e-mailové adresy. Tyto záznamy obsahují čas události, její typ a příslušné interní identifikátory. Neobsahují přímo e-mailovou adresu ani IP adresu.</p>
<h3>IP adresa při registraci</h3>
<p>Při registraci může být IP adresa použita k ochraně proti automatizovanému zakládání účtů. Pro tento účel se ukládá její kryptografický otisk, nikoliv původní IP adresa v čitelné podobě. Nezávisle na této funkci mohou vznikat technické přístupové záznamy provozovatele webhostingu.</p>
<h3>Archivní soubory měření</h3>
<p>Původní soubory CSV nahrané uživateli mohou být uchovávány pro pozdější ověření správnosti historických měření, včetně údajů potřebných ke kontrole kalibrace měřicích zařízení.</p>
<h2>3. Účely a právní základy zpracování</h2>
<p>Osobní údaje jsou zpracovávány pouze v rozsahu potřebném pro fungování systému SQM a naplňování jeho odborného účelu. Zpracování zahrnuje zejména:</p>
<ul>
<li>vedení uživatelských účtů a zabezpečení přístupu k nim,</li>
<li>evidenci a správu měřicích zařízení,</li>
<li>ukládání a zobrazování měřených hodnot,</li>
<li>správu měřicích stanovišť,</li>
<li>zajištění bezpečnosti a správné funkce systému,</li>
<li>nezbytnou komunikaci s uživateli,</li>
<li>dlouhodobé odborné a statistické vyhodnocování měření.</li>
</ul>
<p>Údaje nezbytné pro založení a provoz uživatelského účtu jsou zpracovávány za účelem poskytování služby registrovanému uživateli, zpravidla na základě plnění smluvního vztahu podle čl. 6 odst. 1 písm. b) GDPR. Údaje potřebné pro ochranu systému, řešení provozních problémů a zachování odborné hodnoty historických měření mohou být zpracovávány na základě oprávněných zájmů provozovatele podle čl. 6 odst. 1 písm. f) GDPR, pokud nad těmito zájmy nepřevažují práva a svobody dotčených osob. Veřejné zpřístupňování jednotlivých skupin měření a souvisejících informací o měřicích stanovištích je dobrovolnou funkcí systému SQM. Uživatel sám rozhoduje o jejím využití. Pokud zveřejňované informace představují osobní údaje, jsou zpracovávány v rozsahu nezbytném pro poskytnutí této uživatelem zvolené funkce služby, na základě čl. 6 odst. 1 písm. b) GDPR. Uživatel může veřejné zpřístupnění kdykoliv vypnout. Tím není dotčena možnost, že si třetí osoby v době zveřejnění pořídily kopie dostupných informací.</p>
<h3>Dobrovolné zveřejňování měření a informací o stanovištích</h3>
<p>Registrovaný uživatel samostatně rozhoduje o veřejném zpřístupnění jednotlivých skupin svých měření. Zveřejněné skupiny mohou být prohlíženy prostřednictvím veřejných odkazů bez nutnosti registrace nebo přihlášení. Součástí veřejného grafického výstupu může být také detail přiřazeného měřicího stanoviště, včetně jeho názvu, přesných zeměpisných souřadnic, popisu a fotografie. Dříve pořízené kopie veřejně dostupných údajů však nelze zpětně odstranit. Veřejné zpřístupňování jednotlivých skupin měření je dobrovolnou funkcí systému SQM. Uživatel sám rozhoduje, které skupiny zveřejní. Zveřejněním skupiny měření se současně zpřístupní také dostupné informace o přiřazeném měřicím stanovišti, zejména jeho název, popis, zeměpisné souřadnice a fotografie. Pokud zveřejňované informace představují osobní údaje, může být jejich zpracování založeno na čl. 6 odst. 1 písm. b) GDPR, pokud je nezbytné pro poskytnutí uživatelem zvolené funkce služby. Uživatel může zveřejnění jednotlivých skupin kdykoliv zrušit. Dříve pořízené kopie veřejně dostupných informací však nelze zpětně odstranit.</p>
<h2>4. Přístup k uloženým údajům</h2>
<p>Přístup k údajům je omezen podle role jednotlivých osob v systému.</p>
<h3>Administrátor</h3>
<p>Zajišťuje provoz systému, správu uživatelských účtů a řešení výjimečných situací. Má technický přístup k databázi a souvisejícím souborům.</p>
<h3>Odborní správci</h3>
<p>Vybraní spolupracovníci mohou mít přístup k měřeným záznamům všech uživatelů za účelem odborného a statistického vyhodnocování. Nemají přístup k přihlašovacím heslům ani e-mailovým adresám uživatelů. Přístup k neveřejným údajům je určen pouze pro činnosti související s projektem SQM. Spolupracovníci jsou povinni zachovávat důvěrnost těchto informací.</p>
<h3>Registrovaný uživatel</h3>
<p>Má přístup k údajům svého účtu, svým zařízením, stanovištím a příslušným měřeným záznamům.</p>
<h3>Neregistrovaný návštěvník</h3>
<p>Může prohlížet pouze údaje, které byly určeny k veřejnému zpřístupnění.</p>
<h3>Poskytovatel webhostingu</h3>
<p>Poskytovatel technické infrastruktury může mít v nezbytném rozsahu přístup k uloženým údajům při správě serveru, údržbě nebo řešení technických problémů.</p>
<h2>5. Veřejné zpřístupňování měření</h2>
<p>Registrovaný uživatel může rozhodnout, které skupiny jeho měření budou veřejně přístupné. Veřejně zpřístupněná měření mohou být zobrazována v grafické nebo tabulkové podobě. Veřejné výstupy neobsahují e-mailovou adresu, interní identifikátor uživatele ani identifikátor měřicího zařízení. Pokud uživatel zveřejní informace o měřicím stanovišti, mohou být návštěvníkům dostupné také jeho název, popis, fotografie a přesné zeměpisné souřadnice. Upozornění: Přesné souřadnice nebo fotografie mohou umožnit rozpoznání konkrétního místa, případně jeho spojení s určitou osobou. Uživatel by proto měl zveřejňovat pouze takové informace, u nichž si je vědom možných důsledků. Uživatel může veřejné zpřístupnění měření následně vypnout. Tím se zabrání jejich dalšímu zobrazování prostřednictvím systému SQM. Provozovatel však nemůže zajistit odstranění kopií, které si jiné osoby pořídily v době, kdy byly informace veřejně dostupné.</p>
<h2>6. Doba uchovávání údajů</h2>
<h3>Uživatelské účty</h3>
<p>Údaje uživatelského účtu jsou uchovávány po dobu jeho existence. Samotná dlouhodobá neaktivita není automatickým důvodem k odstranění účtu.</p>
<h3>Provozní události</h3>
<p>Záznamy o vybraných provozních událostech jsou určeny k uchovávání po dobu 30 dní, po jejímž uplynutí budou automaticky odstraňovány.</p>
<h3>Měřené záznamy</h3>
<p>Měřené hodnoty jsou určeny k dlouhodobému uchovávání po dobu existence odborného projektu, protože jejich význam spočívá mimo jiné v možnosti porovnávání výsledků v průběhu mnoha let.</p>
<h3>Archivní soubory CSV</h3>
<p>Původní soubory měření mohou být dlouhodobě uchovávány pro kontrolu historických výsledků a kalibračních údajů.</p>
<h3>Záložní kopie</h3>
<p>Odstraněné údaje mohou po omezenou dobu zůstávat v pravidelných technických zálohách. Předpokládaná doba jejich nahrazení novějšími zálohami je nejvýše sedm dní.</p>
<h2>7. Změna e-mailové adresy</h2>
<p>Uživatel, který potřebuje změnit svou přihlašovací e-mailovou adresu, kontaktuje administrátora systému prostřednictvím své dosavadní registrované adresy. Administrátor zahájí zabezpečený postup změny a poskytne uživateli příslušný odkaz. Změna je dokončena po úspěšném provedení předepsaného ověření. Pokud uživatel ztratil přístup ke své dosavadní e-mailové schránce, může kontaktovat administrátora a požádat o individuální řešení.</p>
<h2>8. Práva uživatelů</h2>
<p>Uživatel má v rozsahu stanoveném GDPR zejména právo:</p>
<ul>
<li>získat informace o zpracování svých osobních údajů,</li>
<li>požádat o přístup ke svým osobním údajům a jejich kopii,</li>
<li>požádat o opravu nepřesných údajů,</li>
<li>požádat o výmaz osobních údajů,</li>
<li>požádat o omezení zpracování,</li>
<li>vznést námitku proti zpracování založenému na oprávněném zájmu,</li>
<li>na přenositelnost údajů, pokud jsou splněny zákonné podmínky,</li>
<li>odvolat souhlas, pokud je konkrétní zpracování založeno na souhlasu.</li>
</ul>
<p>Základní informace o účtu, zařízeních, stanovištích a měřeních jsou registrovanému uživateli dostupné prostřednictvím webového rozhraní. O poskytnutí dalších informací nebo kopie osobních údajů může uživatel požádat administrátora. Žádosti jsou vyřizovány bez zbytečného odkladu, zpravidla nejpozději do jednoho měsíce od jejich obdržení. Uživatel má rovněž právo podat stížnost u Úřadu pro ochranu osobních údajů (www.uoou.gov.cz).</p>
<h2>9. Zrušení uživatelského účtu</h2>
<p>Uživatel může kdykoliv požádat o zrušení svého účtu. Žádost se zasílá administrátorovi z aktuálně registrované e-mailové adresy. Před provedením nevratných operací může být vyžadováno další přiměřené ověření oprávněnosti žádosti. Při zrušení účtu budou provedeny zejména následující operace:</p>
<ol>
<li>Odstranění uživatelského účtu včetně přihlašovacích údajů a e-mailové adresy.</li>
<li>Odstranění uživatelem vytvořených měřicích stanovišť a souvisejících fotografií.</li>
<li>Zrušení veřejného zpřístupnění všech měření daného uživatele.</li>
<li>Odstranění přiřazení měřicích zařízení k uživatelskému účtu tak, aby bylo možné zařízení znovu registrovat.</li>
<li>Nahrazení identifikátoru uživatele v historických měřeních hodnotou 0.</li>
<li>Odstranění nebo odpovídající omezení souvisejících provozních záznamů.</li>
</ol>
<p>Historická měření zůstanou zachována, pokud je jejich další uchovávání odůvodněné a zákonné. Budou nadále obsahovat identifikátor měřicího zařízení, který je potřebný pro správnou interpretaci a kontrolu naměřených hodnot. Nahrazení uživatelského identifikátoru nulou odstraňuje přímou vazbu na zrušený účet. Samo o sobě však nemusí znamenat úplnou anonymizaci všech údajů, zejména pokud zůstávají zachovány přesné souřadnice a časy měření. Po dokončení odstranění účtu bude uživateli odesláno potvrzení na jeho dosavadní e-mailovou adresu.</p>
<h2>10. Zabezpečení údajů</h2>
<p>Provozovatel používá technická a organizační opatření určená k omezení neoprávněného přístupu k údajům. Mezi tato opatření patří zejména:</p>
<ul>
<li>šifrované ukládání e-mailových adres,</li>
<li>ukládání hesel prostřednictvím bezpečných kryptografických otisků,</li>
<li>zabezpečená komunikace prostřednictvím HTTPS,</li>
<li>oddělení neveřejných konfiguračních souborů od veřejně přístupných částí webu,</li>
<li>kontrola oprávnění při přístupu k uživatelským údajům,</li>
<li>omezení přístupu podle uživatelských rolí,</li>
<li>zaznamenávání vybraných bezpečnostně významných událostí.</li>
</ul>
<p>Žádný technický systém nemůže zaručit absolutní bezpečnost. Provozovatel proto usiluje o přiměřenou ochranu odpovídající charakteru a rozsahu zpracovávaných údajů.</p>
<h2>11. Externí služby</h2>
<h3>Webhosting</h3>
<p>Systém je provozován prostřednictvím webhostingových služeb společnosti Endora. Informace poskytovatele o ochraně osobních údajů jsou dostupné na: <a href="https://www.endora.cz/gdpr" target="_blank" rel="noopener noreferrer">https://www.endora.cz/gdpr</a></p>
<h3>Odesílání e-mailů</h3>
<p>Pro doručování registračních, ověřovacích a dalších systémových zpráv využívá systém SQM službu Mailgun, poskytovanou v rámci skupiny Sinch. Služba je nakonfigurována pro evropskou oblast (EU), ve které jsou zpracovávány a ukládány údaje související s odesílanými zprávami. Při odesílání zpráv jsou poskytovateli předávány údaje nezbytné pro jejich doručení, zejména e-mailová adresa příjemce a obsah příslušné zprávy. Zpracování osobních údajů se řídí smluvními podmínkami poskytovatele, jejichž součástí je zpracovatelská smlouva (Data Processing Agreement – DPA). V souvislosti s poskytováním služby může docházet také k předávání některých osobních údajů mimo Evropský hospodářský prostor. Pro takové předávání poskytovatel deklaruje použití odpovídajících právních a technických záruk podle GDPR, zejména standardních smluvních doložek Evropské komise a dalších použitelných mechanismů. Podrobnější informace jsou dostupné na: <a href="https://www.mailgun.com/gdpr/" target="_blank" rel="noopener noreferrer">https://www.mailgun.com/gdpr/</a> <a href="https://sinch.com/legal/terms-and-conditions/other-sinch-terms-conditions/data-processing-agreement/" target="_blank" rel="noopener noreferrer">https://sinch.com/legal/terms-and-conditions/other-sinch-terms-conditions/data-processing-agreement/</a></p>
<h2>12. Změny těchto informací</h2>
<p>Provozovatel může tento dokument aktualizovat zejména v souvislosti se změnami fungování systému, používaných technologií nebo právních požadavků. Aktuální znění bude dostupné prostřednictvím webového rozhraní SQM. Datum poslední aktualizace: bude doplněno při zveřejnění</p>
</main>
</body>
</html>
