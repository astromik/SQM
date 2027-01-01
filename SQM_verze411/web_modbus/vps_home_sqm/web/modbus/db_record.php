<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
try {
 if ($_SERVER['REQUEST_METHOD'] !== 'GET') { http_response_code(405); throw new RuntimeException('Nepovolená metoda požadavku.'); }
 $index=filter_input(INPUT_GET,'index',FILTER_VALIDATE_INT); $slave=filter_input(INPUT_GET,'slave',FILTER_VALIDATE_INT);
 if ($index===false || $index===null || $index<0 || $index>65535) { http_response_code(400); throw new RuntimeException('Neplatný index záznamu.'); }
 if ($slave===false || $slave===null || $slave<1 || $slave>15) { http_response_code(400); throw new RuntimeException('Neplatná adresa zařízení.'); }
 require '/home/sqm/config/modbus_db.php';
 if (!isset($pdo) || !($pdo instanceof PDO)) throw new RuntimeException('Databázové spojení není dostupné.');
 $cols=[]; for($i=1;$i<=31;$i++) $cols[]='reg_'.sprintf('%05d',30000+$i);
 $sql='SELECT record_index, slave_id, '.implode(', ',$cols).' FROM measurements WHERE record_index=:idx AND slave_id=:slave ORDER BY id DESC LIMIT 1';
 $stmt=$pdo->prepare($sql);$stmt->execute([':idx'=>$index,':slave'=>$slave]);$row=$stmt->fetch(PDO::FETCH_ASSOC);
 if(!$row){echo json_encode(['found'=>false,'record_index'=>$index,'slave_id'=>$slave],JSON_UNESCAPED_UNICODE);exit;}
 $regs=[];foreach($cols as $c)$regs[]=(int)$row[$c];
 echo json_encode(['found'=>true,'record_index'=>(int)$row['record_index'],'slave_id'=>(int)$row['slave_id'],'registers'=>$regs],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch(Throwable $e) { if(http_response_code()<400)http_response_code(500);echo json_encode(['error'=>$e->getMessage()],JSON_UNESCAPED_UNICODE); }
