# Put the Lamma demo on an Ubuntu server

These steps are for one small Azure server with Ubuntu 24.04 LTS. It has the same PHP (8.3) and MariaDB (10.11) versions that Lamma was tested with. Do the steps in order, and only go on when the check works.

- Run the commands on the server, over SSH, unless a step says otherwise.
- This file has no passwords. The server makes them, or you type them.
- The server downloads the `main` branch from GitHub, so merge and push your work first.

## 1. Create the server in Azure

In the Azure portal, create a virtual machine:

| Setting | Value |
| --- | --- |
| Image | Ubuntu Server 24.04 LTS |
| Size | 2 GB of memory is enough |
| Sign-in | SSH public key, not a password |
| Public IP | Static |
| Network rules | Port 22 only from your own IP address. Ports 80 and 443 from anywhere |

Then add an `A` record for your domain that points to the public IP. Use one name only, with or without `www`, because the sign-in cookie belongs to one name.

Sign in to the server and save the domain name. Other steps use it, so run this line again if you open a new SSH window.

```bash
DOMAIN=lamma.example.com
```

**Check:** this prints the public IP of the server.

```bash
getent hosts "$DOMAIN"
```

## 2. Update Ubuntu and install the programs

Installs Apache, PHP, MariaDB, Git and the tools for the next steps.

```bash
sudo apt update && sudo apt -y upgrade
sudo apt -y install apache2 libapache2-mod-php php-mysql php-mbstring php-curl php-gd mariadb-server git ufw unattended-upgrades certbot python3-certbot-apache
sudo a2enmod headers
sudo systemctl restart apache2
```

**Check:** five names appear, and the last command prints `active` twice. Lamma uses `gd` and `exif` to remove the GPS location and other hidden details from uploaded photos.

```bash
php -m | grep -E '^(curl|exif|gd|mbstring|pdo_mysql)$'
systemctl is-active apache2 mariadb
```

## 3. Turn on the firewall

Closes every port except SSH and the website. Allow SSH first, or you lock yourself out.

```bash
sudo ufw allow OpenSSH
sudo ufw allow 'Apache Full'
sudo ufw --force enable
```

**Check:** the list has only `OpenSSH` and `Apache Full`, and MariaDB (port 3306) listens on `127.0.0.1` only.

```bash
sudo ufw status
sudo ss -tlnp | grep 3306
```

## 4. Turn on automatic security updates

Ubuntu installs security fixes every day and restarts at 04:00 server time when a fix needs it.

```bash
sudo tee /etc/apt/apt.conf.d/20auto-upgrades >/dev/null <<'CONF'
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
CONF
sudo tee /etc/apt/apt.conf.d/52lamma-reboot >/dev/null <<'CONF'
Unattended-Upgrade::Automatic-Reboot "true";
Unattended-Upgrade::Automatic-Reboot-Time "04:00";
CONF
```

**Check:** it prints `enabled`, and the test run ends without an error.

```bash
systemctl is-enabled unattended-upgrades
sudo unattended-upgrade --dry-run && echo OK
```

## 5. Download Lamma

Your own user owns the files, so Apache can read them but cannot change them. Apache can write in two places only: `uploads/`, and a private folder outside the website for photos that wait for approval.

```bash
sudo install -d -o "$USER" -g "$USER" /var/www/lamma
git clone https://github.com/abd-alrhmanfayyad/lamma.git /var/www/lamma
cd /var/www/lamma
sudo chown "$USER":www-data uploads
chmod 2775 uploads
sudo install -d -o www-data -g www-data -m 700 /var/lamma-private/property-edits
```

**Check:** the first command prints `uploads ok`, and the second one prints an error, because Apache must not write there.

```bash
sudo -u www-data test -w uploads && echo "uploads ok"
sudo -u www-data touch index.php
```

## 6. Create the database and its own user

The `lamma` user can only read and change rows in this one database. The password is random. It goes straight into the settings file and never appears on the screen.

