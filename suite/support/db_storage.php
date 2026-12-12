<?php
// KEENTOOL SQLITE STORAGE v1.0.2. Loaded only by private CLI engines.
function ds_schema($packed=false){$schema=[
 'kt_ips'=>"CREATE TABLE kt_ips(id INTEGER PRIMARY KEY,ip TEXT NOT NULL UNIQUE)",
 'kt_ip_hits'=>"CREATE TABLE kt_ip_hits(timestamp INTEGER NOT NULL,ip_id INTEGER NOT NULL,count INTEGER NOT NULL CHECK(count>=0),list_type TEXT,resolution INTEGER NOT NULL DEFAULT 0)",
 'kt_hits_ip'=>"CREATE INDEX kt_hits_ip ON kt_ip_hits(ip_id)",
 'kt_hits_ts'=>"CREATE INDEX kt_hits_ts ON kt_ip_hits(timestamp)",
 'kt_hits_list_ts'=>"CREATE INDEX kt_hits_list_ts ON kt_ip_hits(list_type,timestamp)",
 'ip_drops'=>"CREATE VIEW ip_drops AS SELECT h.timestamp,i.ip,h.count,h.list_type,h.resolution FROM kt_ip_hits h JOIN kt_ips i ON i.id=h.ip_id",
 'kt_ip_drops_insert'=>"CREATE TRIGGER kt_ip_drops_insert INSTEAD OF INSERT ON ip_drops BEGIN INSERT OR IGNORE INTO kt_ips(ip) VALUES(NEW.ip); INSERT INTO kt_ip_hits(timestamp,ip_id,count,list_type,resolution) VALUES(NEW.timestamp,(SELECT id FROM kt_ips WHERE ip=NEW.ip),NEW.count,NEW.list_type,COALESCE(NEW.resolution,0)); END",
 'kt_ip_drops_delete'=>"CREATE TRIGGER kt_ip_drops_delete INSTEAD OF DELETE ON ip_drops BEGIN DELETE FROM kt_ip_hits WHERE timestamp IS OLD.timestamp AND ip_id=(SELECT id FROM kt_ips WHERE ip=OLD.ip) AND count IS OLD.count AND list_type IS OLD.list_type AND resolution IS OLD.resolution; END"
];
 if($packed){
  $schema['kt_ip_hits']="CREATE TABLE kt_ip_hits(timestamp INTEGER NOT NULL,ip_id INTEGER NOT NULL,count INTEGER NOT NULL CHECK(count>=0),list_type INTEGER NOT NULL CHECK(list_type IN (1,2,3)),resolution INTEGER NOT NULL DEFAULT 0,PRIMARY KEY(timestamp,ip_id,list_type,resolution)) WITHOUT ROWID";
  unset($schema['kt_hits_ts']);
  $schema['ip_drops']="CREATE VIEW ip_drops AS SELECT h.timestamp,i.ip,h.count,CASE h.list_type WHEN 1 THEN 'main' WHEN 2 THEN 'trap' WHEN 3 THEN 'geo' END AS list_type,h.resolution FROM kt_ip_hits h JOIN kt_ips i ON i.id=h.ip_id";
  $schema['kt_ip_drops_insert']="CREATE TRIGGER kt_ip_drops_insert INSTEAD OF INSERT ON ip_drops BEGIN INSERT OR IGNORE INTO kt_ips(ip) VALUES(NEW.ip); INSERT INTO kt_ip_hits(timestamp,ip_id,count,list_type,resolution) VALUES(NEW.timestamp,(SELECT id FROM kt_ips WHERE ip=NEW.ip),NEW.count,CASE NEW.list_type WHEN 'main' THEN 1 WHEN 'trap' THEN 2 WHEN 'geo' THEN 3 END,COALESCE(NEW.resolution,0)) ON CONFLICT(timestamp,ip_id,list_type,resolution) DO UPDATE SET count=count+excluded.count; END";
  $schema['kt_ip_drops_delete']="CREATE TRIGGER kt_ip_drops_delete INSTEAD OF DELETE ON ip_drops BEGIN DELETE FROM kt_ip_hits WHERE timestamp IS OLD.timestamp AND ip_id=(SELECT id FROM kt_ips WHERE ip=OLD.ip) AND count IS OLD.count AND list_type IS CASE OLD.list_type WHEN 'main' THEN 1 WHEN 'trap' THEN 2 WHEN 'geo' THEN 3 END AND resolution IS OLD.resolution; END";
 }
 return $schema;
}
function ds_packed($db){
 return hsql($db,"SELECT sql FROM sqlite_master WHERE name='kt_ip_hits';",true)===ds_schema(true)['kt_ip_hits'];
}
function ds_compact($db){
 $type=hsql($db,"SELECT type FROM sqlite_master WHERE name='ip_drops';",true);if($type==='table')return false;
 if($type!=='view')throw new RuntimeException('Unsupported IP history object');
 $schema=ds_schema(ds_packed($db));
 if(ds_lean($db)){
  if(!ds_packed($db)||hsql($db,"SELECT count(*) FROM sqlite_master WHERE name IN ('idx_port','kt_hits_list_ts');",true)!=='0')throw new RuntimeException('Unexpected optimized indexes');
  unset($schema['kt_hits_list_ts']);
 }
 foreach($schema as $name=>$sql){$actual=hsql($db,'SELECT sql FROM sqlite_master WHERE name='.hq($name).';',true);if($actual!==$sql)throw new RuntimeException('Unexpected compact storage schema: '.$name);}
 if(hsql($db,"SELECT count(*) FROM sqlite_master WHERE type='trigger' AND tbl_name IN('kt_ips','kt_ip_hits','ip_drops') AND name NOT IN('kt_ip_drops_insert','kt_ip_drops_delete');",true)!=='0')throw new RuntimeException('Custom compact storage triggers require manual review');
 if(hsql($db,'SELECT count(*) FROM kt_ip_hits h LEFT JOIN kt_ips i ON i.id=h.ip_id WHERE i.id IS NULL;',true)!=='0')throw new RuntimeException('Compact history has an invalid IP reference');return true;
}
function ds_backup($db,$label){
 if(hsql($db,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Database integrity failed; no changes made');
 $size=(int)hsql($db,'SELECT page_count*page_size FROM pragma_page_count(),pragma_page_size();',true);
 $free=disk_free_space(dirname($db));if($free===false||$free<$size*3+16777216)throw new RuntimeException('Insufficient free space for backup and compaction');
 $base=getenv('KT_FW_DB_BACKUPS')?:hp('/opt/var/backups/keentool-db');
 if(preg_match('/[\x00-\x1f"\x27]/',$base))throw new RuntimeException('Unsupported backup path');
 for($p=$base;$p!==dirname($p);$p=dirname($p))if(is_link($p))throw new RuntimeException('Refusing symbolic-link backup directory');
 $dir=$base.'/'.$label.'-'.gmdate('Ymd_His').'-'.bin2hex(random_bytes(6));if(!mkdir($dir,0700,true))throw new RuntimeException('Cannot create backup directory');
 $backup=$dir.'/'.basename($db);hsql($db,'.backup "'.$backup.'"'."\n");if(!chmod($backup,0600)||hsql($backup,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Backup verification failed; no changes made');fwrite(STDERR,'Verified database backup: '.$backup."\n");return $backup;
}
function ds_normalize($db,$backup=null){
 if(ds_compact($db))return ['storage'=>'compact','changed'=>false];
 $cols=explode('|',hsql($db,"SELECT group_concat(name,'|') FROM pragma_table_info('ip_drops');",true));
 if($cols!==['timestamp','ip','count','list_type']&&$cols!==['timestamp','ip','count','list_type','resolution'])throw new RuntimeException('Custom IP schema requires manual review');
 if(hsql($db,"SELECT count(*) FROM sqlite_master WHERE (name GLOB 'kt_ips*' OR name GLOB 'kt_ip_hits*' OR name GLOB 'kt_hits*' OR name GLOB 'kt_ip_drops*') OR (type='trigger' AND tbl_name='ip_drops');",true)!=='0')throw new RuntimeException('Custom storage objects require manual review');
 $allowed=['idx_ip'=>'ip','idx_ip_ts'=>'timestamp','idx_list'=>'list_type','idx_list_ts'=>'list_type,timestamp','idx_list_ts_ip'=>'list_type,timestamp,ip'];
 $indexes=json_decode(hsql($db,".mode json\nSELECT name,sql FROM sqlite_master WHERE type='index' AND tbl_name='ip_drops';",true)?:'[]',true,512,JSON_THROW_ON_ERROR);
 foreach($indexes as $index){$name=$index['name'];if(!isset($allowed[$name])||hsql($db,"SELECT group_concat(name,',') FROM pragma_index_info(".hq($name).');',true)!==$allowed[$name]||stripos($index['sql'],'UNIQUE')!==false||stripos($index['sql'],' WHERE ')!==false)throw new RuntimeException('Custom IP index requires manual review: '.$name);}
 if(hsql($db,"SELECT count(*) FROM ip_drops WHERE typeof(timestamp)<>'integer' OR typeof(ip)<>'text' OR typeof(count)<>'integer' OR count<0;",true)!=='0')throw new RuntimeException('Invalid IP history; no migration performed');
 $backup??=ds_backup($db,'compact');$schema=ds_schema();$resolution=count($cols)===5?'resolution':'0';
 $sql="PRAGMA temp_store=FILE; PRAGMA cache_size=-4000; BEGIN IMMEDIATE; CREATE TEMP TABLE kt_storage_guard(ok INTEGER CHECK(ok=1));\n";
 foreach(['kt_ips','kt_ip_hits'] as $name)$sql.=$schema[$name].";\n";
 $sql.="INSERT INTO kt_ips(ip) SELECT DISTINCT ip FROM ip_drops ORDER BY ip;
 INSERT INTO kt_ip_hits SELECT d.timestamp,i.id,d.count,d.list_type,$resolution FROM ip_drops d JOIN kt_ips i ON i.ip=d.ip;
 CREATE TEMP TABLE kt_original AS SELECT timestamp,ip,count,list_type,$resolution AS resolution,COUNT(*) AS copies FROM ip_drops GROUP BY 1,2,3,4,5;
 CREATE TEMP TABLE kt_converted AS SELECT h.timestamp,i.ip,h.count,h.list_type,h.resolution,COUNT(*) AS copies FROM kt_ip_hits h JOIN kt_ips i ON i.id=h.ip_id GROUP BY 1,2,3,4,5;
 INSERT INTO kt_storage_guard SELECT CASE WHEN NOT EXISTS(SELECT * FROM kt_original EXCEPT SELECT * FROM kt_converted) AND NOT EXISTS(SELECT * FROM kt_converted EXCEPT SELECT * FROM kt_original) THEN 1 ELSE 0 END;
 DROP TABLE ip_drops;\n";
 foreach($schema as $name=>$definition)if(!in_array($name,['kt_ips','kt_ip_hits'],true))$sql.=$definition.";\n";
 $sql.="COMMIT;";hsql($db,$sql);ds_compact($db);
 // VACUUM is independent of the committed, verified schema transaction.
 $compacted=true;try{hsql($db,'VACUUM; PRAGMA wal_checkpoint(TRUNCATE);');}catch(Throwable $e){$compacted=false;}
 if(hsql($db,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Post-migration integrity failed; retain backup: '.$backup);
 return ['storage'=>'compact','changed'=>true,'compacted'=>$compacted,'backup'=>$backup];
}
function ds_expand($db){
 $hits=ds_compact($db);$ports=ds_ports_packed($db);
 if(!$hits&&!$ports)return ['storage'=>'legacy','changed'=>false];
 $backup=ds_backup($db,'expand');
 $sql="BEGIN IMMEDIATE; CREATE TEMP TABLE kt_expand_guard(ok INTEGER CHECK(ok=1));";
 if($hits)$sql.="
 CREATE TABLE kt_expanded(timestamp INTEGER,ip TEXT,count INTEGER,list_type TEXT,resolution INTEGER NOT NULL DEFAULT 0);
 INSERT INTO kt_expanded SELECT * FROM ip_drops;
 INSERT INTO kt_expand_guard SELECT CASE WHEN (SELECT count(*) FROM kt_expanded)=(SELECT count(*) FROM kt_ip_hits) THEN 1 ELSE 0 END;
 DROP TRIGGER kt_ip_drops_insert;DROP TRIGGER kt_ip_drops_delete;DROP VIEW ip_drops;
 DROP TABLE kt_ip_hits;DROP TABLE kt_ips;ALTER TABLE kt_expanded RENAME TO ip_drops;
 CREATE INDEX idx_ip ON ip_drops(ip);CREATE INDEX idx_ip_ts ON ip_drops(timestamp);CREATE INDEX idx_list_ts ON ip_drops(list_type,timestamp);";
 if($ports)$sql.="
 CREATE TEMP TABLE kt_expand_info AS SELECT * FROM ip_info;
 DROP TRIGGER kt_ip_info_insert;DROP TRIGGER kt_ip_info_update;DROP TRIGGER kt_ip_info_delete;DROP VIEW ip_info;DROP TABLE kt_ip_info;
 CREATE TABLE ip_info(ip TEXT PRIMARY KEY,country TEXT,risk INTEGER,domain TEXT,updated INTEGER,target_port INTEGER,reported_date INTEGER DEFAULT 0,port_history TEXT);
 INSERT INTO ip_info SELECT * FROM kt_expand_info;
 CREATE INDEX idx_port ON ip_info(target_port);
 INSERT INTO kt_expand_guard SELECT CASE WHEN NOT EXISTS(SELECT * FROM kt_expand_info EXCEPT SELECT * FROM ip_info) AND NOT EXISTS(SELECT * FROM ip_info EXCEPT SELECT * FROM kt_expand_info) AND (SELECT count(*) FROM kt_expand_info)=(SELECT count(*) FROM ip_info) THEN 1 ELSE 0 END;";
 hsql($db,$sql."COMMIT;");
 hsql($db,'VACUUM; PRAGMA wal_checkpoint(TRUNCATE);');if(hsql($db,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Post-expansion integrity failed; retain backup: '.$backup);return ['storage'=>'legacy','changed'=>true,'backup'=>$backup,'note'=>'Text storage restored; already reduced historical time precision is unchanged.'];
}
function ds_ports_schema(){
 $encode=function($v){return "replace(replace(replace(replace($v,'/tcp,','t'),'/udp,','u'),'/tcp','T'),'/udp','U')";};
 // Only encode when the four marker letters do not occur outside the exact protocol tokens.
 $eligible=function($v){$rest="replace(replace($v,'/tcp',''),'/udp','')";return "typeof($v)='text' AND $rest NOT GLOB '*[tTuU]*' AND instr($v,char(0))=0";};
 $value=function($v)use($encode,$eligible){return "CASE WHEN ".$eligible($v)." THEN ".$encode($v)." ELSE $v END";};
 $flag=function($v)use($eligible){return "CASE WHEN ".$eligible($v)." THEN 1 ELSE 0 END";};
 $decode="CASE WHEN port_codec=1 THEN replace(replace(replace(replace(port_history,'t','/tcp,'),'u','/udp,'),'T','/tcp'),'U','/udp') ELSE port_history END";
 $columns='ip,country,risk,domain,updated,target_port,reported_date,port_history';
 return [
 'kt_ip_info'=>"CREATE TABLE kt_ip_info(ip TEXT PRIMARY KEY,country TEXT,risk INTEGER,domain TEXT,updated INTEGER,target_port INTEGER,reported_date INTEGER DEFAULT 0,port_history TEXT,port_codec INTEGER NOT NULL CHECK(port_codec IN (0,1)))",
 'idx_port'=>"CREATE INDEX idx_port ON kt_ip_info(target_port)",
 'ip_info'=>"CREATE VIEW ip_info AS SELECT ip,country,risk,domain,updated,target_port,reported_date,$decode AS port_history FROM kt_ip_info",
 'kt_ip_info_insert'=>"CREATE TRIGGER kt_ip_info_insert INSTEAD OF INSERT ON ip_info BEGIN INSERT INTO kt_ip_info($columns,port_codec) VALUES(NEW.ip,NEW.country,NEW.risk,NEW.domain,NEW.updated,NEW.target_port,COALESCE(NEW.reported_date,0),".$value('NEW.port_history').",".$flag('NEW.port_history')."); END",
 'kt_ip_info_update'=>"CREATE TRIGGER kt_ip_info_update INSTEAD OF UPDATE ON ip_info BEGIN UPDATE kt_ip_info SET ip=NEW.ip,country=NEW.country,risk=NEW.risk,domain=NEW.domain,updated=NEW.updated,target_port=NEW.target_port,reported_date=NEW.reported_date,port_history=".$value('NEW.port_history').",port_codec=".$flag('NEW.port_history')." WHERE ip IS OLD.ip; END",
 'kt_ip_info_delete'=>"CREATE TRIGGER kt_ip_info_delete INSTEAD OF DELETE ON ip_info BEGIN DELETE FROM kt_ip_info WHERE ip IS OLD.ip; END",
 'value'=>$value,'flag'=>$flag,'columns'=>$columns];
}
function ds_ports_packed($db){
 $type=hsql($db,"SELECT type FROM sqlite_master WHERE name='ip_info';",true);
 if($type!=='view')return false;
 $schema=ds_ports_schema();
 if(ds_lean($db)){$schema['kt_ip_info'].=' WITHOUT ROWID';unset($schema['idx_port']);}
 unset($schema['columns'],$schema['value'],$schema['flag']);
 foreach($schema as $name=>$sql){
  if(hsql($db,'SELECT sql FROM sqlite_master WHERE name='.hq($name).';',true)!==$sql)throw new RuntimeException('Unexpected packed port storage: '.$name);
 }
 if(hsql($db,"SELECT count(*) FROM sqlite_master WHERE type='trigger' AND tbl_name IN('kt_ip_info','ip_info') AND name NOT IN('kt_ip_info_insert','kt_ip_info_update','kt_ip_info_delete');",true)!=='0')throw new RuntimeException('Custom packed metadata trigger requires review');
 return true;
}
function ds_pack($db,$backup=null){
 // The old layout remains the input to this explicitly requested migration.
 if(!ds_compact($db))ds_normalize($db,$backup);
 $hits=ds_packed($db);$ports=ds_ports_packed($db);
 if($hits&&$ports)return ['changed'=>false,'storage'=>'packed'];
 if(!$hits&&hsql($db,"SELECT count(*) FROM kt_ip_hits WHERE list_type IS NULL OR list_type NOT IN ('main','trap','geo');",true)!=='0')throw new RuntimeException('Unrecognized IP hit categories; keep existing schema');
 $ps=ds_ports_schema();$cols=$ps['columns'];
 if(!$ports){
  $existing=explode('|',hsql($db,"SELECT group_concat(name,'|') FROM pragma_table_info('ip_info');",true));
  $expected=explode(',',$cols);
  if(array_diff($existing,$expected)||array_diff(array_diff($expected,['reported_date']),$existing))throw new RuntimeException('Custom IP metadata schema requires review');
  if(hsql($db,"SELECT count(*) FROM sqlite_master WHERE tbl_name='ip_info' AND ((type='index' AND name NOT IN ('sqlite_autoindex_ip_info_1','idx_port')) OR type='trigger');",true)!=='0')throw new RuntimeException('Custom IP metadata index/trigger requires review');
 }
 $backup??=ds_backup($db,'packed');
 $sql="PRAGMA temp_store=FILE; PRAGMA cache_size=-4000; BEGIN IMMEDIATE; CREATE TEMP TABLE kt_pack_guard(ok INTEGER CHECK(ok=1));";
 if(!$hits){
  $schema=ds_schema(true);
  $sql.="CREATE TEMP TABLE kt_prior_hits AS SELECT timestamp,ip_id,SUM(count) AS count,list_type,resolution FROM kt_ip_hits GROUP BY timestamp,ip_id,list_type,resolution;
  DROP TRIGGER kt_ip_drops_insert; DROP TRIGGER kt_ip_drops_delete; DROP VIEW ip_drops; DROP TABLE kt_ip_hits;";
  foreach(['kt_ip_hits','kt_hits_ip','kt_hits_list_ts','ip_drops','kt_ip_drops_insert','kt_ip_drops_delete'] as $name)$sql.=$schema[$name].";";
  $sql.="INSERT INTO kt_ip_hits SELECT timestamp,ip_id,count,CASE list_type WHEN 'main' THEN 1 WHEN 'trap' THEN 2 WHEN 'geo' THEN 3 END,resolution FROM kt_prior_hits;
  CREATE TEMP VIEW kt_decoded_hits AS SELECT timestamp,ip_id,count,CASE list_type WHEN 1 THEN 'main' WHEN 2 THEN 'trap' WHEN 3 THEN 'geo' END AS list_type,resolution FROM kt_ip_hits;
  INSERT INTO kt_pack_guard SELECT CASE WHEN NOT EXISTS(SELECT * FROM kt_prior_hits EXCEPT SELECT * FROM kt_decoded_hits) AND NOT EXISTS(SELECT * FROM kt_decoded_hits EXCEPT SELECT * FROM kt_prior_hits) THEN 1 ELSE 0 END;";
 }
 if(!$ports){
  $select=in_array('reported_date',$existing,true)?$cols:str_replace('reported_date','0 AS reported_date',$cols);
  $sql.="CREATE TEMP TABLE kt_prior_info AS SELECT $select FROM ip_info; DROP TABLE ip_info;";
  foreach(['kt_ip_info','idx_port','ip_info','kt_ip_info_insert','kt_ip_info_update','kt_ip_info_delete'] as $name)$sql.=$ps[$name].";";
  $sql.="INSERT INTO kt_ip_info($cols,port_codec) SELECT ip,country,risk,domain,updated,target_port,reported_date,".$ps['value']('port_history').",".$ps['flag']('port_history')." FROM kt_prior_info;
  INSERT INTO kt_pack_guard SELECT CASE WHEN NOT EXISTS(SELECT * FROM kt_prior_info EXCEPT SELECT $cols FROM ip_info) AND NOT EXISTS(SELECT $cols FROM ip_info EXCEPT SELECT * FROM kt_prior_info) AND (SELECT count(*) FROM kt_prior_info)=(SELECT count(*) FROM ip_info) THEN 1 ELSE 0 END;";
 }
 hsql($db,$sql."COMMIT;");ds_compact($db);ds_ports_packed($db);
 if(hsql($db,'PRAGMA integrity_check;',true)!=='ok')throw new RuntimeException('Post-migration check failed; retain backup: '.$backup);
 return ['changed'=>true,'storage'=>'packed','backup'=>$backup];
}

// Keep the timestamp-first primary key and IP lookup index. The metadata
// primary key replaces a second copy of every address in a rowid index.
function ds_lean($db){
 return hsql($db,"SELECT sql FROM sqlite_master WHERE name='kt_ip_info';",true)===ds_ports_schema()['kt_ip_info'].' WITHOUT ROWID';
}
function ds_optimize($db,$backup){
 ds_pack($db,$backup);
 if(ds_lean($db))return;
 if(hsql($db,"SELECT count(*) FROM sqlite_master WHERE type='index' AND tbl_name='kt_ip_info' AND sql IS NOT NULL AND name!='idx_port';",true)!=='0')
  throw new RuntimeException('Custom metadata indexes require manual review');
 $schema=ds_ports_schema();
 $sql="PRAGMA temp_store=FILE; BEGIN IMMEDIATE;
 CREATE TEMP TABLE check_info(ok INTEGER CHECK(ok=1));
 CREATE TEMP TABLE prior_info AS SELECT * FROM kt_ip_info;
 DROP VIEW ip_info; DROP TABLE kt_ip_info; DROP INDEX kt_hits_list_ts;
 ".$schema['kt_ip_info']." WITHOUT ROWID;
 INSERT INTO kt_ip_info SELECT * FROM prior_info ORDER BY ip;
 INSERT INTO check_info SELECT NOT EXISTS(SELECT * FROM prior_info EXCEPT SELECT * FROM kt_ip_info)
 AND NOT EXISTS(SELECT * FROM kt_ip_info EXCEPT SELECT * FROM prior_info);";
 foreach(['ip_info','kt_ip_info_insert','kt_ip_info_update','kt_ip_info_delete'] as $name)$sql.=$schema[$name].';';
 hsql($db,$sql.'COMMIT;');
 ds_compact($db);ds_ports_packed($db);
}
function ds_prune_sql($db,$now){
 // Preserve metadata for every address and subnet base used by the renderer.
 $sql="CREATE TEMP TABLE keep_info(ip TEXT PRIMARY KEY) WITHOUT ROWID;
 INSERT OR IGNORE INTO keep_info SELECT CASE WHEN instr(ip,'/')>0 THEN substr(ip,1,instr(ip,'/')-1) ELSE ip END
 FROM kt_ips WHERE EXISTS(SELECT 1 FROM kt_ip_hits WHERE ip_id=kt_ips.id);";
 foreach(['reported_ips','abuse_reports'] as $table){
  if(hsql($db,"SELECT count(*) FROM sqlite_master WHERE name='$table';",true)==='1')
   $sql.="INSERT OR IGNORE INTO keep_info SELECT ip FROM $table WHERE ip IS NOT NULL;";
 }
 return $sql."DELETE FROM kt_ip_info WHERE typeof(updated)='integer' AND updated>0 AND updated<$now-604800
 AND coalesce(reported_date,0)=0 AND ip NOT IN (SELECT ip FROM keep_info);
 INSERT OR REPLACE INTO kt_history_meta VALUES('pruned',changes());";
}
