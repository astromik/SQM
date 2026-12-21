<HTML>
<HEAD>
<meta http-equiv="Content-Type" content="text/html">
<TITLE></TITLE>
<base target="_self">
<link href="../styl.css" rel="stylesheet" type="text/css">
<meta charset="UTF-8"> </head>

<BODY>




<div align="center">
  <center>
  <table border="0" width="100%">
    <tr>
      <td></td>
      <td width="920">
<p align="center">&nbsp;</p>


<p align="center" class='nadpis1'>Veřejná databáze SQM záznamů</p>


<P>
Tato webová databáze slouží k ukládání měřících záznamů z SQM a jejich statistickému zpracování a případně zveřejnění výsledků formou grafického výstupu (grafy, tabulky).
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_menu.gif" target="_blank"><img src="pic_menu.jpg" border="1"></a><br><small><font color="silver">ukázka hlavního menu</font></small></td>
</tr></table>
</p>

<hr>

<p align="left" class='nadpis2'>Import měření z CSV</p>
<P>
Import dat probíhá přes CSV soubory, které se při měření vytvářejí na SD kartě.<BR>
Do databáze se importují jen takové záznamy, které byly pořízeny ručně tlačítkem, nebo vznikly v automatickém režimu.<BR>
Při importu jsou záznamy seskupeny do skupin měření.<BR>
Jako jedna skupina se berou záznamy, mezi kterými nebyla větší pauza než 5 minut.<BR>
Takováto skupina obvykle znamená měření na jednom stanovišti ve více směrech.<BR>
Podle zaznamenaných zeměpisných souřadnic se pak záznamy automaticky přiřazují založeným stanovištím.<BR>
Zároveň se podle náklonu a azimutu předběžně určí směr měření.<BR>
Toto automatické určení směru je možné ručně upravit v menu  "Prohlížení měření".
</P>
<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_import.gif" target="_blank"><img src="pic_import.jpg" border="1"></a><br><small><font color="silver">Formulář pro nahrávání CSV souborů</font></small></td>
</tr></table>
</p>


<hr>


<p align="left" class='nadpis2'>Prohlížení měření</p>
<P>
Tato položka menu slouží k prohlížení kompletních měřících záznamů.<br>
Před zobrazením je nutné zvolit SQM, kterým byla měření pořízena, a datum měření (měřící noc).<br>
Mezi jednotlivými měřícími nocemi je možné listovat po stránkách.<br>
Na konci řádek je možné ručně upravit směr měření (pro případ, že by nebyl správně zkalibrovaný kompas a náklonoměr).<br>
V tomto menu je také možné vyloučit nepovedená měření se statistik.
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_mereni_1.gif" target="_blank"><img src="pic_mereni_1m.jpg" border="1"></a><br><small><font color="silver">menu prohlížení měření</font></small></td>
<td align="center"><a href="pic_mereni_2.gif" target="_blank"><img src="pic_mereni_2m.jpg" border="1"></a><br><small><font color="silver">možnost ručního nastavení směrů</font></small></td>
</tr></table>
</p>

<HR>


<p align="left" class='nadpis2'>Správa stanovišť</p>
<P>
Pro zakládání a správu stanovišť slouží položka v menu "Správa stanovišť"<BR>
Stanovišti se přiřadí zeměpisné souřadnice a okruh, který se k tomuto stanovišti ještě počítá.<BR>
Mimo to je možné ke stanovišti přiložit krátký popis a fotografii (třeba i panoramatickou).
</P>

<p align="center"><table width="900"><tr>
<td align="center" colspan="2"><A href="pic_stan_list.gif" target="_blank"><img src="pic_stan_list.jpg" border="1"></A><br><small><font color="silver">seznam stanovišť</font></small></td>
</tr>
<tr>
<td align="center"><a href="pic_stan_det.gif" target="_blank"><img src="pic_stan_detm.jpg" border="1"></a><br><small><font color="silver">detail stanoviště</font></small></td>
<td align="center"><a href="pic_stan_edit.gif" target="_blank"><img src="pic_stan_editm.jpg" border="1"></a><br><small><font color="silver">editace stanoviště</font></small></td>
</tr></table>
</p>

<hr>


<p align="left" class='nadpis2'>Zveřejnění grafických výstupů</p>
<P>
U vybraných skupin měření je možné zvolit jejich veřejnou viditelnost.<BR>
Takovéto vybrané skupiny pak mohou být zobrazeny jako směrový graf, nebo detailní tabulka s výpisem měřených hodnot.<BR>
Skupiny, které nejsou označeny jako veřejně viditelné, vidí pouze ten, kdo je importoval.
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_zverejneni.gif" target="_blank"><img src="pic_zverejnenim.jpg" border="1"></a><br><small><font color="silver">výběr skupin pro zveřejnění</font></small></td>
</tr></table>
</p>

