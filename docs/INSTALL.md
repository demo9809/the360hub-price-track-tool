# Installing The360Hub Price Intelligence on your own server

This guide is written for someone who is comfortable pasting commands into a server terminal, but is not a programmer. The simplest route is **Option A (Docker)**. It takes about 10 minutes.

> **Using Hostinger shared hosting (no terminal)?** Follow [INSTALL-HOSTINGER.md](INSTALL-HOSTINGER.md) instead.

## What you need

- A Linux server you control. Ubuntu 22.04 or 24.04 is recommended. 2 GB of memory and 10 GB of free disk is enough.
- A user on that server that can run `sudo`.
- Optional but recommended: a web address such as `prices.the360hub.com` pointed at the server, so the login is protected by https.

You do **not** need to install PHP, MySQL or anything else by hand. The installer sets all of that up inside Docker.

## Option A: install with Docker (recommended)

1. **Install Docker once** (skip if `docker --version` already works):

   ```
   curl -fsSL https://get.docker.com | sudo sh
   ```

2. **Upload the release file** `the360hub-price-intelligence-<version>.zip` to the server (for example with SFTP or `scp`) and unpack it:

   ```
   unzip the360hub-price-intelligence-*.zip
   cd the360hub-price-intelligence-*
   ```

   (If you received the `.tar.gz` instead: `tar -xzf the360hub-price-intelligence-*.tar.gz`.)

3. **Run the installer:**

   ```
   sudo ./install.sh
   ```

   It asks two things and suggests an answer for each: the web address of the tool, and your email (your login). It then builds everything, starts it, and prints a **one-time password**. Write it down.

   To skip the questions: `sudo ./install.sh --url http://SERVER-IP:8080 --email you@the360hub.com`

4. **Open the address it printed** and log in. Change the password from the menu at the top right.

That is the whole installation. The tool keeps running after you close the terminal and starts again by itself after a server restart.

### Use your own web address with https (recommended)

Point your domain (for example `prices.the360hub.com`) to the server, open ports 80 and 443 in the server firewall, then install with:

```
sudo ./install.sh --domain prices.the360hub.com --email you@the360hub.com
```

A free certificate is requested and renewed automatically. If you already installed without a domain, ask your web person to put the app behind your usual web server or a proxy, and set `APP_URL` in `.env` to the https address.

## After installing (first 10 minutes)

1. **Connect WooCommerce.** In WordPress: WooCommerce, Settings, Advanced, REST API, Add key. Give it a description such as "Price Intelligence" and permission **Read/Write**. Copy the Consumer key and Consumer secret. In the tool: **Settings, 1. WooCommerce connection**. Enter your store address (`https://the360hub.com`), the key and the secret, press **Save**, then **Test connection**.

   If you only want to look for now, choose **Read** access. Publishing prices needs Read/Write.

2. **Pick the products to track.** **Products, Add products.** Search your store and press **Track** on only the products you care about. The rest of your catalogue is never imported.

3. **Add competitor links.** Either open each product and paste the competitor page addresses, or use **Import links** to upload your Excel file (a copy of the current one is in `docs/reference/`). The column "SHARAF DG" is ignored because that site is not monitored.

4. **Add the supplier cost** on each product page. Recommendations need a recent cost (default: up to 7 days old).

5. **Check Settings, 2. Pricing rules.** The starting values (8% margin, AED 50 minimum profit, 2.5% payment fee, 5% VAT, undercut by AED 5) are only examples. Change them to your real numbers. The tool will not recommend a price below your minimum.

6. **Add your team** under **Users** (Administrator, Pricing manager, Viewer). Viewers cannot see supplier costs.

Nothing is sent to WooCommerce until a person presses **Approve and publish** on a product.

## Keeping it safe

- **Backups.** Run `./backup.sh` any time. It saves the database and the `.env` file into the `backups` folder (newest 14 kept). To do this every night at 2 am:

  ```
  crontab -e
  0 2 * * * cd /home/YOURUSER/the360hub-price-intelligence-1.0.0 && ./backup.sh >> backups/backup.log 2>&1
  ```

  Also copy the `backups` folder to another computer or storage now and then. The `.env` file matters: it holds the key that protects your saved WooCommerce keys. Without it a database backup cannot be fully restored.
