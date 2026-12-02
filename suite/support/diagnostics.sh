#!/opt/bin/bash
# KEENTOOL DIAGNOSTICS v1.0.1 — read-only runtime and firewall database checks.
export PATH=${KT_PATH:-/opt/bin:/opt/sbin:/opt/usr/bin:/opt/usr/sbin:/usr/sbin:/usr/bin:/sbin:/bin}
export LC_ALL=C
opt=${KT_DIAG_OPT:-/opt}
proc=${KT_DIAG_PROC:-/proc}
BASH_BIN=${KT_DIAG_BASH:-/opt/bin/bash}
if [ -z "${TZ:-}" ];then
    for tzfile in /etc/TZ "$opt/etc/TZ";do
        if [ -s "$tzfile" ];then IFS= read -r TZ < "$tzfile";export TZ;break;fi
    done
fi

row() { printf '  %-23s %-20s %s\n' "$1" "$2" "${3:-}"; }
bounded() { command timeout "$@"; }

declare -A live paused
# The daemon can have a renamed comm and an executable under libexec.
# Keep the expected executable identity independent of its process title.
daemon_dirs=(bin sbin usr/bin usr/sbin)
syslog_dirs=("${daemon_dirs[@]}" libexec usr/libexec)

scan_processes() {
    local d name stat fields title dir
    local -a syslog_bins=()
    for dir in "${syslog_dirs[@]}";do
        [ ! -x "$opt/$dir/syslog-ng" ] || syslog_bins+=("$opt/$dir/syslog-ng")
    done
    [ -r "$proc/self/stat" ] || return 1
    for d in "$proc"/[0-9]*; do
        IFS= read -r name 2>/dev/null < "$d/comm" || continue
        case "$name" in
            lighttpd|ulogd|ulogd2|crond|cron|vnstatd|syslog-ng) ;;
            *)
                # Only a verified executable may override an unexpected comm.
                for dir in "${syslog_bins[@]}";do
                    if [[ "$d/exe" -ef "$dir" ]];then name=syslog-ng;break;fi
                done
                [ "$name" = syslog-ng ] || continue;;
        esac
        if [ "$name" = syslog-ng ];then
            title=''
            IFS= read -r -d '' title 2>/dev/null < "$d/cmdline" || :
            case "$title" in 'supervising syslog-ng'|'supervising syslog-ng '*) continue;;esac
        fi
        IFS= read -r stat 2>/dev/null < "$d/stat" || continue
        fields=${stat##*) }
        case "$fields" in
            Z\ *|X\ *|x\ *) continue;;
            T\ *|t\ *) paused[${d##*/}]=true;;
            [A-Za-z]\ *) ;;
            *) continue;;
        esac
        live[$name]="${live[$name]:-} ${d##*/}"
    done
    return 0
}

daemon() {
    local label=$1 name dir pid file found='' other='' stopped='' unknown='' installed=false init
    shift
    local -a dirs
    for name; do
        dirs=("${daemon_dirs[@]}")
        [ "$name" != syslog-ng ] || dirs=("${syslog_dirs[@]}")
        for dir in "${dirs[@]}"; do
            file=$opt/$dir/$name
            [ -x "$file" ] || continue
            installed=true
        done
        for init in "$opt"/etc/init.d/S*"$name"*; do
            [ ! -x "$init" ] || installed=true
        done
        for pid in ${live[$name]:-}; do
            if [ ! -e "$proc/$pid/exe" ];then unknown+=" $pid";continue;fi
            local match=false
            for dir in "${dirs[@]}"; do
                file=$opt/$dir/$name
                if [[ -x "$file" && "$proc/$pid/exe" -ef "$file" ]];then match=true;break;fi
            done
            if [ "$match" = true ];then
                if [ "${paused[$pid]:-}" = true ];then stopped+=" $pid";else found+=" $pid";fi
            else other+=" $pid";fi
        done
    done
    if [ -n "$found" ];then row "$label" RUNNING "Entware PID(s):${found}"
    elif [ -n "$stopped" ];then row "$label" PAUSED "Entware PID(s):${stopped}"
    elif [ -n "$unknown" ];then row "$label" UNVERIFIED "Executable could not be inspected; PID(s):${unknown}"
    elif [ -n "$other" ];then
        if [ "$installed" = true ];then row "$label" STOPPED "No matching Entware process; other PID(s):${other}"
        else row "$label" 'NOT INSTALLED' "Other PID(s):${other}";fi
    elif [ "$installed" = true ];then row "$label" STOPPED 'Installed; no matching live process'
    else row "$label" 'NOT INSTALLED';fi
}

