<?php
// Fonctions communes : base, notifications Web Push, résumé du jour.
require __DIR__.'/config.php';
require __DIR__.'/places.php';
require __DIR__.'/vendor/autoload.php';
use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

const NAMES=['N'=>'Nicole','A'=>'Aude','V'=>'Vincent','S'=>'Sasha','E'=>'Inès','I'=>'Iris','M'=>'Mandjé','B'=>'Abel','D'=>'Dune'];

function db_open(){
  global $DB_HOST,$DB_NAME,$DB_USER,$DB_PASS;
  $db=new PDO("mysql:host=$DB_HOST;dbname=$DB_NAME;charset=utf8mb4",$DB_USER,$DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
  $db->exec("CREATE TABLE IF NOT EXISTS kv(k VARCHAR(190) PRIMARY KEY, v MEDIUMTEXT NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP)");
  $db->exec("CREATE TABLE IF NOT EXISTS push_subs(h CHAR(40) PRIMARY KEY, endpoint TEXT NOT NULL, p256dh VARCHAR(255) NOT NULL, auth VARCHAR(255) NOT NULL, who VARCHAR(4) NOT NULL DEFAULT '', created TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
  $db->exec("CREATE TABLE IF NOT EXISTS meta(k VARCHAR(50) PRIMARY KEY, v VARCHAR(255) NOT NULL)");
  return $db;
}
function kv_all($db){ $o=[]; foreach($db->query("SELECT k,v FROM kv") as $r){ $v=json_decode($r['v'],true); if(!(is_array($v)&&isset($v['del']))) $o[$r['k']]=$v; } return $o; }

/** Envoie une notification à tous les appareils inscrits (sauf ceux de $excludeWho). */
function push_send($db,$title,$body,$excludeWho=null){
  global $VAPID_PUBLIC,$VAPID_PRIVATE;
  $subs=$db->query("SELECT h,endpoint,p256dh,auth,who FROM push_subs")->fetchAll(PDO::FETCH_ASSOC);
  if(!$subs) return 0;
  $wp=new WebPush(['VAPID'=>['subject'=>'https://mandje2p.github.io/thailande26/','publicKey'=>$VAPID_PUBLIC,'privateKey'=>$VAPID_PRIVATE]],['TTL'=>3600,'urgency'=>'normal'],20);
  $payload=json_encode(['title'=>$title,'body'=>$body],JSON_UNESCAPED_UNICODE); $byEp=[]; $n=0;
  foreach($subs as $s){
    if($excludeWho!==null&&$excludeWho!==''&&$s['who']===$excludeWho) continue;
    $byEp[$s['endpoint']]=$s['h'];
    $wp->queueNotification(Subscription::create(['endpoint'=>$s['endpoint'],'publicKey'=>$s['p256dh'],'authToken'=>$s['auth'],'contentEncoding'=>'aes128gcm']),$payload); $n++;
  }
  foreach($wp->flush() as $rep){
    if($rep->isSubscriptionExpired()||(!$rep->isSuccess()&&$rep->getResponse()===null)){ $db->prepare("DELETE FROM push_subs WHERE h=?")->execute([$byEp[$rep->getEndpoint()]??'']); }
  }
  return $n;
}

/** Phrase d'événement pour une écriture dans kv (ou null). */
function event_line($k,$new,$old){
  if(is_array($new)&&isset($new['del'])) return null;
  if(strpos($k,'q:')===0 && $new===true && $old!==true){ $p=substr(strrchr($k,'|'),1); return (NAMES[$p]??'Quelqu\'un').' a relevé un défi'; }
  if(strpos($k,'jr:')===0 && is_array($new) && $old===null){ $t=mb_substr($new['t']??'',0,70); return (NAMES[$new['k']??'']??'Quelqu\'un').' a écrit dans le journal : « '.$t.' »'; }
  if(strpos($k,'topic:')===0 && is_array($new) && $old===null) return 'Nouveau vote : '.mb_substr($new['q']??'',0,70);
  if(strpos($k,'res:')===0 && is_array($new) && $old===null) return 'Nouvelle réservation : '.mb_substr($new['t']??'',0,70);
  return null;
}

/** Jours des étapes (même logique que l'appli). Retourne [ ['name'=>..,'iso'=>..,'id'=>..], ...] */
function trip_days($kv){
  $cfg=$kv['cfg:dates']??['order'=>['phuket','samui'],'phuket'=>['',''],'samui'=>['2026-12-28','2027-01-02'],'back'=>''];
  $out=[]; foreach(['20','21','22','23'] as $i=>$d) $out[]=['name'=>'Bangkok','iso'=>'2026-12-'.$d,'id'=>'bkk-'.($i+1)];
  foreach($cfg['order'] as $k){ [$f,$t]=$cfg[$k]; if(!$f||!$t||$t<$f) continue;
    $d=new DateTime($f); $e=new DateTime($t); $i=0;
    while($d<=$e&&$i<21){ $i++; $out[]=['name'=>$k==='phuket'?'Phuket':'Koh Samui','iso'=>$d->format('Y-m-d'),'id'=>$k.'-'.$i]; $d->modify('+1 day'); } }
  return $out;
}
function daily_message($kv,$todayIso){
  global $PLACE_NAMES;
  $start=new DateTime('2026-12-20'); $today=new DateTime($todayIso); $diff=(int)$today->diff($start)->format('%r%a');
  if($diff>0) return ['Thaïlande 2026',$diff===1?'Départ demain pour la Thaïlande ! Valise prête ?':'J-'.$diff.' avant la Thaïlande. Pense à la valise et aux papiers.'];
  foreach(trip_days($kv) as $d) if($d['iso']===$todayIso){
    $pl=[]; foreach($kv as $k=>$v){ if(strpos($k,'plan:')===0&&$v===$d['id']) $pl[]=$PLACE_NAMES[substr($k,5)]??substr($k,5); }
    return [$d['name'].' aujourd\'hui',$pl?implode(', ',$pl):'Journée libre : explorez, ou ajoutez un lieu au planning.'];
  }
  return null;
}

/** Qui a le droit d'écrire quoi : chacun pour soi ; un adulte peut aussi jouer pour un enfant. */
function may_write($who,$key,$val){
  $kids=['S','E','B','D']; $target=null;
  if(preg_match('/^q:[^|]+\|([A-Z])$/',$key,$m)) $target=$m[1];
  elseif(preg_match('/^z:([A-Z])\|/',$key,$m)) $target=$m[1];
  elseif(preg_match('/^m:([A-Z])$/',$key,$m)) $target=$m[1];
  elseif(preg_match('/^b:([A-Z])\|/',$key,$m)) $target=$m[1];
  elseif(preg_match('/^vote:[^|]+\|([A-Z])$/',$key,$m)) $target=$m[1];
  elseif(strpos($key,'jr:')===0 && is_array($val) && isset($val['k'])) $target=$val['k'];
  if($target===null) return true;
  return $target===$who || (!in_array($who,$kids,true) && in_array($target,$kids,true));
}
