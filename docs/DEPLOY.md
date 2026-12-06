# Synop — Deploying to an Oracle Cloud free server

**Last updated:** 2026-12-06 · Written for the owner, step by step.

This puts Synop on a free Oracle Cloud server with its own `https://` address, so it works on your phone with your computer switched off. Do it **after** the branches you want are merged into `main`: the server runs `main`.

**What runs on the server:** nginx (web server) → PHP-FPM 8.5 (runs Laravel) → MySQL. Two background helpers: the **scheduler** (every minute; morning summary, care reminders) and the **queue worker** (background jobs). HTTPS comes from Let's Encrypt with a free DuckDNS name.

**Time:** one or two evenings the first time. Updates afterwards take about two minutes (step 12).

In the commands below, replace:
- `YOURNAME` with the DuckDNS name you pick (step 3), e.g. `cristy-synop`
- `SERVER_IP` with your server's public IP (step 2)
- `C:\path\to\ssh-key.key` with where you saved the key (step 2)

> **Learning note — SSH:** a secure way to type commands on another computer. You run `ssh …` in PowerShell on your PC, and every command after that runs on the server until you type `exit`.

---

## 0. Know the limits first

- **Free size (2026):** up to 2 Arm cores and 12 GB RAM in total, plus storage. Oracle halved this in mid-2026; check Oracle's *Always Free Resources* page for today's numbers.
- **Idle servers can be reclaimed.** On free accounts, Oracle may take back an Arm server that stays below 20% CPU, network *and* memory for 7 days. A personal app is mostly idle. Two ways to lower the risk:
  - Use 1 core / 6 GB (step 2), so MySQL + PHP use a bigger share of memory.
  - Upgrade the account to **Pay As You Go**. Always Free resources stay free, and Oracle says reclamation applies to free-tier accounts. Check this on Oracle's page before relying on it, and set a **budget alert** of $1 so you'd know about any charge.
- **Back up** (step 11). If the server is reclaimed, the backups are what you keep.

## 1. Create the Oracle account

1. Sign up at cloud.oracle.com (Free Tier). A card is needed to verify you; Always Free resources aren't charged.
2. **Home region:** pick one close to you, e.g. *Singapore* or *Japan East (Tokyo)*. It can't be changed later, and free Arm capacity depends on the region.

## 2. Create the server

1. Menu → **Compute → Instances → Create instance**.
2. **Image:** *Canonical Ubuntu 24.04*.
3. **Shape:** *Ampere → VM.Standard.A1.Flex*, **1 OCPU, 6 GB memory**.
4. **Networking:** keep the new virtual cloud network and **assign a public IPv4 address**.
5. **SSH keys:** *Generate a key pair for me* → **Save private key**. Keep that file safe; it's the only way in.
6. Create. If you get *Out of host capacity*, try another availability domain or try again later.
7. When it's running, copy the **Public IP address** (this is `SERVER_IP`).

**Open the web ports in Oracle's firewall:** Instance → *Subnet* link → *Security* (Security Lists) → *Default Security List* → **Add Ingress Rules**:
- Source CIDR `0.0.0.0/0`, IP protocol TCP, destination port `80`
- the same again for port `443`

**Log in from PowerShell on your PC:**

```powershell
ssh -i C:\path\to\ssh-key.key ubuntu@SERVER_IP
```

(If Windows complains the key file is too open: right-click it → Properties → Security → Advanced → disable inheritance and leave only your own user.)

**Open the same ports on the server itself.** Oracle's Ubuntu image blocks them a second time:

```bash
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 80 -j ACCEPT
sudo iptables -I INPUT 6 -m state --state NEW -p tcp --dport 443 -j ACCEPT
sudo netfilter-persistent save
```

Don't turn on `ufw` on Oracle; it fights with these rules.

## 3. A free web address (DuckDNS)

HTTPS needs a name, not just an IP.

