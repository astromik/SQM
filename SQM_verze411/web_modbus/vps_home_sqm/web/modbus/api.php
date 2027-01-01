<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
const PYTHON_API = 'http://127.0.0.1:8889';

function respond(array $data, int $code = 200): never {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function requestJson(): array {
    $data = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($data)) respond(['ok'=>false,'error'=>'Neplatný JSON požadavek.'],400);
    return $data;
}
function pythonRequest(string $method, string $path, ?array $payload=null): array {
    $ch=curl_init(PYTHON_API.$path);
    $opts=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>15,
        CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>['Content-Type: application/json']];
    if($payload!==null) $opts[CURLOPT_POSTFIELDS]=json_encode($payload,JSON_UNESCAPED_UNICODE);
    curl_setopt_array($ch,$opts); $body=curl_exec($ch); $error=curl_error($ch);
    $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if($body===false) respond(['ok'=>false,'error'=>'Python API není dostupné: '.$error],502);
    $decoded=json_decode($body,true);
    if(!is_array($decoded)) respond(['ok'=>false,'error'=>'Python API vrátilo neplatnou odpověď.','http_status'=>$status],502);
    if($status>=400) respond(['ok'=>false,'error'=>$decoded['message']??'Chyba Python API.','details'=>$decoded],502);
    return $decoded;
}
function saveMeasurement(array $job): ?array {
    if(!in_array($job['action']??'', ['read_record','measure'],true)) return null;
    $regs=$job['result']['registers']??null;
    if(!is_array($regs)||count($regs)<31) return ['saved'=>false,'reason'=>'Výsledek neobsahuje všech 31 registrů.'];
    $timestamp=((int)$regs[2]<<16)|(int)$regs[3];
    require_once '/home/sqm/config/modbus_db.php';
    if(!isset($pdo)||!($pdo instanceof PDO)) return ['saved'=>false,'reason'=>'Databázové spojení není dostupné.'];
    $cols=[];
    for($n=30001;$n<=30031;$n++) $cols[]='reg_'.$n;
    $fields=array_merge(['unix_timestamp','slave_id','record_index'],$cols);
    $quoted=implode(',',array_map(fn($v)=>"`$v`",$fields));
    $marks=implode(',',array_fill(0,count($fields),'?'));
    $stmt=$pdo->prepare("INSERT IGNORE INTO measurements ($quoted) VALUES ($marks)");
    $values=[$timestamp,(int)($job['slave']??1),(int)($job['result']['record_index']??$regs[0])];
    for($i=0;$i<31;$i++) $values[]=(int)$regs[$i];
    $stmt->execute($values);
    return $stmt->rowCount()===1
        ? ['saved'=>true,'duplicate'=>false,'unix_timestamp'=>$timestamp]
        : ['saved'=>false,'duplicate'=>true,'unix_timestamp'=>$timestamp,'reason'=>'Měření se stejným časem už v databázi existuje.'];
}