suite_service() {
    local label=$1 executable=$2 rc
    if [ ! -x "$opt/bin/$executable" ];then row "$label" 'NOT INSTALLED';return;fi
    if ! command -v timeout >/dev/null;then row "$label" UNAVAILABLE 'timeout missing';return;fi
    bounded 5 "$BASH_BIN" "$opt/bin/$executable" status >/dev/null 2>&1;rc=$?
    case "$rc" in
      0) row "$label" RUNNING 'Service status verified';;
      1)
        if [ "$executable" = wan_syslog_service ] &&
           grep -Eq "^[[:space:]]*WAN_SYSLOG_ENABLED=(false|'false'|\"false\")[[:space:]]*(#.*)?$" "$opt/etc/pingtool.conf" 2>/dev/null;then
            row "$label" DISABLED 'Disabled in pingtool.conf'
        else row "$label" STOPPED 'Status check did not confirm a live service';fi;;
      *) row "$label" UNAVAILABLE "Status check exit: $rc";;
    esac
}

services() {
    echo 'Service status (read-only)'
    if scan_processes;then
        daemon 'Scheduler (cron)' crond cron
        daemon 'Firewall logger' ulogd ulogd2
        if [ "${1:-}" != firewall ];then
            daemon 'Dashboard (lighttpd)' lighttpd
            daemon 'Traffic (vnStat)' vnstatd
            daemon 'System log (syslog-ng)' syslog-ng
        fi
    else row 'Process table' UNAVAILABLE '/proc is not readable';fi
    suite_service 'Security monitoring' keentool_security_service
    [ "${1:-}" = firewall ] || suite_service 'PPP/WAN monitor' wan_syslog_service
}

schedule() {
    local label=$1 program=$2 extra=${3:-} path count=0 readable=false
    for path in "$opt/etc/crontab" "$opt/var/spool/cron/crontabs/root";do
        [ -r "$path" ] || continue
        readable=true
        count=$((count+$(awk -v program="$program" -v exclude="$extra" '
            /^[[:space:]]*#/ {next}
            $1 ~ /^([0-9*]|@)/ && $0 ~ ("(^|[[:space:]/])" program "([[:space:];>|&]|$)") &&
            (exclude=="" || $0 !~ exclude) {n++} END{print n+0}' "$path")))
    done
    if [ "$count" -gt 0 ];then row "$label" CONFIGURED "$count active crontab entry/entries"
    elif [ "$readable" = true ];then row "$label" 'NOT SCHEDULED'
    else row "$label" UNAVAILABLE 'No readable crontab';fi
}

sql() { bounded 20 sqlite3 -batch -noheader -bail -init /dev/null -readonly -cmd '.timeout 3000' "$@"; }

db_check() {
    local label=$1 path=$2 result rc
    if [ ! -e "$path" ];then row "$label" MISSING 'No database file';return 1;fi
    if [ ! -f "$path" ] || [ ! -r "$path" ];then row "$label" UNAVAILABLE 'Not a readable regular file';return 1;fi
    if ! command -v sqlite3 >/dev/null || ! command -v timeout >/dev/null;then
        row "$label" UNAVAILABLE 'sqlite3 or timeout is missing';return 1
    fi
    result=$(sql "$path" 'PRAGMA query_only=ON; PRAGMA quick_check(1);' 2>&1);rc=$?
    if [ "$rc" -ne 0 ];then
        case "$result" in
            *'not a database'*|*'malformed'*) row "$label" FAILED 'SQLite file is not valid or is corrupt';;
            *locked*|*busy*) row "$label" BUSY 'SQLite lock prevented the check; retry later';;
            *) row "$label" UNAVAILABLE "SQLite could not complete the check (exit $rc)";;
        esac
        return 1
    fi
    if [ "$result" != ok ];then row "$label" FAILED 'SQLite quick_check detected an integrity issue';return 1;fi
    row "$label" OK 'SQLite quick_check'
}

