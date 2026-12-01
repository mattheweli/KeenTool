"""Exercise the actual private CLI against a disposable v1 compact database."""
import datetime, json, os, sqlite3, subprocess, tempfile
from pathlib import Path
root = Path(__file__).resolve().parents[1]
php = '/tmp/keentool-security-runtime/root/usr/bin/php8.3'
bins = '/tmp/keentool-security-runtime/root/usr/bin'
with tempfile.TemporaryDirectory() as td:
    directory = Path(td); db = directory / 'stats.db'
    now = int(datetime.datetime(2026, 12, 1, tzinfo=datetime.timezone.utc).timestamp())
    env = dict(os.environ, PATH=bins+':'+os.environ['PATH'], KT_HISTORY_ROOT=td,
               KT_FW_DB=str(db), KT_FW_DB_BACKUPS=str(directory/'backups'),
               KT_HISTORY_NOW=str(now), TZ='UTC')
    c = sqlite3.connect(db)
    c.executescript("CREATE TABLE ip_drops(timestamp INTEGER,ip TEXT,count INTEGER,list_type TEXT,resolution INTEGER NOT NULL DEFAULT 0);CREATE TABLE ip_info(ip TEXT PRIMARY KEY,country TEXT,risk INTEGER,domain TEXT,updated INTEGER,target_port INTEGER,reported_date INTEGER DEFAULT 0,port_history TEXT);CREATE INDEX idx_port ON ip_info(target_port);")
    data = [(now - 86400 * i, '192.0.2.1', i+1, 'main', 0) for i in range(1,100)]
    data += [(now-120, '2001:db8::1', 3, 'trap', 0)] * 2
    c.executemany('insert into ip_drops values(?,?,?,?,?)',data)
    ports = ','.join(str(i)+'/tcp' for i in range(1,65536))
    info = [('192.0.2.1',ports),('192.0.2.2','unknown,t/udp,7/tcp'),('192.0.2.3',None),('192.0.2.4','')]
    c.executemany('insert into ip_info(ip,port_history) values(?,?)',info);c.commit();c.close()
    def run(action):
        r=subprocess.run([php,'-n',str(root/'support/database_engine.php'),'firewall',action],
                         env=env, text=True,capture_output=True,timeout=100)
        assert r.returncode==0,r.stderr
        return json.loads(r.stdout)
    run('compact')
    before=sqlite3.connect(db)
    expected=before.execute('select * from ip_info order by ip').fetchall()
    counts=before.execute('select ip,list_type,sum(count) from ip_drops group by 1,2').fetchall()
    before.close()
    result=run('compact-profile');assert Path(result['backup']).is_file()
    c=sqlite3.connect(db)
    assert c.execute('select * from ip_info order by ip').fetchall()==expected
    assert c.execute('select ip,list_type,sum(count) from ip_drops group by 1,2').fetchall()==counts
    assert c.execute('select count(*) from ip_drops where resolution=2592000').fetchone()[0]>0
    assert c.execute('select length(port_history) from kt_ip_info where ip=?',(info[0][0],)).fetchone()[0]<len(ports)
    assert c.execute('pragma quick_check').fetchone()[0]=='ok'
    # Existing collector and enrichment operations against the logical views.
    c.execute("INSERT OR IGNORE INTO ip_info(ip,country) VALUES('192.0.2.1','IT')")
    assert c.execute("select port_history from ip_info where ip='192.0.2.1'").fetchone()[0]==ports
    c.execute("UPDATE ip_info SET port_history='123/tcp,456/udp',target_port=456 WHERE ip='192.0.2.1'")
    assert c.execute("SELECT port_history FROM ip_info WHERE ip='192.0.2.1'").fetchone()[0]=='123/tcp,456/udp'
    c.execute("INSERT INTO ip_drops(timestamp,ip,count,list_type) VALUES(?,?,?,?)",(now-120,'2001:db8::1',4,'trap'))
    assert c.execute("select sum(count) from ip_drops where ip='2001:db8::1'").fetchone()[0]==10
    c.commit();c.close()
    run('expand')
    c=sqlite3.connect(db)
    assert c.execute("select type from sqlite_master where name='ip_info'").fetchone()[0]=='table'
    assert c.execute("select port_history from ip_info where ip='192.0.2.1'").fetchone()[0]=='123/tcp,456/udp'
    assert c.execute("select sum(count) from ip_drops where ip='2001:db8::1'").fetchone()[0]==10
    c.close()
print('PASS: packed migration, exact port strings and hit totals, writer compatibility, aggregate precision and expansion.')
