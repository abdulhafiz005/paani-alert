# Deploying Pani Kab? (Ubuntu 24.04 EC2, Nginx, PHP-FPM, SQLite, HTTPS)

One EC2 instance, no load balancer. Nginx terminates HTTPS (Let's Encrypt) and passes PHP to PHP-FPM. The database is a single SQLite file. There are no queue workers or scheduled tasks to run.

Run the blocks in order as the default `ubuntu` user, which owns the code and `.env`. Commands that write runtime files (`storage`, `bootstrap/cache`, the database) run as `www-data` with `sudo -u www-data`, so PHP-FPM can always write to them.

|               |                                                                        |
| ------------- | ---------------------------------------------------------------------- |
| App directory | `/var/www/paani-alert`                                                 |
| Database      | `/var/www/paani-alert/database/database.sqlite`                        |
| PHP           | 8.3 (`composer.lock` requires `^8.3`; Ubuntu 24.04 ships 8.3)          |
| Node.js       | 24 LTS (the build tool needs `^22.18` or `^24.11`)                     |
| Upload limit  | 10 MB in Nginx and PHP (the app itself accepts leak photos up to 5 MB) |

## 0. Before you start

1. **DNS:** create an `A` record for your subdomain pointing at the instance's Elastic IP. Wait until `dig +short <your subdomain>` returns that IP; Let's Encrypt needs it.
2. **Security group:** allow inbound TCP 80 and 443 from anywhere and 22 from your own IP only.
3. **Instance size:** the frontend build needs about 1 GB of free memory. On instances with 1 GB RAM or less, add swap (step 1b).

Set these two variables in your shell. **Every later block uses them**, so set them again if you reconnect.

```bash
export DOMAIN=paani.example.com          # your subdomain
export CERT_EMAIL=you@example.com        # Let's Encrypt expiry notices
```

## 1. System packages

### 1a. PHP 8.3 with the extensions the app needs, Nginx, Composer, SQLite, Certbot

`php8.3-common` (installed as a dependency) already provides ctype, exif, fileinfo, iconv, pdo, tokenizer and the other core extensions. The packages below add the rest required by `composer.lock` and the app: `pdo_sqlite`, `gd` (photo re-encoding), `mbstring`, `xml`/`dom`, `curl` (Gemini), `intl` and `zip`.

```bash
sudo apt update && sudo apt -y upgrade
sudo apt install -y nginx git unzip sqlite3 certbot composer \
  php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-gd php8.3-mbstring \
  php8.3-xml php8.3-curl php8.3-intl php8.3-zip php8.3-bcmath
```

Check that every required extension is loaded. This should print nothing:

```bash
for ext in ctype curl dom exif fileinfo filter gd hash iconv intl json libxml mbstring openssl pcre pdo_sqlite session tokenizer xml zip; do
  php -m | grep -qix "$ext" || echo "MISSING: $ext"
done
php -v | head -1 && composer --version
```

### 1b. Swap (only on instances with 1 GB RAM or less)

```bash
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile
sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

### 1c. Node.js 24

Ubuntu's own `nodejs` package is too old for the build, so install Node 24 from NodeSource:

```bash
curl -fsSL https://deb.nodesource.com/setup_24.x -o /tmp/nodesource_setup.sh
sudo -E bash /tmp/nodesource_setup.sh
sudo apt install -y nodejs
node -v && npm -v
```

## 2. PHP upload limits (10 MB)

```bash
sudo tee /etc/php/8.3/fpm/conf.d/99-paani.ini > /dev/null <<'EOF'
upload_max_filesize = 10M
post_max_size = 10M
expose_php = Off
EOF
sudo systemctl restart php8.3-fpm
php-fpm8.3 -i 2>/dev/null | grep -E '^(upload_max_filesize|post_max_size)'
```

## 3. Get the code

```bash
sudo mkdir -p /var/www/paani-alert
sudo chown ubuntu:www-data /var/www/paani-alert
git clone https://github.com/abdulhafiz005/paani-alert.git /var/www/paani-alert
cd /var/www/paani-alert
```

## 4. Production `.env`

This writes the whole file. `APP_KEY` and `GEMINI_API_KEY` stay empty here: the key is generated in step 6 and you paste the Gemini key by hand. Never commit `.env`; it is already in `.gitignore`.

```bash
cd /var/www/paani-alert
cat > .env <<EOF
APP_NAME="Pani Kab?"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://${DOMAIN}

APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_FAKER_LOCALE=en_US
APP_MAINTENANCE_DRIVER=file

BCRYPT_ROUNDS=12

LOG_CHANNEL=daily
LOG_DAILY_DAYS=14
LOG_DEPRECATIONS_CHANNEL=null
LOG_LEVEL=warning

DB_CONNECTION=sqlite
DB_DATABASE=/var/www/paani-alert/database/database.sqlite

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=false
SESSION_PATH=/
SESSION_DOMAIN=null
SESSION_SECURE_COOKIE=true

BROADCAST_CONNECTION=log
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
CACHE_STORE=database
MAIL_MAILER=log

VITE_APP_NAME="\${APP_NAME}"

# No load balancer or proxy in front of Nginx: leave empty so client IPs are not spoofable.
TRUSTED_PROXIES=

# "Report in your own words" (server-side only; never sent to the browser).
GEMINI_API_KEY=
GEMINI_MODEL=gemini-3.5-flash-lite
GEMINI_BASE_URL=https://generativelanguage.googleapis.com/v1beta
GEMINI_TIMEOUT_SECONDS=8
GEMINI_CONNECT_TIMEOUT_SECONDS=3
GEMINI_TOTAL_TIMEOUT_SECONDS=10
GEMINI_THINKING_LEVEL=MINIMAL
EOF
chmod 640 .env && sudo chgrp www-data .env
```

Add the Gemini key by hand. Without it the free-text box shows a message and the normal report buttons keep working.

```bash
nano /var/www/paani-alert/.env      # fill in GEMINI_API_KEY=...
```

## 5. Install dependencies and build the frontend

Composer installs without dev packages. The build calls `php artisan wayfinder:generate`, which needs `.env` and the production Composer packages already in place.

```bash
cd /var/www/paani-alert
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build
```

## 6. Permissions, app key, database and demo data

`storage`, `bootstrap/cache` and the `database` folder must be writable by PHP-FPM (`www-data`). SQLite also writes journal files next to the database, so the whole folder needs to be writable, not just the file.

```bash
cd /var/www/paani-alert
sudo chown -R ubuntu:www-data storage bootstrap/cache database
sudo chmod -R ug+rwX,o-rwx storage bootstrap/cache database
sudo find storage bootstrap/cache database -type d -exec chmod g+s {} +

php artisan key:generate --force                 # as ubuntu: only ubuntu can write .env
sudo -u www-data touch database/database.sqlite
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan db:seed --class=AreaSeeder --force
sudo -u www-data php artisan db:seed --class=DemoDataSeeder --force
php artisan storage:link                         # as ubuntu: creates public/storage
```

`DemoDataSeeder` prints the private Saanjha Tanker demo links **once**; only their hashes are stored. Copy them somewhere safe if you want to demo the member and driver pages. All demo data is labelled "Demo" in the app.

## 7. Nginx and HTTPS

### 7a. Temporary HTTP site so Let's Encrypt can verify the domain

```bash
sudo mkdir -p /var/www/certbot
sudo rm -f /etc/nginx/sites-enabled/default
sudo tee /etc/nginx/sites-available/paani-alert > /dev/null <<'EOF'
server {
    listen 80;
    listen [::]:80;
    server_name __DOMAIN__;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }

    location / {
        return 404;
    }
}
EOF
sudo sed -i "s/__DOMAIN__/${DOMAIN}/g" /etc/nginx/sites-available/paani-alert
sudo ln -sf /etc/nginx/sites-available/paani-alert /etc/nginx/sites-enabled/paani-alert
sudo nginx -t && sudo systemctl reload nginx
```

### 7b. Certificate (Certbot, webroot)

```bash
sudo certbot certonly --webroot -w /var/www/certbot -d "$DOMAIN" \
  --email "$CERT_EMAIL" --agree-tos --no-eff-email \
  --deploy-hook "systemctl reload nginx"
