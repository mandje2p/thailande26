<?php
// API de synchro thailande26 (Hostinger, PHP + MySQL). Voir hostinger/LISEZMOI.txt
require __DIR__.'/lib.php'; // config + base + notifications
header('Access-Control-Allow-Origin: '.$ALLOW_ORIGIN);
header('Access-Control-Allow-Headers: Content-Type, X-Family-Code');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Content-Type: application/json; charset=utf-8');
if($_SERVER['REQUEST_METHOD']==='OPTIONS'){ http_response_code(204); exit; }
$code=$_SERVER['HTTP_X_FAMILY_CODE']??''; $WHO=null;   // un code personnel par personne
foreach($CODES as $k=>$c){ if(hash_equals($c,$code)) $WHO=$k; }
if($WHO===null){ http_response_code(403); echo '{"error":"code"}'; exit; }
try{
  $db=db_open();
  if(isset($_GET['me'])){ echo json_encode(['who'=>$WHO,'name'=>NAMES[$WHO]],JSON_UNESCAPED_UNICODE); exit; }
  if($_SERVER['REQUEST_METHOD']==='POST' && isset($_GET['sub'])){ // inscription d'un appareil aux notifications
    $b=json_decode(file_get_contents('php://input'),true); $sub=$b['sub']??null;
    if(!$sub||empty($sub['endpoint'])||empty($sub['keys']['p256dh'])||empty($sub['keys']['auth'])){ http_response_code(400); echo '{"error":"bad"}'; exit; }
    $who=$WHO;
    $db->prepare("REPLACE INTO push_subs(h,endpoint,p256dh,auth,who) VALUES(?,?,?,?,?)")->execute([sha1($sub['endpoint']),$sub['endpoint'],$sub['keys']['p256dh'],$sub['keys']['auth'],$who]);
    echo '{"ok":1}'; exit;
  }
  if($_SERVER['REQUEST_METHOD']==='POST'){
    $rows=json_decode(file_get_contents('php://input'),true);
    if(!is_array($rows)||count($rows)>500){ http_response_code(400); echo '{"error":"bad"}'; exit; }
    $keys=array_values(array_filter(array_map(fn($r)=>$r['key']??null,$rows)));
    $old=[]; if($keys){ $in=implode(',',array_fill(0,count($keys),'?')); $q=$db->prepare("SELECT k,v FROM kv WHERE k IN ($in)"); $q->execute($keys); foreach($q as $r) $old[$r['k']]=json_decode($r['v'],true); }
    $st=$db->prepare("INSERT INTO kv(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)"); $lines=[];
    foreach($rows as $r){ if(!isset($r['key'])||strlen($r['key'])>190||!may_write($WHO,$r['key'],$r['val']??null)) continue; $st->execute([$r['key'],json_encode($r['val'],JSON_UNESCAPED_UNICODE)]);
      $l=event_line($r['key'],$r['val'],$old[$r['key']]??null); if($l) $lines[]=$l; }
    $resp='{"ok":1}'; ignore_user_abort(true); header('Connection: close'); header('Content-Length: '.strlen($resp)); echo $resp;
    if($lines){ // répond d'abord, notifie ensuite
      if(function_exists('fastcgi_finish_request')) fastcgi_finish_request(); elseif(function_exists('litespeed_finish_request')) litespeed_finish_request(); else { @ob_flush(); flush(); }
      $n=count($lines); $body=implode("\n",array_slice($lines,0,3)).($n>3?"\n+ ".($n-3)." autre(s)":'');
      try{ push_send($db,'Thaïlande 2026',$body,$WHO); }catch(Throwable $e){}
    }
    exit;
  }
  if(isset($_GET['preview'])){ echo json_encode(daily_message(kv_all($db),$_GET['preview']?:date('Y-m-d')),JSON_UNESCAPED_UNICODE); exit; }
  $out=[]; foreach($db->query("SELECT k,v FROM kv") as $r){ $out[]=['key'=>$r['k'],'val'=>json_decode($r['v'],true)]; }
  echo json_encode($out,JSON_UNESCAPED_UNICODE);
}catch(Exception $e){ http_response_code(500); echo '{"error":"db"}'; }
