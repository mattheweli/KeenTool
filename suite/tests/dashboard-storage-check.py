"""Migrate a new collector database and exercise the yearly archive twice."""
import json, os, sqlite3, subprocess, tempfile
from pathlib import Path

support = Path(__file__).resolve().parents[1] / "support"
php = "/tmp/keentool-security-runtime/root/usr/bin/php8.3"
with tempfile.TemporaryDirectory() as td:
    db = Path(td) / "firewall_stats.db"
    now = 1796983141
    env = dict(os.environ, KT_HISTORY_ROOT=td, KT_FW_DB=str(db), TZ="UTC",
               KT_HISTORY_NOW=str(now), PATH=str(Path(php).parent)+":"+os.environ["PATH"])
    def run(engine, *args):
        return json.loads(subprocess.check_output([php, "-n", support/(engine+"_engine.php"), *args], env=env))
    c = sqlite3.connect(db)
    c.executescript("""
    CREATE TABLE ip_drops(timestamp INTEGER,ip TEXT,count INTEGER,list_type TEXT);
    CREATE TABLE ip_info(ip TEXT PRIMARY KEY,country TEXT,risk INTEGER,domain TEXT,updated INTEGER,target_port INTEGER,port_history TEXT);
    CREATE TABLE abuse_reports(ip TEXT PRIMARY KEY,last_sent INTEGER);
    INSERT INTO abuse_reports VALUES('192.0.2.3',100);
    """)
    for age in (0, 4, 17, 120, 330, 400, 800):
        c.execute("INSERT INTO ip_drops VALUES(?,?,?,?)",(now-age*86400,"192.0.2.0/28",7,"main"))
    for host,age in [(0,15),(1,8),(2,7),(3,20)]:
        c.execute("INSERT INTO ip_info(ip,updated,port_history) VALUES(?,?,?)",
                  ("192.0.2."+str(host),now-age*86400,"443/tcp"))
    c.commit()
    c.close()
    result = run("database","firewall","dashboard")
    assert result["history"]["last_pruned"] == 1
    backup = sqlite3.connect(result["backup"])
    assert backup.execute("SELECT COUNT(*) FROM ip_info").fetchone()==(4,)
    assert backup.execute("SELECT COUNT(*) FROM ip_drops").fetchone()==(7,)
    backup.close()
    assert run("history","run","--due")["skipped"]=="not due"
    env["KT_HISTORY_NOW"]=str(now+86400)
    assert run("history","run","--due")["last_pruned"]==1
    c = sqlite3.connect(db)
    assert c.execute("SELECT count FROM ip_drops WHERE resolution=31536000").fetchall()==[(14,)]
    assert c.execute("SELECT SUM(count) FROM ip_drops").fetchone()==(49,)
    assert c.execute("SELECT ip FROM ip_info ORDER BY ip").fetchall()==[("192.0.2.0",),("192.0.2.3",)]
    c.execute("UPDATE ip_info SET port_history='53/udp' WHERE ip='192.0.2.0'")
    c.execute("INSERT INTO ip_drops(timestamp,ip,count,list_type) VALUES(?,?,?,?)",(now,"2001:db8::1",9,"trap"))
    c.commit()
    c.close()
    assert run("database","firewall","full")["history"]["enabled"] is False
    assert run("history","run","--due")["skipped"]=="disabled"
    assert run("database","firewall","balanced")["history"]["profile"]=="Balanced"
    run("database","firewall","expand")
    c=sqlite3.connect(db)
    assert c.execute("SELECT SUM(count) FROM ip_drops").fetchone()==(58,)
    assert c.execute("SELECT port_history FROM ip_info WHERE ip='192.0.2.0'").fetchone()==("53/udp",)
    assert c.execute("PRAGMA integrity_check").fetchone()==("ok",)
    print("PASS: verified backup, expiry boundary, report/subnet protection, archive, profile changes and expansion")