```

Renewal runs automatically through the `certbot.timer` that the Ubuntu package installs. Test it with:

```bash
sudo certbot renew --dry-run
```

### 7c. Full site configuration

This is the complete config. It includes:

- the HTTP to HTTPS redirect, with the ACME path kept for renewals
- a 10 MB request body limit
- the Laravel front controller
- an access log that **redacts private tanker tokens**: `/tanker/m/<token>` and `/tanker/d/<token>/…` are written as `/tanker/m/[redacted]` and `/tanker/d/[redacted]/…`, in both the request path and the Referer

```bash
sudo tee /etc/nginx/sites-available/paani-alert > /dev/null <<'EOF'
# Pani Kab? (paani-alert): keep private member/driver tokens out of the access log.
map $request_uri $paani_safe_uri {
    "~^/tanker/(?<paani_kind>[md])/[^/?#]+(?<paani_rest>.*)$" "/tanker/$paani_kind/[redacted]$paani_rest";
    default $request_uri;
}

map $http_referer $paani_safe_referer {
    "~^(?<paani_ref_origin>https?://[^/]+)/tanker/(?<paani_ref_kind>[md])/[^/?#]+(?<paani_ref_rest>.*)$" "$paani_ref_origin/tanker/$paani_ref_kind/[redacted]$paani_ref_rest";
    default $http_referer;
}