1. Go to duckdns.org and sign in (GitHub or Google).
2. Add a subdomain, e.g. `cristy-synop` → your address is `YOURNAME.duckdns.org`.
3. Put `SERVER_IP` in the *current ip* box → **update ip**.

## 4. Install the software

Still in the SSH window:

```bash
sudo apt update && sudo apt upgrade -y

# PHP 8.5. Synop's packages need PHP 8.4.1 or newer; Ubuntu's own PHP is 8.3.
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y nginx mysql-server git unzip \
  php8.5-fpm php8.5-cli php8.5-mysql php8.5-mbstring php8.5-xml php8.5-curl \
  php8.5-zip php8.5-bcmath php8.5-intl php8.5-gd php8.5-sqlite3

# Composer (PHP's package manager)
curl -sS https://getcomposer.org/installer -o composer-setup.php
sudo php composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm composer-setup.php

# Node.js 24 (builds the CSS and JavaScript)
curl -fsSL https://deb.nodesource.com/setup_24.x | sudo -E bash -
sudo apt install -y nodejs

php -v && composer --version && node -v
```

`php -v` must say **8.5**.

**Let PHP run as your `ubuntu` user.** On a one-person server this saves a lot of file-permission trouble: you, the website, the scheduler and the queue are then the same user.

```bash
sudo sed -i 's/^user = www-data/user = ubuntu/; s/^group = www-data/group = ubuntu/' /etc/php/8.5/fpm/pool.d/www.conf
# Ingredient-label photos can be up to 5 MB.
echo -e "upload_max_filesize = 8M\npost_max_size = 10M" | sudo tee /etc/php/8.5/fpm/conf.d/99-synop.ini
sudo systemctl restart php8.5-fpm
```

## 5. The database

```bash
sudo mysql
```

Then, inside MySQL (choose your own strong password and keep it for step 6):

```sql
CREATE DATABASE synop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'synop'@'localhost' IDENTIFIED BY 'CHOOSE-A-LONG-PASSWORD';
GRANT ALL PRIVILEGES ON synop.* TO 'synop'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

## 6. Get Synop onto the server

The GitHub repository is **public**, so cloning needs no login. (Anyone can read the code, but never secrets: `.env` is not in git.)

```bash
sudo mkdir -p /var/www && sudo chown ubuntu:ubuntu /var/www
cd /var/www
git clone https://github.com/Cristy16/synop.git
cd synop
cp .env.example .env
nano .env
```

In `nano`, set these lines (arrow keys to move; **Ctrl+O, Enter** saves; **Ctrl+X** exits):

```dotenv
APP_NAME=Synop
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOURNAME.duckdns.org

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=synop
DB_USERNAME=synop
DB_PASSWORD=CHOOSE-A-LONG-PASSWORD

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database