- **Restore.** `./restore.sh backups/db-<date>.sql.gz` (it asks you to type YES first).
- **Emergency stop.** Settings, 4. Publishing safety, tick **Emergency stop**. Every price update is blocked until you untick it.
- **Server firewall.** Allow only SSH (22) and web (80 and 443, or 8080 if you did not use a domain).

## Updating to a newer version

1. Unpack the new release **over the same folder** (your `.env` and your data are not in the release, so they are kept):

   ```
   unzip -o the360hub-price-intelligence-NEW.zip -d /tmp/new
   cp -a /tmp/new/the360hub-price-intelligence-NEW/. .
   ```

2. Run `sudo ./update.sh`. It makes a backup first, rebuilds, applies database changes and checks that the app is healthy.

## Everyday commands

Run these inside the folder:

| What | Command |
|---|---|
| Is it running? | `docker compose ps` |
| See messages | `docker compose logs --tail 100 app` |
| Restart | `docker compose restart app` |
| Stop | `docker compose down` (your data stays) |
| Start again | `docker compose up -d` |
| Add another administrator | `docker compose exec app php artisan app:create-admin NAME@EXAMPLE.COM --name="Name" --password="a-long-password"` |
| Check competitor prices right now | `docker compose exec app php artisan monitoring:dispatch-due` |

## Option B: install without Docker (Ubuntu)

Only if you cannot use Docker. You need PHP 8.3 or newer (extensions: mbstring, xml, zip, curl, mysql), MySQL 8 or MariaDB, and nginx. The release file already contains the PHP libraries, so Composer is not needed.

```
sudo apt install nginx mysql-server php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-zip php8.3-curl unzip
sudo mysql -e "CREATE DATABASE priceintel CHARACTER SET utf8mb4; CREATE USER 'priceintel'@'localhost' IDENTIFIED BY 'CHOOSE-A-PASSWORD'; GRANT ALL ON priceintel.* TO 'priceintel'@'localhost';"
sudo mkdir -p /var/www/priceintel && sudo unzip the360hub-price-intelligence-*.zip -d /tmp/pi && sudo cp -a /tmp/pi/*/. /var/www/priceintel/
cd /var/www/priceintel
sudo cp .env.production.example .env
```

Edit `.env`: set `APP_URL`, `DB_HOST=127.0.0.1`, `DB_PASSWORD` (the one you chose above), and `LOG_CHANNEL=single`. Then:

```
sudo php artisan key:generate --force
sudo php artisan migrate --force --seed
sudo php artisan app:create-admin you@the360hub.com --name="Your Name" --password="a-long-password"
sudo php artisan config:cache && sudo php artisan route:cache && sudo php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache
```

nginx site (`/etc/nginx/sites-available/priceintel`, then enable it and reload nginx):

```
server {
    listen 80;
    server_name prices.the360hub.com;
    root /var/www/priceintel/public;
    index index.php;
    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ \.php$ { include snippets/fastcgi-php.conf; fastcgi_pass unix:/run/php/php8.3-fpm.sock; }
    location ~ /\.(?!well-known) { deny all; }
}
```

Two background jobs must run. Add the scheduler to cron (`sudo crontab -u www-data -e`):

```
* * * * * cd /var/www/priceintel && php artisan schedule:run >> /dev/null 2>&1
```

and keep the worker alive with Supervisor (`/etc/supervisor/conf.d/priceintel.conf`):

```
[program:priceintel-queue]
command=php /var/www/priceintel/artisan queue:work --sleep=3 --tries=1 --max-time=3600 --timeout=120
user=www-data
autostart=true
autorestart=true
stopwaitsecs=130
```

then `sudo supervisorctl reread && sudo supervisorctl update`. Use Certbot for https.

## Troubleshooting

| Problem | What to do |
|---|---|
| Installer says Docker is not running | `sudo systemctl start docker`, then run the installer again with `sudo` |
| The page does not open | Check the firewall allows the port, and `docker compose ps` shows `healthy` |
| "Could not reach the store" when testing WooCommerce | The server must be able to open your store address. Check the address and that the site is online |
| "WooCommerce refused the API keys" | The key was copied wrongly or has Read access only. Create a new Read/Write key |
| Competitor shows "blocked" | The site asked us to stop (a bot check). The tool pauses that competitor for 6 hours and does not try to get around it. Use **more, then Enter price by hand** on that competitor link |
| Forgot the password | `docker compose exec app php artisan app:create-admin your@email --name="Name" --password="new-long-password"` resets it for an existing email |
