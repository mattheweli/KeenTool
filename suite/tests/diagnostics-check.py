"""Exercise read-only service, hook and SQLite diagnostics with isolated fixtures."""
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
script = root / 'support/diagnostics.sh'

with tempfile.TemporaryDirectory() as td:
    work = Path(td)
    opt = work / 'opt'
    proc = work / 'proc'
    tools = work / 'tools'
    for d in (opt / 'bin', opt / 'sbin', opt / 'etc', opt / 'var/spool/cron/crontabs',
              opt / 'etc/init.d', proc / 'self', tools):
        d.mkdir(parents=True, exist_ok=True)
    (proc / 'self/stat').touch()

    def executable(path, body='exit 0'):
        path.write_text('#!/bin/bash\n' + body + '\n')
        path.chmod(0o755)
        return path

    def process(pid, name, target, state='S'):
        d = proc / str(pid)
        d.mkdir()
        (d / 'comm').write_text(name + '\n')
        (d / 'stat').write_text(f'{pid} ({name}) {state} 0 0\n')
        (d / 'exe').symlink_to(target)

    cron = executable(opt / 'sbin/crond')
    process(101, 'crond', executable(work / 'native-crond'))
    process(102, 'crond', cron, 'Z')
    light = executable(opt / 'sbin/lighttpd')
    process(103, 'lighttpd', light)
    executable(opt / 'etc/init.d/S11ulogd')
    process(105, 'vnstatd', executable(opt / 'sbin/vnstatd'), 'T')
    executable(opt / 'bin/keentool_security_service', '[ "$1" = status ]')
    executable(opt / 'bin/wan_syslog_service', 'exit 1')
    (opt / 'etc/pingtool.conf').write_text('WAN_SYSLOG_ENABLED="false"\n')
    (opt / 'etc/crontab').write_text('# */5 * * * * root /opt/bin/firewall_stats.sh\n0 4 * * * root /opt/bin/firewall_stats.sh -report daily\n0 5 * * * root /opt/bin/update_blocklist.sh\n')
    (opt / 'var/spool/cron/crontabs/root').write_text('*/5 * * * * /opt/bin/firewall_stats.sh\n')

    # Use the real CLI in release validation, with Python's SQLite as a local fallback.
    sqlite = shutil.which('sqlite3') or '/tmp/keentool-security-runtime/root/usr/bin/sqlite3'
    if Path(sqlite).is_file():
        (tools / 'sqlite3').symlink_to(sqlite)
    else:
        shim = tools / 'sqlite3'
        shim.write_text('''#!/usr/bin/env python3
import pathlib,sqlite3,sys
assert '-readonly' in sys.argv and '-init' in sys.argv
try:
 c=sqlite3.connect(pathlib.Path(sys.argv[-2]).as_uri()+'?mode=ro', uri=True)
 for q in sys.argv[-1].split(';'):
  if q.strip():
   for row in c.execute(q):
    print('|'.join('' if col is None else str(col) for col in row))
except sqlite3.Error as e:
 print(e,file=sys.stderr);sys.exit(1)
''')
        shim.chmod(0o755)

    env = dict(os.environ, KT_DIAG_OPT=str(opt), KT_DIAG_PROC=str(proc),
               KT_DIAG_BASH='/bin/bash', KT_PATH=str(tools)+':'+os.environ['PATH'], TZ='UTC')
    def run(*args):
        return subprocess.run(['bash', str(script), *args], env=env, text=True, capture_output=True, timeout=30)
    def has(result, label, value):
        assert any(line.strip().startswith(label) and value in line for line in result.stdout.splitlines()), result.stdout + result.stderr

    r = run('--services')
    assert r.returncode == 0 and not r.stderr
    has(r, 'Scheduler (cron)', 'STOPPED')
    assert '101' in r.stdout and '102' not in r.stdout
    has(r, 'Dashboard (lighttpd)', 'PID(s): 103')
    has(r, 'Firewall logger', 'STOPPED')
    has(r, 'Traffic (vnStat)', 'PAUSED')
    has(r, 'System log (syslog-ng)', 'NOT INSTALLED')
    has(r, 'Security monitoring', 'RUNNING')
    has(r, 'PPP/WAN monitor', 'DISABLED')
    syslog_dir = opt / 'libexec'
    syslog_dir.mkdir()
    syslog = executable(syslog_dir / 'syslog-ng')
    process(106, 'syslog-ng', syslog)
    (proc / '106/cmdline').write_bytes(b'supervising syslog-ng\0')
    has(run('--services'), 'System log (syslog-ng)', 'STOPPED')
    process(107, 'renamed-worker', syslog)
    process(108, 'syslog-ng', executable(work / 'native-syslog-ng'))
    has(run('--services'), 'System log (syslog-ng)', 'PID(s): 107')
    process(104, 'crond', cron)
    has(run('--services'), 'Scheduler (cron)', 'PID(s): 104')

    health = opt / 'bin/firewall_health'
    executable(health, """printf '%s\n' '{"enabled":true,"applied":true,"healthy":true,"ipv4_ok":true,"ipv6_ok":true}'""")
    db = opt / 'etc/firewall_stats.db'
    r = run('--firewall')
    assert r.returncode == 1 and not db.exists()
    has(r, 'SQLite integrity', 'MISSING')
    has(r, 'Statistics collection', '1 active')
    has(r, 'Blocklist refresh', '1 active')
    db.write_bytes(b'Not a SQLite database')
    r = run('--firewall')
    assert r.returncode == 1
    has(r, 'SQLite integrity', 'FAILED')
    db.unlink()
    with sqlite3.connect(db) as c:
        c.execute('create table unrelated(x)')
    r = run('--firewall')
    assert r.returncode == 1
    has(r, 'Statistics schema', 'FAILED')
    with sqlite3.connect(db) as c:
        c.executescript('''CREATE TABLE drops(timestamp INTEGER,count INTEGER,list_name TEXT);
        CREATE TABLE kt_ip_hits(timestamp INTEGER,ip TEXT,count INTEGER,list_type TEXT);
        CREATE VIEW ip_drops AS SELECT * FROM kt_ip_hits;
        CREATE TABLE kt_ip_info(ip TEXT,port_history TEXT,target_port INTEGER);
        CREATE VIEW ip_info AS SELECT * FROM kt_ip_info;
        INSERT INTO drops VALUES(1700000000,1,'example');''')
    before = db.read_bytes()
    r = run('--firewall')
    assert r.returncode == 0 and before == db.read_bytes(), r.stdout+r.stderr
    has(r, 'Kernel hook', 'OK')
    has(r, 'SQLite integrity', 'OK')
    has(r, 'Statistics schema', 'OK')
    has(r, 'Storage format', 'Packed (Compact)')
    has(r, 'Latest counter sample', '2023-11-14 22:13:20')
    has(r, 'Latest IP sample', 'No samples')
    executable(health, """printf '%s\n' '{"enabled":true,"applied":false,"healthy":false,"ipv4_ok":false,"ipv6_ok":false}'""")
    r = run('--firewall')
    assert r.returncode == 1
    has(r, 'Kernel hook', 'FAILED')
    has(r, 'SQLite integrity', 'OK')
print('PASS: service identity, zombie and native-process rejection, cron, hook, missing/corrupt/schema/packed database and read-only checks.')
