#!/usr/bin/env bash
# READ-ONLY inspection of the target server before installing Campora alongside existing software.
# Makes no changes. Output is encrypted by the workflow before it reaches the (public) Actions log.
set -u
S=""; if [ "$(id -u)" -ne 0 ]; then sudo -n true 2>/dev/null && S="sudo -n"; fi
sec() { echo; echo "===== $1 ====="; }

sec "System";        uname -a; cat /etc/os-release 2>/dev/null | head -4; uptime; nproc
sec "User";          id; echo "sudo without password: $([ -n "$S" ] || [ "$(id -u)" -eq 0 ] && echo yes || echo no)"
sec "Memory";        free -m; swapon --show 2>/dev/null
sec "Disk";          df -h -x tmpfs -x devtmpfs; $S du -sh /var/www /home /var/lib/mysql /var/lib/postgresql /usr/local/cpanel 2>/dev/null
sec "Listening ports"; $S ss -tlnp 2>/dev/null || ss -tln
sec "Control panels"; for p in /usr/local/cpanel /usr/local/directadmin /usr/local/CyberCP /usr/local/hestia /opt/plesk /usr/local/vesta /www/server/panel /etc/webmin; do [ -e "$p" ] && echo "found: $p"; done; echo "(end)"
sec "Web servers";   for c in nginx apache2 httpd litespeed lshttpd caddy openlitespeed; do command -v $c >/dev/null && echo "$c: $($c -v 2>&1 | head -1)"; done
                     systemctl is-active nginx apache2 httpd lsws caddy 2>/dev/null | paste -sd' '
                     ls /etc/nginx/sites-enabled /etc/nginx/conf.d /etc/apache2/sites-enabled /etc/httpd/conf.d 2>/dev/null
sec "Site domains (server_name / ServerName)"
                     $S grep -rhoE "^\s*(server_name|ServerName|ServerAlias)\s+[^;]+" /etc/nginx /etc/apache2 /etc/httpd 2>/dev/null | sort -u | head -60
sec "PHP";           ls /etc/php 2>/dev/null; command -v php >/dev/null && php -v | head -1 && php -m | grep -iE "pgsql|mysql|redis|intl|mbstring|gd|zip" | paste -sd' '
                     ls /run/php/ 2>/dev/null; systemctl list-units --type=service --state=running 2>/dev/null | grep -iE "php|fpm" | awk '{print $1}'
sec "Databases";     command -v psql >/dev/null && psql --version; command -v mysql >/dev/null && mysql --version
                     systemctl list-units --type=service --state=running 2>/dev/null | grep -iE "postgres|mysql|mariadb|redis|mongo|memcache" | awk '{print $1}'
                     $S grep -E "^\s*(requirepass|bind|port)\b" /etc/redis/redis.conf 2>/dev/null | sed 's/requirepass .*/requirepass <set>/'
sec "Node / process managers"; command -v node >/dev/null && node -v; command -v pm2 >/dev/null && $S pm2 ls 2>/dev/null | head -20
                     command -v supervisorctl >/dev/null && $S supervisorctl status 2>/dev/null | head -30
                     command -v docker >/dev/null && $S docker ps --format '{{.Names}}  {{.Image}}  {{.Ports}}' 2>/dev/null
sec "Tools";         for c in git composer ffmpeg certbot ufw fail2ban-client rclone; do printf '%s: ' "$c"; command -v $c >/dev/null && echo yes || echo no; done
sec "Firewall";      $S ufw status 2>/dev/null | head -20; $S iptables -S 2>/dev/null | head -5
sec "Cron (root + user)"; $S crontab -l 2>/dev/null | grep -v '^#' | head -20; crontab -l 2>/dev/null | grep -v '^#' | head -20; ls /etc/cron.d 2>/dev/null
sec "Top memory users"; ps -eo rss,comm --sort=-rss | head -12
sec "Bandwidth (vnstat if present)"; command -v vnstat >/dev/null && vnstat -m 2>/dev/null | tail -6 || echo "vnstat not installed"
echo; echo "===== done ====="
