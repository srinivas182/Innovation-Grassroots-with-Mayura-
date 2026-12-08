#!/usr/bin/env bash
# S18.4 One-time set-up of a fresh Ubuntu 24.04 VPS for Grassroots Enterprise (run as root).
#
#   DOMAIN=grassrootsenterprise.co.za ADMIN_EMAIL=ops@example.co.za \
#   REPO=git@github.com:srinivas182/Innovation-Grassroots-with-Mayura-.git \
#   bash provision.sh
#
# Safe to run again: every step checks before it changes anything. Installs nginx, PHP 8.3-FPM,
# MySQL 8, Redis, Supervisor, Node 22, Composer, rclone (off-server backups) and certbot; locks
# the firewall to SSH, HTTP and HTTPS; turns on automatic security updates and fail2ban.
set -euo pipefail

: "${DOMAIN:?Set DOMAIN, for example grassrootsenterprise.co.za}"
: "${ADMIN_EMAIL:?Set ADMIN_EMAIL for the TLS certificate expiry notices}"
: "${REPO:?Set REPO to the git URL of the application}"
ENVIRONMENT=${ENVIRONMENT:-production}   # or staging, for testing and prospect demos
case "$ENVIRONMENT" in production|staging) ;; *) echo "ENVIRONMENT must be production or staging." >&2; exit 1 ;; esac
APP_USER=${APP_USER:-deploy}
BASE=${BASE:-/srv/grassroots}
DB_NAME=${DB_NAME:-grassroots}
DB_USER=${DB_USER:-grassroots}
HERE=$(cd "$(dirname "$0")" && pwd)

[ "$(id -u)" -eq 0 ] || { echo "Run as root." >&2; exit 1; }
grep -q 'VERSION_ID="24.04"' /etc/os-release || { echo "This script is for Ubuntu 24.04." >&2; exit 1; }

step() { printf '\n== %s\n' "$*"; }

step "Time zone and packages"
timedatectl set-timezone Africa/Johannesburg
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -yq software-properties-common curl git unzip acl ufw fail2ban unattended-upgrades \
  nginx mysql-server redis-server supervisor certbot python3-certbot-nginx rclone
if ! command -v php8.3 >/dev/null; then
  apt-get install -yq php8.3-fpm php8.3-cli
fi
apt-get install -yq php8.3-{fpm,cli,mysql,redis,mbstring,xml,curl,zip,bcmath,intl,gd,opcache,sqlite3}
if ! command -v node >/dev/null || [ "$(node -v | cut -d. -f1)" != "v22" ]; then
  curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
  apt-get install -yq nodejs
fi
if ! command -v composer >/dev/null; then
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
  rm /tmp/composer-setup.php
fi

step "Automatic security updates"
cat > /etc/apt/apt.conf.d/20auto-upgrades <<'CONF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
CONF
# Reboot for kernel updates at 03:45, outside the backup window.
sed -i 's|^//\?Unattended-Upgrade::Automatic-Reboot .*|Unattended-Upgrade::Automatic-Reboot "true";|; s|^//\?Unattended-Upgrade::Automatic-Reboot-Time .*|Unattended-Upgrade::Automatic-Reboot-Time "03:45";|' /etc/apt/apt.conf.d/50unattended-upgrades

step "Firewall and SSH"
ufw default deny incoming
ufw default allow outgoing
ufw allow OpenSSH
ufw allow 'Nginx Full'
ufw --force enable
systemctl enable --now fail2ban
# Keys only; no root password sign-in.
sed -i 's/^#\?PasswordAuthentication .*/PasswordAuthentication no/; s/^#\?PermitRootLogin .*/PermitRootLogin prohibit-password/' /etc/ssh/sshd_config
systemctl reload ssh

step "Application user and folders"
id "$APP_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$APP_USER"
usermod -aG www-data "$APP_USER"
mkdir -p "$BASE"/{releases,shared/storage/{app/public,app/private,framework/{cache,sessions,views},logs},backups}
[ -f "$BASE/shared/.env" ] || install -m 640 "$HERE/config/env.$ENVIRONMENT.example" "$BASE/shared/.env"
chown -R "$APP_USER":www-data "$BASE"
chmod -R ug+rwX "$BASE/shared/storage"
cat > "$BASE/deploy.conf" <<CONF
REPO=$REPO
BASE=$BASE
DOMAIN=$DOMAIN
ENVIRONMENT=$ENVIRONMENT
CONF
mkdir -p "$BASE/scripts" && install -m 755 "$HERE/deploy.sh" "$BASE/scripts/deploy.sh"