```bash
cd /var/www/lamma
DB_PASS=$(openssl rand -hex 24)
sudo mariadb <<SQL
CREATE DATABASE lamma CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'lamma'@'localhost' IDENTIFIED BY '$DB_PASS';
GRANT SELECT, INSERT, UPDATE, DELETE ON lamma.* TO 'lamma'@'localhost';
SQL
cat > config/database.local.php <<PHP
<?php
return ['host' => 'localhost', 'port' => 3306, 'database' => 'lamma', 'username' => 'lamma', 'password' => '$DB_PASS'];
PHP
unset DB_PASS
sudo mariadb --default-character-set=utf8mb4 lamma < database/schema.sql
```

**Check:** it prints `database ok`.

```bash
php -r 'require "classes/Database.php"; (new Database())->connect(); echo "database ok\n";'
```

## 7. Set the address, demo mode and Stripe key

`site.local.php` holds the address Stripe sends guests back to. Demo mode locks the name, phone number and password of the shared demo accounts.

```bash
cd /var/www/lamma
cat > config/site.local.php <<PHP
<?php
return [
    'url' => 'https://$DOMAIN',
    'demo' => true,
    'esri_key' => '',
];
PHP
cp config/stripe.example.php config/stripe.local.php
nano config/stripe.local.php
```

In `nano`, paste your Stripe **test** key, then save with Ctrl+O, Enter, Ctrl+X. The [Stripe guide](stripe-sandbox.md) explains how to get one. The key stops after 7 days unless you claim the sandbox.

Then let only you and Apache read the settings.

```bash
sudo chown "$USER":www-data config/*.local.php
chmod 640 config/*.local.php
```

**Check:** three files, each starting with `-rw-r-----`, and `No syntax errors` for the site settings.

```bash
ls -l config/*.local.php
php -l config/site.local.php
```

### Optional: the satellite map

Hosts choose their place on a map, and every property page shows it. Without an Esri key, the demo shows only the street map, and everything works. For the satellite map, make a key that can only load map tiles:

