# Deploying moodle_thsti to an Ubuntu server

Moodle 5.0.6+, theme `lambda2`. Same stack as `moodle_mbadmsc`: Ubuntu + Apache (mod_php) + MariaDB + PHP.
Replace the placeholders everywhere:

| Placeholder | Meaning |
|---|---|
| `SERVER_IP` | public IP of the server |
| `KEY.pem` | your SSH private key for the server |
| `DB_PASSWORD` | a strong password you choose for the Moodle DB user |
| `DOMAIN` | the domain (if any), e.g. `lms.example.in` |

No secret is stored in this repo. `config.php` is gitignored and is written by hand on the server (step 6).

## Access: THSTI server is behind an OpenVPN gateway

The THSTI server (`10.20.143.73`) is on a private network. You can reach it only after connecting to their OpenVPN Access Server.

1. Install **OpenVPN Connect** from https://openvpn.net/client/.
2. In OpenVPN Connect, choose **Import Profile → File** and select the `.ovpn` file THSTI gave you. Enter the VPN username and password, then click **Connect**.
3. Check that the server is reachable (PowerShell):
   ```powershell
   Test-NetConnection 10.20.143.73 -Port 22
   ```
4. SSH in with the **server** login THSTI gives you. This is separate from the VPN login.
   ```powershell
   ssh SERVER_USER@10.20.143.73          # or: ssh -i KEY.pem SERVER_USER@10.20.143.73
   ```
In the steps below, `SERVER_IP` = `10.20.143.73` for SSH/scp. Keep the VPN connected the whole time.

**Never commit the `.ovpn` file.** It contains a private key.

**Ask THSTI IT before starting:**
- **SSH login:** the username, and whether it uses a key or a password. Does it have `sudo`?
- **OS:** is it Ubuntu, and which version?
- **Outbound internet:** can the server reach `github.com` and `apt` mirrors? If not, use step 3B instead of 3.
- **Public URL:** what URL will learners use (e.g. `https://lms.thsti.res.in`)? `10.20.143.73` is private, so the public must reach the site through THSTI's firewall, NAT or load balancer. `$CFG->wwwroot` must be **that public URL**, not `10.20.143.73`.
- **HTTPS:** who handles it? If their load balancer or firewall terminates SSL, skip certbot (step 9) and add `$CFG->sslproxy = true;` to `config.php`.

---

## 0. On your PC: export the local database and files

Your courses, users and settings live in the DB plus `C:\xampp\moodledata_thsti`, not in git. Run this in PowerShell:

```powershell
cd C:\xampp\htdocs\moodle_thsti
php admin\cli\maintenance.php --enable
C:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --default-character-set=utf8mb4 moodle_thsti > $env:USERPROFILE\Desktop\moodle_thsti.sql
tar -czf $env:USERPROFILE\Desktop\moodledata_thsti.tar.gz -C C:\xampp moodledata_thsti/filedir moodledata_thsti/lang
php admin\cli\maintenance.php --disable
```

(If your local MySQL root has a password, add `-p`.) Only `filedir` and `lang` are needed; caches are rebuilt.

Upload both files to the server:

```powershell
scp -i KEY.pem $env:USERPROFILE\Desktop\moodle_thsti.sql $env:USERPROFILE\Desktop\moodledata_thsti.tar.gz ubuntu@SERVER_IP:/tmp/
```

## 1. SSH in and install the stack

```bash
ssh -i KEY.pem ubuntu@SERVER_IP
sudo apt update && sudo apt -y upgrade
sudo apt -y install apache2 mariadb-server git unzip \
  php libapache2-mod-php php-mysql php-xml php-mbstring php-curl php-zip \
  php-gd php-intl php-soap php-bcmath php-readline php-opcache
php -v
```

Moodle 5.0 officially supports PHP 8.2 to 8.4. `moodle_mbadmsc` runs on PHP 8.5 without issues.

PHP tuning (adjust the version in the path to match `php -v`):