GEMINI_API_KEY=   # copy from your PC's .env (optional: without it the rules answer)
VAPID_SUBJECT=mailto:you@example.com
```

**Email** (sign-up verification and password resets): use a mail service's SMTP settings, e.g. Brevo or Resend, which have free tiers (check their current limits). Fill `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`. Without email you can still verify your own account by hand (end of step 9).

Then install and build:

```bash
composer install --no-dev --optimize-autoloader
php artisan key:generate
php artisan webpush:vapid          # new push keys for this server
npm ci && npm run build
php artisan migrate --force
php artisan optimize
```

If `npm run build` fails on the Arm server, build on your PC instead (`npm run build` in the project) and copy the result up from PowerShell:

```powershell
scp -i C:\path\to\ssh-key.key -r public\build ubuntu@SERVER_IP:/var/www/synop/public/
```

> **Learning note — `php artisan optimize`:** saves the config, routes and views into fast cache files. After changing `.env` on the server, run it again, or the old settings stay in use.

## 7. The web server (nginx)

```bash
sudo nano /etc/nginx/sites-available/synop
```

Paste this, with your DuckDNS name:

```nginx
server {
    listen 80;
    listen [::]:80;
    server_name YOURNAME.duckdns.org;
    root /var/www/synop/public;

    index index.php;
    charset utf-8;
    client_max_body_size 10M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.5-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

Turn it on:

```bash
sudo ln -s /etc/nginx/sites-available/synop /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

Visit `http://YOURNAME.duckdns.org`: you should see Synop's welcome page (no padlock yet).

## 8. HTTPS (Let's Encrypt)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d YOURNAME.duckdns.org --redirect -m you@example.com --agree-tos
```

Now `https://YOURNAME.duckdns.org` has a padlock. The certificate renews itself.

## 9. Scheduler and queue worker

**Scheduler** (morning summary every 5 minutes, care reminders every minute):

```bash
crontab -e
```

Pick `nano` if asked, and add this line at the bottom:

```
* * * * * cd /var/www/synop && php artisan schedule:run >> /dev/null 2>&1
```

**Queue worker**, kept running by the system:

```bash
sudo nano /etc/systemd/system/synop-queue.service
```

```ini
[Unit]
Description=Synop queue worker
After=network.target mysql.service

[Service]
User=ubuntu
Group=ubuntu
WorkingDirectory=/var/www/synop
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now synop-queue
systemctl status synop-queue --no-pager
```

**No email set up?** Register in the app, then mark your own email as verified:

```bash
cd /var/www/synop
php artisan tinker --execute="App\Models\User::where('email', 'you@example.com')->update(['email_verified_at' => now()]);"
```

## 10. On your phone

1. Open `https://YOURNAME.duckdns.org` in Chrome (Android) or Safari (iPhone).
2. Register / log in.
3. Install it: Android → *Install app*; iPhone → Share → *Add to Home Screen*.
4. Settings → Notifications → turn on for this device → *Send a test*.
5. Settings → Vault → set up your master password (the vault and its recovery code are new on this server; nothing is copied from your PC).

## 11. Backups (do this)

A daily copy of the database, keeping the last 14 days:

```bash
mkdir -p ~/backups
printf "[client]\nuser=synop\npassword=CHOOSE-A-LONG-PASSWORD\n" > ~/.my.cnf && chmod 600 ~/.my.cnf
crontab -e
```

Add:

```
30 3 * * * mysqldump --single-transaction synop | gzip > ~/backups/synop-$(date +\%F).sql.gz && find ~/backups -name '*.sql.gz' -mtime +14 -delete
```

Now and then, copy one to your PC (PowerShell):

```powershell
scp -i C:\path\to\ssh-key.key "ubuntu@SERVER_IP:~/backups/*.sql.gz" C:\Users\user\Documents\synop-backups\
```

Saved passwords and a locked journal are scrambled inside the backup too; they still need your master password.

## 12. Updating after new work

After you merge new work into `main` and push it to GitHub:

```bash
cd /var/www/synop
php artisan down
git pull origin main
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan optimize
php artisan queue:restart
php artisan up
```

## 13. Before others sign up

- Anyone who finds the address can create an account. Each account's data stays private, but if Synop is only for you, ask Claude to add a "close sign-ups" switch first.
- Keep `APP_DEBUG=false` on the server. With it on, an error page shows code and settings to whoever caused it.
- If the server's IP ever changes, update it on DuckDNS (step 3).

## If something goes wrong

| Problem | Look at |
|---|---|
| "502 Bad Gateway" | `sudo systemctl status php8.5-fpm` |
| Blank page / "Server Error" | `tail -n 50 /var/www/synop/storage/logs/laravel.log` |
| Changed `.env` but nothing changed | `php artisan optimize` |
| Site doesn't load at all | Oracle ingress rules and the `iptables` lines (step 2), DuckDNS IP (step 3) |
| No morning summary / reminders | `crontab -l` shows the scheduler line; `php artisan schedule:list` |
| Jobs stuck | `systemctl status synop-queue`; `sudo journalctl -u synop-queue -n 50` |
| Unstyled pages | `npm run build` (or the `scp public\build` fallback in step 6) |