step "MySQL"
if ! mysql -e "use \`$DB_NAME\`" 2>/dev/null; then
  DB_PASS=$(openssl rand -base64 30 | tr -d '/+=' | cut -c1-32)
  mysql <<SQL
CREATE DATABASE \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
CREATE DATABASE \`${DB_NAME}_restore_test\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${DB_NAME}_restore_test\`.* TO '$DB_USER'@'localhost';
FLUSH PRIVILEGES;
SQL
  sed -i "s|^DB_DATABASE=.*|DB_DATABASE=$DB_NAME|; s|^DB_USERNAME=.*|DB_USERNAME=$DB_USER|; s|^DB_PASSWORD=.*|DB_PASSWORD=$DB_PASS|" "$BASE/shared/.env"
  echo "Database password written to $BASE/shared/.env. Also store it in the password manager."
fi
install -m 644 "$HERE/config/mysql.cnf" /etc/mysql/mysql.conf.d/zz-grassroots.cnf
systemctl restart mysql

step "Redis"
sed -i 's/^# \?maxmemory .*/maxmemory 512mb/; s/^# \?maxmemory-policy .*/maxmemory-policy allkeys-lru/; s/^bind .*/bind 127.0.0.1 -::1/' /etc/redis/redis.conf
systemctl enable --now redis-server && systemctl restart redis-server

step "PHP-FPM"
install -m 644 "$HERE/config/php-fpm.conf" /etc/php/8.3/fpm/pool.d/grassroots.conf
install -m 644 "$HERE/config/php.ini" /etc/php/8.3/fpm/conf.d/99-grassroots.ini
install -m 644 "$HERE/config/php.ini" /etc/php/8.3/cli/conf.d/99-grassroots.ini
rm -f /etc/php/8.3/fpm/pool.d/www.conf
systemctl restart php8.3-fpm

step "nginx and TLS"
sed "s/__DOMAIN__/$DOMAIN/g; s|__BASE__|$BASE|g" "$HERE/config/nginx.conf" > /etc/nginx/sites-available/grassroots
if [ "$ENVIRONMENT" = staging ]; then
  # Keep staging out of search engines.
  sed -i 's|    server_tokens off;|    server_tokens off;\n    add_header X-Robots-Tag "noindex, nofollow" always;|' /etc/nginx/sites-available/grassroots
fi
ln -sfn /etc/nginx/sites-available/grassroots /etc/nginx/sites-enabled/grassroots
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
# A staging sub-domain has no www.
CERT_DOMAINS=(-d "$DOMAIN"); [ "$ENVIRONMENT" = production ] && CERT_DOMAINS+=(-d "www.$DOMAIN")
if [ ! -d "/etc/letsencrypt/live/$DOMAIN" ]; then
  certbot --nginx -n --agree-tos -m "$ADMIN_EMAIL" "${CERT_DOMAINS[@]}" --redirect \
    || echo "TLS not issued yet: point DNS at this server, then run: certbot --nginx ${CERT_DOMAINS[*]} --redirect"
fi

step "Queue workers and scheduler"
sed "s|__BASE__|$BASE|g; s/__USER__/$APP_USER/g" "$HERE/config/supervisor.conf" > /etc/supervisor/conf.d/grassroots.conf
supervisorctl reread && supervisorctl update
sed "s|__BASE__|$BASE|g; s/__USER__/$APP_USER/g" "$HERE/config/cron" > /etc/cron.d/grassroots
chmod 644 /etc/cron.d/grassroots

step "Sudo for deploys (reload PHP and restart workers only)"
cat > /etc/sudoers.d/grassroots-deploy <<CONF
$APP_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm, /usr/bin/supervisorctl restart grassroots-worker\:*
CONF
chmod 440 /etc/sudoers.d/grassroots-deploy

cat <<DONE

Server ready. Next:
  1. Fill in $BASE/shared/.env (APP_KEY, mail, WhatsApp, partners, BACKUP_PASSWORD).
  2. Add the deploy key for $REPO to /home/$APP_USER/.ssh and GitHub.
  3. Configure off-server backups: sudo -u $APP_USER rclone config  (remote name: offsite)
  4. First deploy: sudo -u $APP_USER $BASE/scripts/deploy.sh deploy v1.0.0
     Staging: then load the demo with sudo -u $APP_USER $BASE/scripts/deploy.sh demo-reset
See docs/launch/vps.md.
DONE