```bash
PHPV=$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
for f in /etc/php/$PHPV/apache2/php.ini /etc/php/$PHPV/cli/php.ini; do
  sudo sed -i 's/^;\?max_input_vars.*/max_input_vars = 5000/; s/^upload_max_filesize.*/upload_max_filesize = 512M/; s/^post_max_size.*/post_max_size = 512M/; s/^memory_limit.*/memory_limit = 512M/; s/^max_execution_time.*/max_execution_time = 300/' $f
done
sudo a2enmod rewrite
```

## 2. Database

```bash
sudo mysql <<'SQL'
CREATE DATABASE moodle_thsti DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'moodle_thsti'@'localhost' IDENTIFIED BY 'DB_PASSWORD';
GRANT ALL PRIVILEGES ON moodle_thsti.* TO 'moodle_thsti'@'localhost';
FLUSH PRIVILEGES;
SQL
sudo mysql moodle_thsti < /tmp/moodle_thsti.sql
```

## 3. Get the code from GitHub (private repo, deploy key)

```bash
ssh-keygen -t ed25519 -f ~/.ssh/thsti_deploy -N "" -C "thsti-server"
cat ~/.ssh/thsti_deploy.pub
```

Copy the printed key. On GitHub, open **32Mins-Digital-Consultancy-Service/moodle_thsti → Settings → Deploy keys → Add deploy key**, paste it, leave write access unchecked, and save. Then run:

```bash
sudo mkdir -p /var/www/moodle_thsti && sudo chown ubuntu:www-data /var/www/moodle_thsti
GIT_SSH_COMMAND="ssh -i ~/.ssh/thsti_deploy -o StrictHostKeyChecking=accept-new" \
  git clone git@github.com:32Mins-Digital-Consultancy-Service/moodle_thsti.git /var/www/moodle_thsti
git -C /var/www/moodle_thsti config core.sshCommand "ssh -i ~/.ssh/thsti_deploy"
```

### 3B. No GitHub access from the server: copy the code over the VPN

On your PC (VPN connected), run:

```powershell
cd C:\xampp\htdocs\moodle_thsti
git archive --format=tar.gz -o $env:USERPROFILE\Desktop\moodle_thsti_code.tar.gz HEAD
scp $env:USERPROFILE\Desktop\moodle_thsti_code.tar.gz SERVER_USER@10.20.143.73:/tmp/
```

Then on the server, run:

```bash
sudo mkdir -p /var/www/moodle_thsti && sudo tar -xzf /tmp/moodle_thsti_code.tar.gz -C /var/www/moodle_thsti
```

To update later, repeat the same commands and then run the upgrade/purge commands from step 8.

## 4. moodledata (outside the webroot)

```bash
sudo mkdir -p /var/moodledata_thsti
sudo tar -xzf /tmp/moodledata_thsti.tar.gz -C /var
# the archive contains moodledata_thsti/filedir and moodledata_thsti/lang
sudo chown -R www-data:www-data /var/moodledata_thsti
sudo chmod -R 0777 /var/moodledata_thsti
```

## 5. Permissions

```bash
sudo usermod -aG www-data ubuntu
sudo chown -R ubuntu:www-data /var/www/moodle_thsti
sudo find /var/www/moodle_thsti -type d -exec chmod 2775 {} \;
sudo find /var/www/moodle_thsti -type f -exec chmod 0664 {} \;
```

## 6. config.php (created by hand, never committed)

```bash
cat > /var/www/moodle_thsti/config.php <<'PHP'
<?php
unset($CFG);
global $CFG;
$CFG = new stdClass();

$CFG->dbtype    = 'mariadb';
$CFG->dblibrary = 'native';
$CFG->dbhost    = 'localhost';
$CFG->dbname    = 'moodle_thsti';
$CFG->dbuser    = 'moodle_thsti';
$CFG->dbpass    = 'DB_PASSWORD';
$CFG->prefix    = 'mdl_';
$CFG->dboptions = ['dbpersist' => 0, 'dbport' => '', 'dbsocket' => '', 'dbcollation' => 'utf8mb4_unicode_ci'];

$CFG->wwwroot   = 'http://SERVER_IP';      // change to https://DOMAIN after step 9
$CFG->dataroot  = '/var/moodledata_thsti';
$CFG->admin     = 'admin';

// Required on this kind of EC2 kernel: www-data cannot create setgid dirs (02777 fails)
$CFG->directorypermissions = 0777;

require_once(__DIR__ . '/lib/setup.php');
PHP
chmod 640 /var/www/moodle_thsti/config.php
```

