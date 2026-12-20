# 🚀 DigitalOcean Deployment Guide: Corner Flag Arena

This guide provides step-by-step instructions to deploy the **Corner Flag Arena** web application and MySQL database to a DigitalOcean Droplet (Ubuntu VPS) and connect it to your GitHub CI/CD pipeline.

---

## 💻 Step 1: Create a DigitalOcean Droplet

1. Log in to your **DigitalOcean Control Panel**.
2. Click **Create** (top right) -> **Droplets**.
3. Configure the Droplet:
   * **Region**: Choose a region closest to your audience.
   * **OS**: Select **Ubuntu** (Latest LTS version, e.g., 22.04 or 24.04).
   * **Size**: The Basic plan ($4 - $6/month) is more than enough for this application.
   * **Authentication**: Select **SSH Keys** (strongly recommended) or set a secure root password.
4. Click **Create Droplet**. Once created, copy your Droplet's **IP Address**.

---

## 🛠️ Step 2: Install Apache, PHP, and MySQL

SSH into your Droplet using your terminal (replace `your_droplet_ip` with your actual Droplet IP address):
```bash
ssh root@your_droplet_ip
```

Once logged in, install the server stack by running:
```bash
# Update package lists
sudo apt update && sudo apt upgrade -y

# Install Apache web server
sudo apt install apache2 -y

# Install PHP and essential extensions
sudo apt install php libapache2-mod-php php-mysql php-gd php-curl php-xml php-mbstring -y

# Install MySQL Server
sudo apt install mysql-server -y
```

Verify that Apache and PHP are running by visiting your Droplet IP address in a web browser: `http://your_droplet_ip`. You should see the Ubuntu Apache default page.

---

## 🗄️ Step 3: Configure the Database

Run the MySQL security script and set up your database:
```bash
# Run security configuration
sudo mysql_secure_installation
```
*(Choose configuration values that secure your database installation and set a secure root password)*

Log into MySQL to create the database and user:
```bash
sudo mysql -u root -p
```

Run the following SQL commands to create the database and a dedicated application user:
```sql
CREATE DATABASE corner_flag_arena CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

CREATE USER 'arena_user'@'localhost' IDENTIFIED BY 'YOUR_SECURE_PASSWORD';
GRANT ALL PRIVILEGES ON corner_flag_arena.* TO 'arena_user'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

Now import your database structure using the `schema.sql` file:
```bash
# Run this on your Droplet once you copy or upload schema.sql to the server:
mysql -u arena_user -p corner_flag_arena < schema.sql
```

---

## 🔒 Step 4: Configure Web Server & Permissions

Configure Apache to point to your deployment directory.

1. Create directory for application:
   ```bash
   sudo mkdir -p /var/www/html/corner-flag-arena
   ```

2. Assign ownership of the web root to your deployment user (or root) and set write permissions for the Apache web server user (`www-data`) on the upload directories:
   ```bash
   sudo chown -R $USER:www-data /var/www/html/corner-flag-arena
   sudo chmod -R 755 /var/www/html/corner-flag-arena

   # Create the uploads directory and allow Apache to write to it
   sudo mkdir -p /var/www/html/corner-flag-arena/uploads
   sudo chown -R www-data:www-data /var/www/html/corner-flag-arena/uploads
   sudo chmod -R 775 /var/www/html/corner-flag-arena/uploads
   ```

3. Enable Apache `.htaccess` overrides by editing the configuration file:
   ```bash
   sudo nano /etc/apache2/apache2.conf
   ```
   Scroll down to find the `<Directory /var/www/>` block and change `AllowOverride None` to:
   ```apache
   AllowOverride All
   ```
   Save and close the file (Ctrl+O, Enter, Ctrl+X).

4. Enable the rewrite module and restart Apache:
   ```bash
   sudo a2enmod rewrite
   sudo systemctl restart apache2
   ```

---

## 🚀 Step 5: Configure Environment Variables

Since we hardened database access, configure your secure database credentials using server environment variables. Add them to the bottom of the system-wide environment configuration:
```bash
sudo nano /etc/environment
```

Add these lines (updating them to match your setup):
```text
DB_HOST="127.0.0.1"
DB_NAME="corner_flag_arena"
DB_USER="arena_user"
DB_PASS="YOUR_SECURE_PASSWORD"
```
Save the file and run `source /etc/environment` to load them. Restart Apache so it picks up the changes: `sudo systemctl restart apache2`.

---

## 🔄 Step 6: Connect Git & GitHub Actions CI/CD

To automate deployment on Git push, create a deployment user or allow GitHub access to your server via SSH keys.

1. **Generate SSH keys** on your local machine:
   ```bash
   ssh-keygen -t rsa -b 4096 -C "github-actions"
   ```
2. Copy the contents of the **public key** (`id_rsa.pub`) and add it to the server's authorized keys list:
   ```bash
   nano ~/.ssh/authorized_keys
   ```
3. Copy the contents of the **private key** (`id_rsa`).
4. Go to your GitHub Repository -> **Settings** -> **Secrets and variables** -> **Actions**.
5. Add the following secrets:
   * `SERVER_SSH_KEY`: Paste the raw private key contents.
   * `SERVER_HOST`: Paste your Droplet's IP address.
   * `SERVER_USER`: Set to `root` (or your custom deployment user).
   * `SERVER_TARGET_PATH`: `/var/www/html/corner-flag-arena`

Whenever you run `git push origin main`, your GitHub repository will run automated syntax linting checks and instantly deploy your secure web application to your live DigitalOcean Droplet!