firewall_database() {
    local path=${KT_FW_DB:-$opt/etc/firewall_stats.db} shape metrics
    echo 'Firewall statistics database'
    db_check 'SQLite integrity' "$path" || return 1
    shape=$(sql "$path" "
SELECT (SELECT count(*) FROM pragma_table_info('drops') WHERE name IN ('timestamp','count','list_name')) || '|' ||
       (SELECT count(*) FROM pragma_table_info('ip_drops') WHERE name IN ('timestamp','ip','count','list_type')) || '|' ||
       (SELECT count(*) FROM pragma_table_info('ip_info') WHERE name IN ('ip','port_history','target_port'));" 2>/dev/null)
    if [ "$shape" != '3|4|3' ];then row 'Statistics schema' FAILED 'Required tables/views or columns are missing or unreadable';return 1;fi
    row 'Statistics schema' OK 'drops, ip_drops, ip_info'
    metrics=$(sql "$path" "
BEGIN;
SELECT 'Database size|' || printf('%.1f MiB', page_count*page_size/1048576.0),
       'Reusable space|' || printf('%.1f MiB',freelist_count*page_size/1048576.0)
 FROM pragma_page_count(),pragma_page_size(),pragma_freelist_count();
SELECT 'Storage format|' || CASE WHEN EXISTS(SELECT 1 FROM sqlite_master WHERE name='kt_ip_info' AND type='table') THEN 'Packed (Compact)'
  WHEN EXISTS(SELECT 1 FROM sqlite_master WHERE name='kt_ip_hits' AND type='table') THEN 'IP dictionary' ELSE 'Traditional' END;
SELECT 'Latest counter sample|' || COALESCE(datetime(MAX(timestamp),'unixepoch','localtime'),'No samples') FROM drops;
SELECT 'Latest IP sample|' || COALESCE(datetime(MAX(timestamp),'unixepoch','localtime'),'No samples') FROM ip_drops;
COMMIT;" 2>/dev/null) || { row 'Statistics metadata' UNAVAILABLE 'Database queries did not complete';return 1; }
    printf '%s\n' "$metrics" | tr '|' '\t' | awk -F '\t' '{for(i=1;i<NF;i+=2)printf "  %-23s %s\n",$i,$(i+1)}'
    echo '  Sample timestamps are in router local time.'
}

firewall() {
    local health rc=0
    echo 'Firewall integration'
    if [ -x "$opt/bin/firewall_health" ] && command -v timeout >/dev/null;then
        if health=$(bounded 10 "$BASH_BIN" "$opt/bin/firewall_health" 2>/dev/null);then
            case "$health" in
                *'"enabled":false,'*'"healthy":true,'*) row 'Kernel hook' DISABLED 'Firewall disabled; owned rules are absent';;
                *'"enabled":true,'*'"applied":true,'*'"healthy":true,'*) row 'Kernel hook' OK 'Expected rules and links verified';;
                *'"healthy":false,'*) row 'Kernel hook' FAILED 'Rules, links or configuration differ';rc=1;;
                *) row 'Kernel hook' UNAVAILABLE 'Unexpected health response';rc=1;;
            esac
        else row 'Kernel hook' UNAVAILABLE 'Health check did not complete';rc=1;fi
    else row 'Kernel hook' UNAVAILABLE 'firewall_health or timeout missing';rc=1;fi
    schedule 'Statistics collection' 'firewall_stats[.]sh' '(^|[[:space:]])-report([[:space:]]|$)'
    schedule 'Blocklist refresh' 'update_blocklist[.]sh'
    echo
    firewall_database || rc=1
    return "$rc"
}

case "${1:-}" in
    --services) services "${2:-}";;
    --firewall) firewall;;
    --doctor)
        echo 'KeenTool diagnostics (read-only)'
        echo 'Command availability'
        for cmd in bash curl sqlite3 ipset iptables smbclient vnstat tar timeout sha256sum; do
            if command -v "$cmd" >/dev/null;then row "$cmd" AVAILABLE;else row "$cmd" MISSING;fi
        done
        echo;df -h "$opt";echo
        services
        echo;echo 'Other scheduled jobs'
        schedule 'Ping collection' 'pingtool[.]sh'
        schedule 'Traffic export' 'traffic_manager[.]sh'
        schedule 'SMB backups' 'smb_backup_tool[.]sh'
        echo;db_check 'Ping database' "$opt/etc/pingtool/pingtool.db" || :
        echo;firewall
        ;;
    *) echo 'Usage: diagnostics.sh --doctor | --firewall | --services [firewall]' >&2;exit 2;;
esac