1. Make a free account at [location.arcgis.com](https://location.arcgis.com), sign in and click **My portal**.
2. Click **Content > My content > New item > Developer credentials > API key credentials**, then **Next**.
3. Choose **Public application**, then **No item access**.
4. Under **Privileges**, choose only **Basemaps > Static basemap tiles**. The key can then load map tiles and nothing else.
5. Choose an expiration date, one year at most. In **Referrers**, write your address, such as `https://lamma.example.com`. Write only the domain, with `https://` and without a page name. This does not protect the key: a test showed that Esri still sends the satellite images to other sites.
6. Save, choose to generate the key, and copy it. Esri shows it only once.

Open the settings, paste the key between the quotes of `esri_key`, and save:

```bash
nano /var/www/lamma/config/site.local.php
```

The browser needs the key to load the map, so visitors can see it and use it on another site. Two things limit the harm:

- **One privilege.** The key can only load map tiles. It cannot open or change anything in your Esri account.
- **No payment.** Esri gives 2 million map tiles a month for free. Pay-as-you-go must stay off in your Esri account, so nobody can make you pay for more. If someone else uses up the free tiles, the satellite map can stop until the next month.

If you change the privileges or **Referrers** later, Esri cancels the key and you make a new one.

**Check:** the command prints `image/jpeg`. Then open your Esri account: the key has only the privilege **Static basemap tiles**, and pay-as-you-go is off.

```bash
cd /var/www/lamma
ESRI_KEY=$(php -r 'echo (require "config/site.local.php")["esri_key"];')
TILE="https://ibasemaps-api.arcgis.com/arcgis/rest/services/World_Imagery/MapServer/tile/10/416/614?token=$ESRI_KEY"
curl -s -o /dev/null -w '%{content_type}\n' -H "Referer: https://$DOMAIN/" "$TILE"
```

## 8. Set PHP

Errors go to the log and never to the page. It also allows six photos of 5 MB, because Ubuntu's own limit is 2 MB, and gives PHP enough memory to clean them. People stay signed in for two hours, longer than a Stripe payment page stays open.

```bash
sudo tee /etc/php/8.3/apache2/conf.d/99-lamma.ini >/dev/null <<'INI'
display_errors = Off
log_errors = On
expose_php = Off
upload_max_filesize = 5M
post_max_size = 32M
max_file_uploads = 10
memory_limit = 256M
session.gc_maxlifetime = 7200
session.use_strict_mode = 1
INI
sudo systemctl restart apache2
```

**Check:** `display_errors` is `Off` and `upload_max_filesize` is `5M`.

```bash
PHP_INI_SCAN_DIR=/etc/php/8.3/apache2/conf.d php -c /etc/php/8.3/apache2/php.ini -i | grep -E '^(display_errors|log_errors|upload_max_filesize) '
```

## 9. Add the website to Apache

`AllowOverride All` turns on the project's `.htaccess`, which hides the private folders. Ubuntu ignores that file without it. The `DirectoryMatch` part is a second lock on the same folders.

```bash
sudo tee /etc/apache2/sites-available/lamma.conf >/dev/null <<CONF
<VirtualHost *:80>
    ServerName $DOMAIN
    DocumentRoot /var/www/lamma

    <Directory /var/www/lamma>
        Options -Indexes
        AllowOverride All
        Require all granted
    </Directory>
    <DirectoryMatch "^/var/www/lamma/(\.git|config|database|tests|classes|includes|languages|docs)(/|$)">
        Require all denied
    </DirectoryMatch>
    # PHP never runs inside uploads, even if a script gets in there.
    <Directory /var/www/lamma/uploads>
        php_admin_flag engine off
    </Directory>

    # A little more than the largest photo form.
    LimitRequestBody 34603008
    Header always set X-Content-Type-Options "nosniff"
    Header always set X-Frame-Options "SAMEORIGIN"
    # Only for the demo. It covers the photos too.
    Header set X-Robots-Tag "noindex, nofollow"

    ErrorLog \${APACHE_LOG_DIR}/lamma-error.log
    CustomLog \${APACHE_LOG_DIR}/lamma-access.log combined
</VirtualHost>
CONF
sudo a2ensite lamma
sudo apache2ctl configtest && sudo systemctl reload apache2
```

Leave Ubuntu's default site on. It answers people who open `http://` with the bare IP address, so Lamma never opens there without HTTPS.

**Check:** `Syntax OK` above, and `200` here.

```bash
curl -s -o /dev/null -w '%{http_code}\n' "http://$DOMAIN/"
```

## 10. Turn on HTTPS

Gets a free certificate, sends every visitor to HTTPS, and renews by itself. Certbot asks for your email address and whether you accept the terms.

```bash
sudo certbot --apache -d "$DOMAIN" --redirect
```

**Check:** the first command shows `301` and an `https://` address. The second one shows a cookie with `secure`, and the `X-Robots-Tag` line. The last one ends with `all simulated renewals succeeded`.

```bash
curl -sI "http://$DOMAIN/" | grep -iE '^(HTTP|Location)'
curl -sI "https://$DOMAIN/" | grep -iE '^(HTTP|Set-Cookie|X-Robots-Tag)'
sudo certbot renew --dry-run
```

## 11. Check what visitors cannot open

**Private files.** Every line must start with `403` or `404`. If one starts with `200`, close the website with `sudo a2dissite lamma lamma-le-ssl && sudo systemctl reload apache2` and look at step 9 again.

```bash
for path in config/site.example.php database/schema.sql tests/run.php classes/Database.php includes/helpers.php languages/en.php docs/deploy-ubuntu.md .git/HEAD .git/config .gitignore README.md uploads/ assets/; do
    curl -s -o /dev/null -w "%{http_code}  $path\n" "https://$DOMAIN/$path"
done
```

**Errors.** Stop the database for a moment to cause a real error. The page must be empty (`500` and `0`), and the reason must be in the log.

```bash
sudo systemctl stop mariadb
curl -s -o /dev/null -w '%{http_code} %{size_download}\n' "https://$DOMAIN/"
sudo systemctl start mariadb
sudo tail -n 5 /var/log/apache2/lamma-error.log
```

## 12. Load the demo data

The [demo seeder](../database/seeders/README.md) adds 24 listings with 96 photos, 5 hosts, 20 guests, 54 stays (41 completed), 35 ratings and 35 favorites. All names are invented. Every account gets a new random password.

It runs with `sudo`, because MariaDB knows the server's `root` user without a password. The first command adds the small table that lets the seeder remove its own bookings later.

```bash
cd /var/www/lamma
sudo mariadb --default-character-set=utf8mb4 lamma < database/seeders/reservation-cleanup.sql
sudo php database/seeders/seed.php --preview --database lamma --host localhost --user root --state-dir /root/lamma-demo
```

**Check:** the preview says `25 accounts (5 hosts, 20 guests), 24 listings, 96 photos, 54 stays, 35 ratings and 35 favorites.` and `No manifest at this location`. Then load the data:

```bash
sudo php database/seeders/seed.php --apply --database lamma --host localhost --user root --state-dir /root/lamma-demo
```

**Check:** it says `Demo applied`, the status says `(ready): present`, and the home page shows the listings.

```bash
sudo php database/seeders/seed.php --status --database lamma --host localhost --user root --state-dir /root/lamma-demo
```

**The accounts file** is `/root/lamma-demo/accounts.json`. It is outside the website folder, and only `root` can read it. It holds the email and password of each demo account, `host01` to `host05` and `guest01` to `guest20`.

```bash
sudo ls -l /root/lamma-demo/accounts.json
sudo less /root/lamma-demo/accounts.json
```

**Check:** the first command starts with `-rw-------`. Press `q` to leave `less`.

You can share the guest and host accounts. While demo mode is on, nobody can change their name, phone number or password, so no visitor can lock the others out. Everything else works, and people who share an account see the same bookings. Never write real personal details in these accounts.

To remove the demo data, run the seeder with `--remove` in place of `--apply`. It stops if visitors already used the demo listings. In that case, go back to a backup (step 15).

## 13. Create one admin

The seeder makes no admin. Type a new password. It does not appear on the screen. Run this line alone:

```bash
read -rsp 'New admin password: ' ADMIN_PASS; echo
```

The next command turns it into a hash, which is the only form the database keeps.

```bash
cd /var/www/lamma
ADMIN_HASH=$(printf '%s' "$ADMIN_PASS" | php -r 'require "classes/accounts/Auth.php"; $p = stream_get_contents(STDIN); if (preg_match("/\A" . Auth::NEW_PASSWORD_PATTERN . "\z/", $p)) { echo password_hash($p, PASSWORD_DEFAULT); }')
unset ADMIN_PASS
echo "${#ADMIN_HASH}"
```

**Check:** it prints `60`. If it prints `0`, the password is not 8 to 72 English letters, digits or symbols, so start this step again.

Write your own email address in the first line, then run:

```bash
ADMIN_EMAIL=you@example.com
sudo mariadb lamma <<SQL
INSERT INTO users (name, email, password_hash, role) VALUES ('Admin', '$ADMIN_EMAIL', '$ADMIN_HASH', 'admin');
SQL
unset ADMIN_HASH
```

**Check:** one row with the role `admin`. Then sign in on the website and open the admin panel. Never share this account.

```bash
sudo mariadb lamma -e "SELECT id, email, role FROM users WHERE role = 'admin'"
```

## 14. Make a daily backup

Every night, this saves the database, the photos, the settings and the demo accounts, and keeps the last 7 days. Only `root` can read the folder.

```bash
sudo tee /etc/cron.daily/lamma-backup >/dev/null <<'SCRIPT'
#!/bin/bash
set -euo pipefail
umask 077
folder=/var/backups/lamma/$(date +%F-%H%M%S)
mkdir -p "$folder"
mariadb-dump --single-transaction --default-character-set=utf8mb4 lamma | gzip > "$folder/database.sql.gz"
tar -czf "$folder/files.tar.gz" --ignore-failed-read -C / var/www/lamma/uploads var/www/lamma/config var/lamma-private root/lamma-demo
find /var/backups/lamma -mindepth 1 -maxdepth 1 -type d -mtime +6 -exec rm -r {} +
SCRIPT
sudo chmod 755 /etc/cron.daily/lamma-backup
sudo /etc/cron.daily/lamma-backup
```

**Check:** Ubuntu lists the script for its daily run, and the backup has two files that are not empty.

```bash
run-parts --test /etc/cron.daily | grep lamma
sudo sh -c 'ls -lh /var/backups/lamma/*'
```

**Check that the backup really works.** Load the newest one into a separate database, count the listings, and delete that database.

```bash
LAST=$(sudo ls /var/backups/lamma | tail -n 1)
sudo mariadb -e "CREATE DATABASE lamma_check"
sudo zcat "/var/backups/lamma/$LAST/database.sql.gz" | sudo mariadb --default-character-set=utf8mb4 lamma_check
sudo mariadb -e "SELECT COUNT(*) FROM lamma_check.properties; DROP DATABASE lamma_check"
```

These backups are on the same server, so they are lost if the server is lost. Once a week, make a copy that your user can read:

```bash
LAST=$(sudo ls /var/backups/lamma | tail -n 1)
sudo tar -czf ~/lamma-backup.tar.gz -C /var/backups/lamma "$LAST"
sudo chown "$USER" ~/lamma-backup.tar.gz
chmod 600 ~/lamma-backup.tar.gz
```

Then download it. Run this on your own computer, with your user name and domain:

```powershell
scp YOUR-USER@lamma.example.com:lamma-backup.tar.gz .
```

Delete the copy on the server with `rm ~/lamma-backup.tar.gz`. The file holds passwords, so keep it private.

## 15. Update the site, and undo an update

**Update.** Make a backup, remember the current version, then look for database changes.

```bash
cd /var/www/lamma
sudo /etc/cron.daily/lamma-backup
git rev-parse HEAD > ~/lamma-previous
git fetch
git diff --stat HEAD origin/main -- database/schema.sql database/migrations
```

If the last command lists a file, the update also changes the database. Read the [migration guide](../database/migrations/README.md) and run every new script before you download the code. For example, for `user-blocking.sql`:

```bash
git show origin/main:database/migrations/user-blocking.sql | sudo mariadb --default-character-set=utf8mb4 lamma
```

Then download the new version.

```bash
git pull --ff-only
```

**Check:** the home page answers `200`, and the log has no new error. Then make one test booking.

```bash
curl -s -o /dev/null -w '%{http_code}\n' "https://$DOMAIN/"
sudo tail -n 5 /var/log/apache2/lamma-error.log
```

**Undo the code.** Goes back to the version from before the update. Your settings and photos stay, because Git does not manage them.

```bash
cd /var/www/lamma
git reset --hard "$(cat ~/lamma-previous)"
```

**Check:** the two lines are the same, and the home page answers `200` again.

```bash
git rev-parse HEAD; cat ~/lamma-previous
curl -s -o /dev/null -w '%{http_code}\n' "https://$DOMAIN/"
```

**Undo the data too.** Only if the update changed the database, or the demo data is damaged. Everything after the backup is lost. First list the backups:

```bash
sudo ls /var/backups/lamma
```

Write the name of the one you want in the first line:

```bash
BACKUP=2027-01-31-062500
sudo a2dissite lamma-le-ssl && sudo systemctl reload apache2
sudo test -s "/var/backups/lamma/$BACKUP/database.sql.gz" && sudo mariadb -e "DROP DATABASE lamma; CREATE DATABASE lamma CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
sudo zcat "/var/backups/lamma/$BACKUP/database.sql.gz" | sudo mariadb --default-character-set=utf8mb4 lamma
sudo tar -xzf "/var/backups/lamma/$BACKUP/files.tar.gz" -C /
sudo a2ensite lamma-le-ssl && sudo systemctl reload apache2
```

**Check:** the listings and their photos are back on the home page.

## When something goes wrong

| Problem | Where to look |
| --- | --- |
| An empty page | `sudo tail -n 20 /var/log/apache2/lamma-error.log` |
| "Too many attempts" at sign-in, sign-up or photos | One network can enter 10 wrong passwords in 15 minutes, open 20 accounts in an hour and send 60 photos in an hour. A class on one Wi-Fi counts as one network. Wait, or run `sudo systemctl restart apache2` to start the counts again. The numbers are in `classes/AttemptLimit.php` |
| The satellite map is empty | The Esri key is older than its expiration date, or the free tiles of this month are used up. Make a new key (step 7), wait for the next month, or empty `esri_key` to use the street map |
| Photos cannot be saved | `php -m` must list `gd` and `exif` (step 2). Photos with more than 25 million pixels are refused |
| Stripe refuses the key | The key is older than 7 days. Put a new one in `config/stripe.local.php` |
| The guest is signed out after paying | The address in `config/site.local.php` is not the one in the browser |
