(() => {
'use strict';
const $=id=>document.getElementById(id); let active=null;
async function api(action,{method='GET',query='',body=null}={}) {
 const r=await fetch(`api.php?action=${action}${query}`,{method,headers:body?{'Content-Type':'application/json'}:{},body:body?JSON.stringify(body):undefined,cache:'no-store'});
 const d=await r.json(); if(!r.ok||d.error) throw new Error(d.error||d.message||`HTTP ${r.status}`); return d;
}
function result(id,msg,kind=''){const e=$(id);e.textContent=msg;e.className=`result ${kind}`;}
function busy(v){document.querySelectorAll('.operation-form button,.operation-action,#measureButton').forEach(b=>b.disabled=v);$('cancelButton').disabled=!v;$('slave').disabled=v;}
function slave(){let n=Number($('slave').value);if(!Number.isInteger(n)||n<1||n>15)throw Error('Slave ID musí být celé číslo 1 až 15.');return n;}
function frames(list=[]){const root=$('frames');root.replaceChildren();root.className='frames'+(list.length?'':' empty');
 if(!list.length){root.textContent='Zatím nebyly přijaty žádné rámce.';return;}
 list.forEach((f,i)=>{const row=document.createElement('div');row.className='frame-row';const a=document.createElement('span');a.className='frame-label';a.textContent=f.label||((i+1)+'.');const c=document.createElement('code');c.textContent=f.hex||'';const n=document.createElement('span');n.className='frame-count';n.textContent=(f.bytes??'')+' B';row.append(a,c,n);root.append(row);});
}
function setText(id,value){$(id).textContent=value;}
function decodeRecordHeader(reg){
 const type=(reg >> 13)&0x03;
 const types=['Měření jasu','Časová značka','Stopky','Nepoužito'];
 $('recordType').textContent=types[type];
 $('recordType').className='record-type'+(type===0?' measurement':'');
 const fields=['blockState','sensorIndex','timeZone','recordSlave','stability','trigger'];
 if(type!==0){fields.forEach(id=>setText(id,'—'));}
 else {
  const occupied=(reg & 0x8000)!==0, sensor=(reg >> 9)&0x07, summer=(reg >> 8)&0x01;
  const recordSlave=(reg >> 4)&0x0F, stable=(reg >> 3)&0x01, trigger=reg&0x07;
  const triggers={1:'Nahoru',2:'Dolů',3:'OK',4:'Komunikace',5:'Automat',6:'Kalibrace',7:'Kalibrační průměry'};
  setText('blockState',occupied?'Obsazený':'Prázdný'); setText('sensorIndex',String(sensor));
  setText('timeZone',summer?'Letní (obvykle SELČ)':'Zimní (obvykle SEČ)');
  setText('recordSlave',recordSlave===0?'Nepoužita':String(recordSlave));
  setText('stability',stable?'Stabilní':'Nestabilní');
  setText('trigger',trigger===0?'Neuvedeno':(triggers[trigger]||'Neznámá hodnota'));
 }
 $('recordTypeNote').textContent=type===0?'Měřicí záznam – údaje lze převádět na fyzikální veličiny.':'Tento záznam není měřením jasu; podrobné údaje nejsou použitelné.';
 $('decodedPanel').classList.toggle('non-measurement',type!==0);
 return type;
}
function showPhysicalValues(regs,type){
 const ids=['brightness','lightGain','lightTime','lightChannel1','lightChannel2','temperature','humidity','pressure','station','latitude','longitude','altitude','tilt','azimuth','sunElevation','moonElevation','moonIllumination'];
 if(type!==0){ids.forEach(id=>setText(id,'—'));return;}
 const n=i=>Number(regs[i]);
 const fmt=(v,d=2)=>Number(v).toFixed(d);
 setText('brightness',fmt(n(10)/1000,3)+' mag/arcsec²');
 setText('lightChannel1',String(n(11)));
 setText('lightChannel2',String(n(12)));
 const gain=(n(13)>>6)&3, gains=['1×','25×','428×','9876×'];
 setText('lightGain',gains[gain]);
 const atime=n(13)&7; setText('lightTime',atime===5?'600 ms':String(atime));
 setText('temperature',fmt(n(14)/100-50,2)+' °C');
 setText('humidity',fmt(n(15)/100,2)+' %');
 setText('pressure',(n(16)+60000)+' Pa');
 const latMsw=n(17), latLsw=n(18), stationCode=(latMsw>>13)&7;
 const latRaw=(((latMsw&0x1FFF)*65536)+latLsw)/1000000;
 setText('station',stationCode===0?'GPS':stationCode<=5?'Stanoviště '+stationCode:'—');
 if(latRaw<=90){setText('latitude',fmt(latRaw,6)+'°S');}
 else if(latRaw<=180){setText('latitude',fmt(latRaw-90,6)+'°N');}
 else{setText('latitude','—');}
 const lonRaw=((n(19)*65536)+n(20))/1000000;
 if(lonRaw<=180){setText('longitude',fmt(lonRaw,6)+'°W');}
 else if(lonRaw<=360){setText('longitude',fmt(lonRaw-180,6)+'°E');}
 else{setText('longitude','—');}
 const altitudeRaw=n(21);
 setText('altitude',altitudeRaw===65535?'—':(altitudeRaw-500)+' m n. m.');
 setText('tilt',fmt(n(22)/10-1000,1)+'°');
 setText('azimuth',n(23)+'°');
 setText('sunElevation',(n(24)-90)+'°');
 setText('moonElevation',(n(25)-90)+'°');
 setText('moonIllumination',n(26)+' %');
}
function showRecordDateAndChannels(regs){
 // 30003–30004: unsigned Unix timestamp in seconds (UTC).
 const unix = Number(regs[2])*65536 + Number(regs[3]);

 if (Number.isSafeInteger(unix)) {
   const d = new Date(unix * 1000); // z sekund na milisekundy
   const pad = n => String(n).padStart(2,'0');
   setText('recordUnixTime',
     `${pad(d.getUTCDate())}.${pad(d.getUTCMonth()+1)}.${d.getUTCFullYear()} ` +
     `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())} UTC`
   );
 } else {
   setText('recordUnixTime','—');
 }


 // 30005–30010: local date/time stored by the SQM.
 const [year, month, day, hour, minute, second] = regs.slice(4,10).map(Number);

 // Validace bez vlivu časové zóny prohlížeče (Date.UTC interpretuje komponenty jako UTC)
 const dtCheck = new Date(Date.UTC(year, month-1, day, hour, minute, second));
 const valid = year>=1970 && year<=9999
   && dtCheck.getUTCFullYear()===year && dtCheck.getUTCMonth()===month-1 && dtCheck.getUTCDate()===day
   && dtCheck.getUTCHours()===hour && dtCheck.getUTCMinutes()===minute && dtCheck.getUTCSeconds()===second;

 setText('recordLocalTime', valid
   ? `${String(day).padStart(2,'0')}.${String(month).padStart(2,'0')}.${year} ` +
     `${String(hour).padStart(2,'0')}:${String(minute).padStart(2,'0')}:${String(second).padStart(2,'0')}`
   : 'Neplatný časový údaj');

 // Rozdíl lokálního času záznamu od UTC (bez vlivu časové zóny prohlížeče)
 if (Number.isSafeInteger(unix) && valid) {
   const localAsUtc = Date.UTC(year, month-1, day, hour, minute, second);
   const diffSec = Math.round(localAsUtc/1000 - unix);
   const sign = diffSec >= 0 ? '+' : '-';
   const abs  = Math.abs(diffSec);
   const h = String(Math.floor(abs/3600)).padStart(2,'0');
   const m = String(Math.floor((abs % 3600) / 60)).padStart(2,'0');
   const s = abs % 60;
   setText('diff_zona', `UTC${sign}${h}:${m}` + (s ? `:${String(s).padStart(2,'0')}` : ''));
 } else {
   setText('diff_zona','—');
 }



 setText('lightChannel1',String(regs[11]));
 setText('lightChannel2',String(regs[12]));
}
function showRegisters(job){
 const regs=job.result?.registers;if(!Array.isArray(regs)||regs.length<31)return;
 const body=$('registerRows');body.replaceChildren();
 const type=decodeRecordHeader(Number(regs[1]));
 showRecordDateAndChannels(regs);
 showPhysicalValues(regs,type);
 regs.slice(0,31).forEach((v,i)=>{const tr=document.createElement('tr');[String(30001+i),String(v),'0x'+Number(v).toString(16).toUpperCase().padStart(4,'0')].forEach(t=>{const td=document.createElement('td');td.textContent=t;tr.append(td);});body.append(tr);});
 $('dataSummary').textContent=`Záznam ${job.result.record_index??regs[0]}, slave ${job.slave}, 31 registrů.`;
 const db=job.database;const s=$('saveState');s.className='save-state';
 if(db?.saved){s.textContent='Uloženo do databáze';s.classList.add('good');}
 else if(db?.duplicate){s.textContent='Stejný čas již existuje – přeskočeno';}
 else{s.textContent=db?.reason||'Bez informace o uložení';if(db)s.classList.add('bad');}
 $('dataPanel').hidden=false;
}

function deviceTimeMessage(r){
 const offset=Number(r.utc_offset_hours);
 const sign=offset>=0?'+':'−';
 const abs=Math.abs(offset);
 const diff=Number(r.difference_seconds);
 const dsign=diff>0?'+':diff<0?'−':'';
 const adiff=Math.abs(diff);
 const dh=Math.floor(adiff/3600), dm=Math.floor((adiff%3600)/60), ds=adiff%60;
 const delta=diff===0?'shodný':`${dsign}${dh?dh+' h ':''}${dm?dm+' min ':''}${ds} s`;
 return `Čas zařízení: ${r.device_local} (UTC${sign}${abs})\nČas zařízení v UTC: ${r.device_utc}\nČas serveru: ${r.server_local} (${r.server_timezone})\nČas serveru v UTC: ${r.server_utc}\nRozdíl zařízení − server: ${delta}`;
}

function message(job){
 const r=job.result||{};
 if(job.action==='read_parameter')return `Parametr ${r.parameter}: ${r.value}`;
 if(job.action==='write_parameter')return 'Zápis parametru byl potvrzen zařízením.';
 if(job.action==='set_timezone')return `Časová zóna byla přepnuta na ${r.mode==='winter'?'zimní':'letní'} čas.`;
 if(job.action==='read_last_index')return `Poslední záznam má index: ${r.last_index}`;
 if(job.action==='read_device_time')return deviceTimeMessage(r);
 if(job.action==='set_device_time')return `Čas zařízení byl nastaven na ${r.device_local} (UTC${Number(r.utc_offset_hours)>=0?'+':'−'}${Math.abs(Number(r.utc_offset_hours))}).\nČas serveru v UTC: ${r.server_utc}`;
 if(job.action==='read_record')return `Záznam ${r.record_index} byl stažen.`;
 if(job.action==='measure')return `Měření dokončeno za ${job.elapsed_seconds??'?'} s. Záznam ${r.record_index} byl stažen.`;
 if(job.action==='raw'){const fn=r.function===16?'10':String(r.function).padStart(2,'0');return `Ruční požadavek byl úspěšně dokončen. Funkce ${fn}. Odpověď: ${r.response.hex}`;}
 return 'Operace dokončena.';
}
async function start(action,values,target){
 if(active)return;let payload;try{payload={action,slave:slave(),...values};}catch(e){result(target,e.message,'error');return;}
 $('dataPanel').hidden=true;frames([]);result(target,'Odesílám požadavek…','working');
 try{const x=await api('start',{method:'POST',body:payload});active={id:x.id,action,target};busy(true);result(target,'Požadavek přijat. Čekám na zařízení…','working');poll();}
 catch(e){active=null;busy(false);result(target,e.message,'error');}
}
async function poll(){
 if(!active)return;
 try{
  const j=await api('status',{query:'&id='+encodeURIComponent(active.id)});frames(j.frames||[]);
  if(j.measure_status!==undefined&&j.status!=='completed')result(active.target,`Měření probíhá · status ${j.measure_status} (LSB ${j.measure_lsb??'?'})`,'working');
  if(j.status==='completed'){result(active.target,message(j),'success');if(['read_record','measure'].includes(j.action))showRegisters(j);active=null;busy(false);return;}
  if(j.status==='error'||j.status==='cancelled'){result(active.target,j.message||'Operace nebyla dokončena.','error');active=null;busy(false);return;}
  window.setTimeout(poll,900);
 }catch(e){result(active.target,'Chyba při zjišťování stavu: '+e.message,'error');active=null;busy(false);}
}
$('readForm').addEventListener('submit',e=>{e.preventDefault();start('read_parameter',{parameter:Number(new FormData(e.currentTarget).get('parameter'))},'readResult');});
$('writeForm').addEventListener('submit',e=>{e.preventDefault();const f=new FormData(e.currentTarget);start('write_parameter',{parameter:Number(f.get('parameter')),value:Number(f.get('value'))},'writeResult');});
$('recordForm').addEventListener('submit',e=>{e.preventDefault();start('read_record',{index:Number(new FormData(e.currentTarget).get('index'))},'recordResult');});
$('measureButton').addEventListener('click',()=>start('measure',{},'measureResult'));
$('winterButton').addEventListener('click',()=>start('set_timezone',{mode:'winter'},'timezoneResult'));
$('summerButton').addEventListener('click',()=>start('set_timezone',{mode:'summer'},'timezoneResult'));
$('lastIndexButton').addEventListener('click',()=>start('read_last_index',{},'lastIndexResult'));
$('readDeviceTimeButton').addEventListener('click',()=>start('read_device_time',{},'deviceTimeResult'));
$('setDeviceTimeButton').addEventListener('click',()=>{if(confirm('Opravdu nastavit čas zařízení podle času serveru?'))start('set_device_time',{},'setDeviceTimeResult');});

function updateRawRegisterLabel(){
 const fn=Number($('rawFunction').value);
 const raw=$('rawAddress').value.trim();
 const label=$('rawRegisterLabel');
 if(raw==='' || !/^\d+$/.test(raw)){
  label.textContent='';
  return;
 }
 const address=Number(raw);
 if(!Number.isInteger(address)||address<0||address>65535){
  label.textContent='';
  return;
 }
 // PDU address 0 corresponds to register 30001 (FC04)
 // or 40001 (FC03/06/10).
 const register=(fn===4?30001:40001)+address;
 label.textContent=`registr [${register}]`;
}
function updateRawFields(){
 const fn=Number($('rawFunction').value), isRead=fn===3||fn===4, isSingle=fn===6;
 $('rawCount').closest('.field').hidden=!isRead;
 $('rawValuesField').hidden=isRead;
 $('rawCount').max=isRead?'40': '123';
 $('rawValuesLabel').textContent=isSingle?'Hodnota registru (0–65535)':'Hodnoty registrů (0–65535), oddělené mezerou nebo čárkou';
 $('rawValues').placeholder=isSingle?'Např. 123':'Např. 10, 20, 30';
 $('rawCount').required=isRead;
 $('rawValues').required=!isRead;
 updateRawRegisterLabel();
}
$('rawFunction').addEventListener('change',updateRawFields);
$('rawAddress').addEventListener('input',updateRawRegisterLabel);
updateRawFields();
$('rawForm').addEventListener('submit',e=>{
 e.preventDefault();
 try{
  const f=new FormData(e.currentTarget), fn=Number(f.get('function'));
  const address=Number(f.get('address'));
  const payload={function:fn,address};
  if(fn===3||fn===4) payload.count=Number(f.get('count'));
  else {
   const tokens=String(f.get('values')).trim().split(/[\s,;]+/).filter(Boolean);
   if(!tokens.length) throw Error('Zadej alespoň jednu hodnotu.');
   if(tokens.some(t=>!/^\d+$/.test(t))) throw Error('Hodnoty zadej jako celá desetinná čísla oddělená mezerou nebo čárkou.');
   payload.values=tokens.map(Number);
  }
  start('raw',payload,'rawResult');
 }catch(err){result('rawResult',err.message,'error');}
});

const helpRows=[
['RTC_set','0','4','Čas posledního seřízení RTC v sekundách od 1. 1. 1970'],
['RTC_korekce','4','4','Informace, za jak dlouho se má přidávat autokalibrační sekunda'],
['leto_zima','8','1','Značka aktuální časové zóny (0 = zima; 1 = léto)'],
['oddelovace','9','1','Informace o oddělovačích v CSV souborech'],
['automat','10','1','Interval automatického spouštění měření v minutách'],
['prumerovani','11','1','Počet průměrování měření světla'],
['modbus_LED','12','1','Informace o zapnutí a vypnutí Modbusu a LED nebo displejovém menu'],
['LED','13','1','Informace o vypínání jednotlivých LED funkcí'],
['SLAVE_baud','14','1','Informace o adrese a rychlosti komunikace'],
['CRC_tset_lock','15','1','Testování CRC, blokování debug zápisu času a bočního tlačítka'],
['stab','16','1','Úroveň pro určení nestabilního jasu'],
['pocet_cidel','17','1','Počet čidel světla na přídavné desce'],
['10kB_znacka','18','1','Značka zaplnění paměti pro záznamy'],
['uroven_EEPROM','19','1','Úroveň světla, pod kterou se ukládá záznam do EEPROM'],
['teplotni_kalibrace','20','28','Kalibrační tabulka teploty'],
['TS_stanoviste','48','2','Značka pro nulování pořadí časových razítek a aktuální přednastavené stanoviště'],
['svetelna_kalibrace','50','420','Kalibrační tabulky pro světlo'],
['TS_aktual','470','1','Aktuální číslo časové značky'],
['kompas_offset','471','1','Kompenzace natočení kompasu'],
['perif_bity','472','2','Informace o deaktivovaných perifériích'],
['beep_bity','474','2','Nastavení funkcí signalizovaných pípáním'],
['elevace_soumrak','476','1','Elevace Slunce pod horizontem pro nastavitelný soumrak'],
['GPS_track_id','477','2','Stav GPS trasování a pořadové číslo souboru'],
['GPS_track_interval','479','1','Počet sekund mezi záznamy GPX'],
['AUTOkom','480','1','Konfigurace automatického odesílání dat do sériové linky'],
['CALIB_znacka','481','1','Aktuální číslo kalibračního souboru'],
['MOD_autoupdate','482','1','Automatické nastavování Modbus registrů po měření'],
['bortle','483','1','Zobrazování položky Bortle v menu Jas'],
['servis','484','1','Servisní/testovací funkce'],
['GEO_lat','485','2','Domácí zeměpisná šířka'],
['GEO_lon','487','2','Domácí zeměpisná délka'],
['zima_hod','489','1','Časový posun proti UTC při zimním čase'],
['leto_hod','490','1','Časový posun proti UTC při letním čase'],
['menu_bity','491','4','Povolené nebo zakázané položky v menu'],
['posledni_den','495','4','Poslední den, kdy probíhal nějaký záznam'],
['AfD','499','1','Hodnota jasu pro Alarm for Darkness'],
['stanoviste','500','75','Pět přednastavených pozorovacích stanovišť'],
['txt_zony','575','8','Označení časových zón v textovém formátu'],
['luxmetr','583','6','Kalibrační konstanty pro luxmetr'],
['AFD_styl','589','1','Nastavení chování AfD'],
['autokalibrator','590','1','Možnosti zapínání a vypínání autokalibračních funkcí'],
['key_pass','591','8','Adresa s neveřejným klíčem pro obnovení přístupu k webové databázi'],
['test_write','599','1','Testovací zápis na kontrolu funkčnosti EEPROM'],
['kompas','600','12','Kalibrační konstanty pro kompas'],
['naklon_horiz','612','6','Kalibrační konstanty pro náklonoměr – horizontální poloha'],
['naklon_vert','618','6','Kalibrační konstanty pro náklonoměr – vertikální poloha'],
['alarmy','624','12','Časy šesti alarmů pro DS3231'],
['TEST_alarm','636','1','Značka pro testovací alarm'],
['DSO_setup','637','2','Parametry pro výpočet viditelnosti DSO'],
['DSO_prumery','639','6','Tabulka přednastavených průměrů dalekohledů'],
['DSO_ohniska','645','6','Tabulka přednastavených ohniskových délek'],
['DSO_okulary','651','5','Tabulka přednastavených ohniskových délek okulárů'],
['DSO_normal_MSA','656','1','Normálový jas oblohy pro určování viditelnosti otevřených hvězdokup'],
['datum_kalibrace','657','3','Datum poslední kalibrace'],
['rezerva_3','660','30','Rezerva v EEPROM']
];
const helpBody=$('helpRows');helpRows.forEach(row=>{const tr=document.createElement('tr');row.forEach(v=>{const td=document.createElement('td');td.textContent=v;tr.append(td);});helpBody.append(tr);});
document.querySelectorAll('[data-help]').forEach(b=>b.addEventListener('click',()=>$(b.dataset.help).showModal()));
$('closeHelp').addEventListener('click',()=> $('eepromHelp').close());
$('eepromHelp').addEventListener('click',e=>{if(e.target===$('eepromHelp'))$('eepromHelp').close();});
$('cancelButton').addEventListener('click',async()=>{if(!active)return;$('cancelButton').disabled=true;try{await api('cancel',{method:'POST',body:{id:active.id}});result(active.target,'Požadavek na ukončení čekání byl odeslán…','working');}catch(e){result(active.target,e.message,'error');}});
$('clearFrames').addEventListener('click',()=>frames([]));
$('databaseForm').addEventListener('submit',async e=>{
 e.preventDefault();if(active)return;const index=Number(new FormData(e.currentTarget).get('index'));let slaveId;
 try{slaveId=slave();}catch(err){result('databaseResult',err.message,'error');return;}
 if(!Number.isInteger(index)||index<0||index>65535){result('databaseResult','Index musí být celé číslo 0 až 65535.','error');return;}
 const button=e.currentTarget.querySelector('button');button.disabled=true;result('databaseResult','Načítám záznam z databáze…','working');
 try{const response=await fetch(`db_record.php?index=${encodeURIComponent(index)}&slave=${encodeURIComponent(slaveId)}`,{cache:'no-store'});const data=await response.json();if(!response.ok||data.error)throw new Error(data.error||`HTTP ${response.status}`);showDatabaseRecord(data,index,slaveId);result('databaseResult',data.found?'Záznam byl načten z databáze.':'Záznam nebyl nalezen.','success');}
 catch(err){result('databaseResult','Chyba při načítání z databáze: '+err.message,'error');}finally{button.disabled=false;}
});

function showDatabaseRecord(data,index,slaveId){
 $('dataPanel').hidden=false;
 if(!data.found){
  $('recordType').textContent='Nenalezeno';$('recordType').className='record-type';
  ['recordLocalTime','recordUnixTime','lightChannel1','lightChannel2','blockState','sensorIndex','timeZone','recordSlave','stability','trigger','brightness','lightGain','lightTime','temperature','humidity','pressure','station','latitude','longitude','altitude','tilt','azimuth','sunElevation','moonElevation','moonIllumination'].forEach(id=>setText(id,'—'));
  $('recordTypeNote').textContent='Záznam s tímto indexem a adresou zařízení nebyl v databázi nalezen.';$('decodedPanel').classList.add('non-measurement');
  const body=$('registerRows');body.replaceChildren();for(let i=0;i<31;i++){const tr=document.createElement('tr');[String(30001+i),'—','—'].forEach(t=>{const td=document.createElement('td');td.textContent=t;tr.append(td);});body.append(tr);}
  $('dataSummary').textContent=`Záznam ${index}, slave ${slaveId} – nenalezen.`;$('saveState').textContent='Zdroj: databáze';$('saveState').className='save-state';return;
 }
 showRegisters({result:{registers:data.registers,record_index:data.record_index},slave:slaveId});
 $('dataSummary').textContent=`Záznam ${data.record_index}, slave ${slaveId}, načten z databáze.`;$('saveState').textContent='Zdroj: databáze';$('saveState').className='save-state good';
}
async function health(){try{const h=await api('health');const on=h.modbus_connected===true;$('connection').className='connection '+(on?'online':'offline');$('connectionText').textContent=on?`Převodník připojen (${h.modbus_peer||'NB114'})`:'Převodník není připojen';}catch{$('connection').className='connection offline';$('connectionText').textContent='Python služba není dostupná';}}
health();setInterval(health,5000);
})();
