from pathlib import Path
import os
import subprocess
import tempfile

root = Path(__file__).resolve().parents[1]
source = (root / "install.sh").read_text()
functions = source[source.index("kt_firewall_runtime(){"):source.index('\nwhile [ "$#" -gt 0 ];do')]
with tempfile.TemporaryDirectory() as td:
    root = Path(td)
    (root / "bin").mkdir()
    fixture = root / "bin/firewall_health"
    fixture.write_text('printf "%s" "$FIXTURE"\n')
    proc = root / "proc"
    (proc / "123").mkdir(parents=True)
    (proc / "123/comm").write_text("lighttpd\n")
    (proc / "123/status").write_text("Uid:\t100\t0\t0\t0\n")

    def run(code, fixture_json="", answer=""):
        env = dict(os.environ, FIXTURE=fixture_json, KT_INSTALL_HEALTH_PROMPTS="0")
        script = 'set -Eeuo pipefail\nphp_cli=php;runroot=$1;fw_fd=0\n' + functions + '\n' + code
        return subprocess.run(["bash", "-c", script, "test", td], env=env, input=answer,
                              text=True, capture_output=True, check=True).stdout

    drift = '{"enabled":true,"healthy":false,"ipv4_ok":false,"ipv6_ok":true}'
    assert run('kt_firewall_runtime "$runroot"', drift) == "drift FAILED OK"
    assert run('if kt_offer_firewall_repair "$runroot";then echo apply;else echo declined;fi',
               drift, "y\n").endswith("apply\n")
    assert run('if kt_offer_firewall_repair "$runroot";then echo apply;else echo declined;fi',
               drift, "\n").endswith("declined\n")
    for fixture_json in ('{}', '{"enabled":false,"healthy":true,"ipv4_ok":false,"ipv6_ok":false}'):
        assert run('if kt_offer_firewall_repair "$runroot";then echo apply;else echo declined;fi',
                   fixture_json, "y\n") == "declined\n"
    assert run('kt_web_runtime "$runroot/proc"') == "root detected"
    (proc / "123/status").write_text("Uid:\t100\t100\t100\t100\n")
    assert run('kt_web_runtime "$runroot/proc"') == "no root web process detected"
    (proc / "123/status").unlink()
    assert run('kt_web_runtime "$runroot/proc"') == "not verified"
    output = run(r'''
kt_web_runtime(){ echo "root detected"; }
kt_offer_web_isolation(){ echo "UNEXPECTED PROMPT"; }
lighttpd(){ :; }
timeout(){ shift; if [ "$1" = lighttpd ];then echo "SSL: library outdated" >&2;else "$@";fi; }
kt_runtime_health_summary
''', drift)
    assert "IPv4 FAILED | IPv6 OK" in output and "Package installed" in output
    assert "TLS library: lighttpd reported an outdated or unsupported library." in output
    assert "UNEXPECTED PROMPT" not in output
print("PASS: firewall drift and consent, disabled and invalid status, effective web UID, TLS warning and noninteractive advisory.")
