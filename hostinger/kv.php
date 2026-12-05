<?php
// API de synchro thailande26 (Hostinger, PHP + MySQL). Voir hostinger/LISEZMOI.txt
require __DIR__.'/config.php'; // définit $DB_HOST,$DB_NAME,$DB_USER,$DB_PASS,$FAMILY_CODE,$ALLOW_ORIGIN
header('Access-Control-Allow-Origin: '.$ALLOW_ORIGIN);
header('Access-Control-Allow-Headers: Content-Type, X-Family-Code');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){ http_response_code(204); exit; }
$code=$_SERVER['HTTP_X_FAMILY_CODE']??'';
if(!hash_equals($FAMILY_CODE,$code)){ http_response_code(403); echo '{"error":"code"}'; exit; }
try{
  $db=new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",$DB_USER,$DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $db->exec("CREATE TABLE IF NOT EXISTS kv(k VARCHAR(190) PRIMARY KEY, v MEDIUMTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $rows=json_decode(file_get_contents('php://input'),true);
    if(!is_array($rows)||count($rows)>500){ http_response_code(400); echo '{"error":"bad"}'; exit; }
    $st=$db->prepare("INSERT INTO kv(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)");
    foreach($rows as $r){ if(!isset($r['key'])||strlen($r['key'])>190) continue; $st->execute([$r['key'],json_encode($r['val'],JSON_UNESCAPED_UNICODE)]); }
    echo '{"ok":1}'; exit;
  }
  $out=[]; foreach($db->query("SELECT k,v FROM kv") as $r){ $out[]=['key'=>$r['k'],'val'=>json_decode($r['v'],true)]; }
  echo json_encode($out,JSON_UNESCAPED_UNICODE);
}catch(Exception $e){ http_response_code(500); echo '{"error":"db"}'; }