log_format paani_redacted '$remote_addr - $remote_user [$time_local] '
                          '"$request_method $paani_safe_uri $server_protocol" '
                          '$status $body_bytes_sent "$paani_safe_referer" "$http_user_agent"';

server {
    listen 80;
    listen [::]:80;
    server_name __DOMAIN__;

    access_log /var/log/nginx/paani-alert.access.log paani_redacted;
    error_log /var/log/nginx/paani-alert.error.log warn;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }

    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    # Ubuntu 24.04 ships Nginx 1.24: http2 goes on the listen line (the "http2 on;" directive needs 1.25.1+).
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name __DOMAIN__;

    root /var/www/paani-alert/public;
    index index.php;
    charset utf-8;
    server_tokens off;

    ssl_certificate /etc/letsencrypt/live/__DOMAIN__/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/__DOMAIN__/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;
    ssl_session_cache shared:PaaniSSL:10m;
    ssl_session_timeout 1d;
    ssl_session_tickets off;

    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;

    client_max_body_size 10m;

    access_log /var/log/nginx/paani-alert.access.log paani_redacted;
    error_log /var/log/nginx/paani-alert.error.log warn;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/certbot;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ^~ /build/ {
        expires 1y;
        access_log off;
        try_files $uri =404;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_split_path_info ^(.+\.php)(/.*)$;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT $realpath_root;
        fastcgi_hide_header X-Powered-By;
        fastcgi_read_timeout 30s;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
sudo sed -i "s/__DOMAIN__/${DOMAIN}/g" /etc/nginx/sites-available/paani-alert
sudo nginx -t && sudo systemctl reload nginx
```

Nginx's error log has no custom format. If PHP-FPM is down or a request fails at the Nginx level, its error line can include the request path. Error-log entries are rare, but treat `paani-alert.error.log` as sensitive. Laravel's own log does not record request URLs.

## 8. Cache config and routes, create the admin

Run `optimize` after **every** `.env` change. With the config cached, `.env` is not read again until you do.

```bash
cd /var/www/paani-alert
sudo -u www-data php artisan optimize
sudo systemctl reload php8.3-fpm
```

Create the admin. There is no public registration. In production the password must be at least 12 characters with upper and lower case, numbers and symbols, and must not appear in known breaches (checked online):

```bash
sudo -u www-data php artisan paani:create-admin you@example.com --name="Your Name"
```

Or generate a random password that is printed once:

```bash
sudo -u www-data php artisan paani:create-admin you@example.com --name="Your Name" --generate-password
```

## 9. Check the deployment

```bash
curl -sI "https://${DOMAIN}/up" | head -1                 # HTTP/2 200
curl -sI "http://${DOMAIN}/" | grep -i '^location'        # redirects to https
curl -s "https://${DOMAIN}/nope" | grep -o '<title>[^<]*' # "Not Found", no debug page
curl -s -o /dev/null -w '%{http_code}\n' -X POST "https://${DOMAIN}/api/supply-reports/interpret" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' -d '{"text":"Clifton mein pani aa gaya"}'
                                                          # 200 with a key, 503 without
sudo tail -n 5 /var/log/nginx/paani-alert.access.log      # tanker links show [redacted]
```

Then sign in at `https://<your subdomain>/login` and open `/admin/leaks` and `/admin/tankers`.

## 10. Updating to the latest code

```bash
cd /var/www/paani-alert
sudo -u www-data php artisan down --retry=15
git pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize
sudo systemctl reload php8.3-fpm
sudo -u www-data php artisan up
```

## 11. Fresh demo data right before the demo

The demo's "live" supply statuses are seeded 12 to 138 minutes in the past and drop out of the 3-hour window after that. **Reseed within about an hour of the demo.**

`migrate:fresh` is blocked in production on purpose. These commands:

1. back up the database
2. delete only rows marked as demo
3. seed fresh demo data
4. clear rate-limit counters so testers are not throttled

Real reports, admins and areas are kept. A real leak report that was clustered into a demo leak ticket is removed with that ticket.

```bash
cd /var/www/paani-alert
sudo -u www-data mkdir -p storage/app/backups
sudo -u www-data sqlite3 database/database.sqlite ".backup 'storage/app/backups/before-reseed-$(date +%F-%H%M).sqlite'"

sudo -u www-data sqlite3 database/database.sqlite <<'EOF'
PRAGMA foreign_keys = ON;
BEGIN;
DELETE FROM supply_reports WHERE is_demo = 1;
DELETE FROM leak_ticket_status_changes WHERE leak_ticket_id IN (SELECT id FROM leak_tickets WHERE is_demo = 1);
DELETE FROM leak_reports WHERE leak_ticket_id IN (SELECT id FROM leak_tickets WHERE is_demo = 1);
DELETE FROM leak_tickets WHERE is_demo = 1;
DELETE FROM tanker_group_members WHERE tanker_group_id IN (SELECT id FROM tanker_groups WHERE is_demo = 1);
DELETE FROM tanker_groups WHERE is_demo = 1;
COMMIT;
EOF

sudo -u www-data php artisan db:seed --class=DemoDataSeeder --force
sudo -u www-data php artisan cache:clear
```

The seeder prints **new** private tanker demo links; the old ones stop working.

## Notes

- **Secrets:** `APP_KEY`, `GEMINI_API_KEY` and admin passwords exist only in `/var/www/paani-alert/.env` and the database on the server. Nothing secret is in the repository.
- **Logs:** Laravel writes to `storage/logs/laravel-YYYY-MM-DD.log` (kept 14 days) and Nginx to `/var/log/nginx/paani-alert.*.log`. Free-text reports are never logged by the app.
- **Backups:** the whole state is `database/database.sqlite` plus `storage/app/public` (leak photos). Copy both off the instance regularly, for example with the `.backup` command above and `aws s3 cp`.
