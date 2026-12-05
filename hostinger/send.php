<?php
// Cron (toutes les heures) : résumé du matin, à 8 h heure locale (Paris avant le départ, Bangkok pendant le voyage).
if(PHP_SAPI!=='cli'){ http_response_code(404); exit; }
require __DIR__.'/lib.php';
$db=db_open(); $kv=kv_all($db);
$tz=new DateTimeZone(time()>=strtotime('2026-12-19 18:00:00 UTC')?'Asia/Bangkok':'Europe/Paris');
$now=new DateTime('now',$tz); $iso=$now->format('Y-m-d');
if((int)$now->format('G')!==8 && !in_array('--force',$argv,true)) exit;
$st=$db->prepare("SELECT v FROM meta WHERE k='lastdaily'"); $st->execute(); if($st->fetchColumn()===$iso && !in_array('--force',$argv,true)) exit;
$m=daily_message($kv,$iso); if(!$m) exit;
$n=push_send($db,$m[0],$m[1]);
$db->prepare("REPLACE INTO meta(k,v) VALUES('lastdaily',?)")->execute([$iso]);
echo "envoyé à $n appareil(s)\n";
