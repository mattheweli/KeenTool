<?php
// KEENTOOL DATABASE MAINTENANCE v1.0.5 — private, backup-first CLI only.
if(PHP_SAPI!=='cli'){http_response_code(403);exit(1);}umask(0077);
define('KT_HISTORY_LIBRARY',true);require __DIR__.'/history_engine.php';
try{
 $kind=$argv[1]??'';$action=$argv[2]??'status';
 if(!in_array($kind,['firewall','ping','traffic'],true)||!in_array($action,['status','compact','balanced','dashboard','full','compact-profile','expand'],true))throw new InvalidArgumentException('Use firewall|ping|traffic status|compact; firewall also supports balanced|dashboard|full|compact-profile|expand');
 $db=$kind==='traffic'?(getenv('KT_VNSTAT_DB')?:hp('/opt/var/lib/vnstat/vnstat.db')):($kind==='firewall'?(getenv('KT_FW_DB')?:hp('/opt/etc/firewall_stats.db')):(getenv('KT_PING_DB')?:hp('/opt/etc/pingtool/pingtool.db')));
 if(!is_file($db)||is_link($db))throw new RuntimeException('Existing regular database required');
 $before=(int)hsql($db,'SELECT page_count*page_size FROM pragma_page_count(),pragma_page_size();',true);
 if($action==='status')$result=['kind'=>$kind,'bytes'=>$before,'free_pages'=>(int)hsql($db,'PRAGMA freelist_count;',true),'storage'=>$kind==='firewall'?(ds_compact($db)?(ds_packed($db)?'packed':'compact'):'legacy'):'original'];
 elseif($kind==='ping'||$kind==='traffic'){
  if($action!=='compact')throw new InvalidArgumentException('This database supports lossless compact only');
  if($kind==='ping')foreach(['stats','stats_v6'] as $table){$cols=hsql($db,"SELECT group_concat(name,'|') FROM pragma_table_info('$table');",true);if($cols!=='id|timestamp|ping|jitter|loss')throw new RuntimeException('Custom ping schema requires manual review');}
  $backup=ds_backup($db,$kind);hsql($db,'VACUUM; PRAGMA wal_checkpoint(TRUNCATE);');if(hsql($db,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Post-compaction check failed; retain backup: '.$backup);
  $result=['kind'=>$kind,'backup'=>$backup,'samples_changed'=>false];
 }else{
  if($action==='full'){
   hconfigure(['HISTORY_PROFILE'=>'1','HISTORY_ENABLED'=>'false','HISTORY_COMPACT'=>'false']);
   $result=['history'=>hstatus($db,hconfig())];
  }elseif($action==='dashboard'||($action==='balanced'&&hsql($db,"SELECT count(*) FROM pragma_table_info('ip_info') WHERE name='updated';",true)==='1')){
   $policy=['HISTORY_PROFILE'=>$action==='dashboard'?'3':'2','HISTORY_ENABLED'=>'true','HISTORY_RAW_DAYS'=>'2','HISTORY_HOURLY_DAYS'=>'7','HISTORY_DAILY_DAYS'=>$action==='dashboard'?'30':'365','HISTORY_COMPACT'=>'true'];
   $history=hrun($db,array_merge(hconfig(),$policy),false,true);
   hconfigure($policy);
   $result=['history'=>$history,'backup'=>$history['backup']];
  }elseif($action==='compact-profile'){
   $meta=hmeta($db);$zone=hzone();
   if(isset($meta['timezone'])&&$meta['timezone']!==$zone)throw new RuntimeException('History timezone changed; restore previous router timezone before migration');
   $result=ds_pack($db);
   if(empty($result['backup']))$result['backup']=ds_backup($db,'compact-profile');
   hconfigure(['HISTORY_ENABLED'=>'true','HISTORY_RAW_DAYS'=>3,'HISTORY_HOURLY_DAYS'=>7,'HISTORY_DAILY_DAYS'=>30,'HISTORY_COMPACT'=>'true']);
   $result['history']=hrun($db,hconfig(),false);
   if(isset($result['history']['skipped']))hsql($db,'VACUUM; PRAGMA wal_checkpoint(TRUNCATE);');
   if(hsql($db,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Post-optimization integrity failed; keep backup: '.$result['backup']);
  }elseif($action==='expand'){hconfigure(['HISTORY_COMPACT'=>'false']);$result=ds_expand($db);}else $result=ds_normalize($db);
  if($action==='balanced'&&!isset($result['history'])){
   if(empty($result['backup']))$result['backup']=ds_backup($db,'balanced');
   hconfigure(['HISTORY_ENABLED'=>'true','HISTORY_RAW_DAYS'=>2,'HISTORY_HOURLY_DAYS'=>7,'HISTORY_DAILY_DAYS'=>365,'HISTORY_COMPACT'=>'true']);
   $result['history']=hrun($db,hconfig(),false);
  }
 }
 $result['before_bytes']=$before;$result['after_bytes']=(int)hsql($db,'SELECT page_count*page_size FROM pragma_page_count(),pragma_page_size();',true);
 if(getenv('KT_HISTORY_DISPLAY')==='human'&&isset($result['history']))hdisplay($db,$result);
 else echo json_encode($result,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
}catch(Throwable $e){fwrite(STDERR,'Database maintenance: '.$e->getMessage()."\n");exit(1);}