$action=$_GET['action']??'';
try {
    if($action==='health'&&$_SERVER['REQUEST_METHOD']==='GET') respond(pythonRequest('GET','/api/health'));
    if($action==='start'&&$_SERVER['REQUEST_METHOD']==='POST') {
        $d=requestJson(); $allowed=['read_parameter','write_parameter','read_record','measure','set_timezone','read_last_index','read_device_time','set_device_time','raw'];
        if(!in_array($d['action']??'',$allowed,true)) respond(['ok'=>false,'error'=>'Neznámá operace.'],400);
        $slave=filter_var($d['slave']??null,FILTER_VALIDATE_INT);
        if($slave===false||$slave<1||$slave>15) respond(['ok'=>false,'error'=>'Slave ID musí být 1 až 15.'],400);
        $p=['action'=>$d['action'],'slave'=>$slave];
        foreach(['parameter','value','index'] as $k) if(array_key_exists($k,$d)) {
            $v=filter_var($d[$k],FILTER_VALIDATE_INT);
            if($v===false||$v<0||$v>65535) respond(['ok'=>false,'error'=>'Neplatná hodnota: '.$k],400);
            $p[$k]=$v;
        }
        if($d['action']==='read_parameter'&&!isset($p['parameter'])) respond(['ok'=>false,'error'=>'Chybí adresa parametru.'],400);
        if($d['action']==='write_parameter'&&(!isset($p['parameter'],$p['value'])||$p['value']>255)) respond(['ok'=>false,'error'=>'Zápis vyžaduje parametr a hodnotu 0 až 255.'],400);
        if($d['action']==='read_record'&&!isset($p['index'])) respond(['ok'=>false,'error'=>'Chybí index záznamu.'],400);
        if($d['action']==='raw') {
            $fn=filter_var($d['function']??null,FILTER_VALIDATE_INT);
            $address=filter_var($d['address']??null,FILTER_VALIDATE_INT);
            if(!in_array($fn,[3,4,6,16],true)) respond(['ok'=>false,'error'=>'Povolené funkce jsou 03, 04, 06 a 10.'],400);
            if($address===false||$address<0||$address>65535) respond(['ok'=>false,'error'=>'Neplatná počáteční adresa.'],400);
            $p['function']=$fn; $p['address']=$address;
            if(in_array($fn,[3,4],true)) {
                $count=filter_var($d['count']??null,FILTER_VALIDATE_INT);
                if($count===false||$count<1||$count>125||$address+$count>65536) respond(['ok'=>false,'error'=>'Počet registrů musí být 1 až 125 a rozsah nesmí překročit adresu 65535.'],400);
                $p['count']=$count;
            } else {
                $values=$d['values']??null;
                $max=$fn===6?1:123;
                if(!is_array($values)||count($values)<1||count($values)>$max||$address+count($values)>65536) respond(['ok'=>false,'error'=>$fn===6?'Funkce 06 vyžaduje právě jednu hodnotu.':'Funkce 10 vyžaduje 1 až 123 hodnot a platný rozsah adres.'],400);
                foreach($values as $v) if(!is_int($v)||$v<0||$v>65535) respond(['ok'=>false,'error'=>'Každá hodnota musí být celé číslo 0 až 65535.'],400);
                $p['values']=$values;
            }
        }
        if($d['action']==='set_timezone') {
            $mode=$d['mode']??'';
            if(!in_array($mode,['winter','summer'],true)) respond(['ok'=>false,'error'=>'Neplatná volba časové zóny.'],400);
            $p['mode']=$mode;
        }
        respond(pythonRequest('POST','/api/start',$p));
    }
    if($action==='status'&&$_SERVER['REQUEST_METHOD']==='GET') {
        $id=$_GET['id']??'';
        if(!preg_match('/^[a-f0-9]{32}$/i',$id)) respond(['ok'=>false,'error'=>'Neplatné ID úlohy.'],400);
        $job=pythonRequest('GET','/api/status?id='.rawurlencode($id));
        if(($job['status']??'')==='completed') {
            try { $save=saveMeasurement($job); if($save!==null) $job['database']=$save; }
            catch(Throwable $e) { error_log('Modbus DB save: '.$e->getMessage()); $job['database']=['saved'=>false,'reason'=>'Výsledek se nepodařilo uložit do databáze.']; }
        }
        respond($job);
    }
    if($action==='cancel'&&$_SERVER['REQUEST_METHOD']==='POST') {
        $d=requestJson(); $id=$d['id']??'';
        if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/i',$id)) respond(['ok'=>false,'error'=>'Neplatné ID úlohy.'],400);
        respond(pythonRequest('POST','/api/cancel',['id'=>$id]));
    }
    respond(['ok'=>false,'error'=>'Neznámý požadavek.'],404);
} catch(Throwable $e) {
    error_log('Modbus PHP API error: '.$e->getMessage());
    respond(['ok'=>false,'error'=>'Interní chyba PHP API.'],500);
}