<P>
Statistiky se počítají pro zvolené stanoviště a konkrétní přístroj.<BR>
Dlouhodobé průměry se počítají ze všech záznamů stanoviště - pro každý směr zvlášť.<BR>
V grafickém výstupu jsou pak vidět značky těchto průměrných hodnot v porovnání s aktuálními hodnotami.
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_graf.gif" target="_blank"><img src="pic_grafm.jpg" border="1"></a><br><small><font color="silver">grafický výstup</font></small></td>
<td align="center"><a href="pic_tab.gif" target="_blank"><img src="pic_tabm.jpg" border="1"></a><br><small><font color="silver">detaily měřících záznamů</font></small></td>
</tr></table>
</p>

<hr>

<p align="left" class='nadpis2'>Parametry grafických výstupů</p>
<P>
Barvy v grafickém výstupu se předávají jako parametry adresní řádky.<BR>
Pro jednodušší nastavení barev slouží menu "Parametry grafických výstupů"<BR>
Je tam možné nastavit nejen konkrétní barvy, ale i omezit výstup například jen na graf, nebo tabulku.
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_barvy.gif" target="_blank"><img src="pic_barvy.jpg" border="1"></a><br><small><font color="silver">volba barev pro zveřejněné grafy</font></small></td>
</tr></table>
</p>

<hr>

<p align="left" class='nadpis2'>Správa zařízení</p>
<P>
Databáze je připravena i na případy, kdy by měl jeden uživatel více přístrojů.<BR>
Každý uživatel má možnost používat 3 aktivní zařízení. Na žádost je možné tento limit zvýšit.<br>
V případě poruchy, nebo ztráty je možné zařízení deaktivovat.
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_zarizeni.gif" target="_blank"><img src="pic_zarizeni.jpg" border="1"></a><br><small><font color="silver">správa zařízení</font></small></td>
</tr></table>
</p>

<hr>

<p align="left" class='nadpis2'>Export GPX</p>
<P>
Ze záznamů, které mají GPS souřadnice, ale nejsou přiřazeny k žádnému stanovišti, je možné vyexportovat GPX soubor, který se pak může nahrát do mapového podkladu.<br>
Na místech, kde se nachází větší zhuštění bodů se pak může vytvořit nové stanoviště. 
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_export_gpx.gif" target="_blank"><img src="pic_export_gpx.jpg" border="1"></a><br><small><font color="silver">export nepřiřazených bodů do GPX</font></small></td>
</tr></table>
</p>

<hr>

<p align="left" class='nadpis2'>Export měřících záznamů</p>
<P>
Databázi vlastních měření je možné stáhnout do CSV souboru.<br>
Je možné zadat časový rozsah požadovaných záznamů.<br>
Pro snazší import do nějakého tabulkového procesoru (Excel) je také možné zvolit oddělovač desetinných míst pro desetinná čísla.<br>
Ve výstupním souboru budou obsaženy záznamy všech vlastněných přístrojů.<br>
Zároveň dojde k zazipování
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_export_csv.gif" target="_blank"><img src="pic_export_csv.jpg" border="1"></a><br><small><font color="silver">export měřících záznamů ze zvoleného období</font></small></td>
</tr></table>
</p>

<hr>

<p align="left" class='nadpis2'>Odeslat e-mail administrátorovi</p>
<P>
Systém obsahuje i jednoduchý e-mailový formulář (využívá odesílání e-mailů přes <a href="https://www.MailGun.com" target="_blank">MailGun</a>).<br>
Jako adresa odesílatele se automaticky použije registrační e-mail přihlášeného uživatele. <br>
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_email.gif" target="_blank"><img src="pic_email.jpg" border="1"></a><br><small><font color="silver">e-mailový formulář</font></small></td>
</tr></table>
</p>


<hr>

<p align="left" class='nadpis2'>Moje údaje (GDPR)</p>
<P>
Myslel jsem si, že jediná osobní informace, kterou o uživatelích shromažďuji, je jejich e-mailová adresa.<br>
Byl jsem ale upozorněn, že i veškeré fotografie, popisy stanovišť, souřadnice a časy měření spadají do GDPR.<br>
Kvůli tomu jsem musel řešit nejen možnost smazání uživatelů na jejich žádost, ale i kompletní výpis informací, které o nich zaznamenávám.<br>
</P>

<p align="center"><table width="900"><tr>
<td align="center"><a href="pic_gdpr.gif" target="_blank"><img src="pic_gdpr.jpg" border="1"></a><br><small><font color="silver">výpis shromažďovaných informací</font></small></td>
</tr></table>
</p>



      </td>
      <td width="50"></td>
      <td>


</td>
    </tr>
  </table>
</div>

</BODY>
</HTML>