## 7. Apache virtual host

```bash
sudo tee /etc/apache2/sites-available/thsti.conf >/dev/null <<'CONF'
<VirtualHost *:80>
    ServerName SERVER_IP
    DocumentRoot /var/www/moodle_thsti
    <Directory /var/www/moodle_thsti>
        Options FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    ErrorLog ${APACHE_LOG_DIR}/thsti_error.log
    CustomLog ${APACHE_LOG_DIR}/thsti_access.log combined
</VirtualHost>
CONF
sudo a2dissite 000-default.conf
sudo a2ensite thsti.conf
sudo apache2ctl configtest && sudo systemctl reload apache2
```

## 8. Fix URLs, upgrade, cron

The DB still points at `http://localhost/moodle_thsti`. Rewrite those links to the new URL, then run the upgrade and purge the caches:

```bash
cd /var/www/moodle_thsti
sudo -u www-data php admin/tool/replace/cli/replace.php \
  --search='http://localhost/moodle_thsti' --replace='http://SERVER_IP' --non-interactive
sudo -u www-data php admin/cli/upgrade.php --non-interactive
sudo -u www-data php admin/cli/purge_caches.php
sudo -u www-data php admin/cli/maintenance.php --disable

# Moodle cron, every minute
echo '* * * * * www-data /usr/bin/php /var/www/moodle_thsti/admin/cli/cron.php >/dev/null 2>&1' \
  | sudo tee /etc/cron.d/moodle_thsti
```

AWS security group: allow inbound **22** (your IP only), **80** and **443** (0.0.0.0/0).

Open `http://SERVER_IP` and log in with the **same admin account you use locally**, because the DB was copied.

## 9. (Optional) Domain + free HTTPS

1. At the DNS provider, add an `A` record `@` → `SERVER_IP` and a `CNAME` record `www` → `@`.
2. In `thsti.conf`, set `ServerName DOMAIN` and add `ServerAlias www.DOMAIN`, then run `sudo systemctl reload apache2`.
3. Run these commands:

```bash
sudo apt -y install certbot python3-certbot-apache
sudo certbot --apache -d DOMAIN -d www.DOMAIN --redirect
sudo sed -i "s#^\$CFG->wwwroot.*#\$CFG->wwwroot   = 'https://DOMAIN';#" /var/www/moodle_thsti/config.php
cd /var/www/moodle_thsti
sudo -u www-data php admin/tool/replace/cli/replace.php --search='http://SERVER_IP' --replace='https://DOMAIN' --non-interactive
sudo -u www-data php admin/cli/purge_caches.php
```

---

## Day-to-day updates

On your PC, after editing in `C:\xampp\htdocs\moodle_thsti`:

```powershell
git add -A; git commit -m "describe change"; git push
```

On the server:

```bash
cd /var/www/moodle_thsti && git pull && sudo -u www-data php admin/cli/upgrade.php --non-interactive && sudo -u www-data php admin/cli/purge_caches.php
```

## Troubleshooting

- **500 "File store path does not exist and can not be created"**: confirm `directorypermissions = 0777` in `config.php`, then run `sudo rm -rf /var/moodledata_thsti/{cache,localcache,muc,temp,sessions}/* && sudo chown -R www-data:www-data /var/moodledata_thsti`.
- **Blank page or error**: check the log with `sudo tail -50 /var/log/apache2/thsti_error.log`.
- **Disk full** (the mbadmsc box is only 6.7 GB): check usage with `df -h`. If THSTI shares that server, resize the EBS volume first.
- Missing frontpage images go in `theme/lambda2/pix/assets/`: `investment-bg.jpg`, `newsletter-bg.jpg`, `about-video-thumb.jpg`, `course-1..3.jpg`.
