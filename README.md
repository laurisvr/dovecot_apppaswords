# Dovecot App Passwords for Roundcube

Manage Dovecot application-specific passwords directly from Roundcube webmail.

![Screenshot](screenshot.png)

## What This Plugin Does

This plugin adds an "App Passwords" section to Roundcube's settings, allowing users to:

- Create unique passwords for email clients (Thunderbird, iOS Mail, Outlook, etc.)
- List and manage existing app passwords
- Revoke access for specific applications without changing their main password

App passwords are particularly useful when:
- Two-factor authentication is enabled and apps don't support it
- You want to limit exposure if a device is lost or compromised
- You want to track which applications have access to an account

## Important: This Is Not a Turnkey Solution

**This plugin only provides the Roundcube interface.** It writes passwords to a database—nothing more.

You are responsible for:

1. **Creating the database table** where passwords are stored
2. **Configuring Dovecot** to actually check these passwords during authentication
3. **Ensuring the password hash format** matches between this plugin and Dovecot
4. **Testing the complete authentication flow** before relying on it

If you're not comfortable editing Dovecot's authentication configuration, this plugin is probably not for you. Consider using a pre-integrated solution or consulting your mail server documentation first.

### Architecture Overview

```
┌─────────────┐      ┌──────────────┐      ┌─────────────────┐
│  Roundcube  │      │   Database   │      │     Dovecot     │
│   Plugin    │────▶│ app_passwords│◀────│  (reads during  │
│ (writes)    │      │    table     │      │  authentication)│
└─────────────┘      └──────────────┘      └─────────────────┘
```

The plugin and Dovecot never communicate directly. They both interact with the same database table, so the schema and hash format must be compatible with both.

## Requirements

- Roundcube 1.6 or later
- Dovecot mail server with SQL-based authentication
- PHP 7.4 or later
- Database: MySQL/MariaDB, PostgreSQL, or SQLite
- Shell access to your server
- Basic understanding of Dovecot's authentication configuration

## Installation

### Step 1: Download the Plugin

```bash
cd /path/to/roundcube/plugins
git clone https://github.com/yourusername/dovecot_apppasswords.git
```

### Step 2: Create the Database Table

Choose the schema that matches your mail server's user storage pattern.

#### Option A: Separate username and domain columns

Use this if your Dovecot setup stores users as separate `username` and `domain` fields.

**MySQL/MariaDB:**
```sql
CREATE TABLE app_passwords (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(128) NOT NULL,
    domain VARCHAR(128) NOT NULL,
    application VARCHAR(128) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_app (username, domain, application)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**PostgreSQL:**
```sql
CREATE TABLE app_passwords (
    id SERIAL PRIMARY KEY,
    username VARCHAR(128) NOT NULL,
    domain VARCHAR(128) NOT NULL,
    application VARCHAR(128) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (username, domain, application)
);
```

#### Option B: Full email address as username

Use this if your Dovecot setup stores the full email address as the username.

**MySQL/MariaDB:**
```sql
CREATE TABLE app_passwords (
    id INT AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    application VARCHAR(128) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_app (email, application)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

**PostgreSQL:**
```sql
CREATE TABLE app_passwords (
    id SERIAL PRIMARY KEY,
    email VARCHAR(255) NOT NULL,
    application VARCHAR(128) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (email, application)
);
```

### Step 3: Configure the Plugin

```bash
cd dovecot_apppasswords
cp config.inc.php.dist config.inc.php
```

Edit `config.inc.php` to match your database schema.

#### Configuration for Option A (username + domain):

```php
<?php
// Database connection (empty = use Roundcube's database)
$config['dovecot_apppasswords_db_dsn'] = '';

// SQL queries using %l (local part) and %d (domain)
$config['dovecot_apppasswords_select_query'] = 
    'SELECT application, created FROM app_passwords 
     WHERE username = "%l" AND domain = "%d"';

$config['dovecot_apppasswords_insert_query'] = 
    'INSERT INTO app_passwords (username, domain, application, password, created) 
     VALUES ("%l", "%d", "%a", "%D", NOW())';

$config['dovecot_apppasswords_delete_query'] = 
    'DELETE FROM app_passwords 
     WHERE username = "%l" AND domain = "%d" AND application = "%a"';

// Password hashing (must match Dovecot's expected format)
$config['dovecot_apppasswords_dovecotpw'] = '/usr/bin/doveadm pw';
$config['dovecot_apppasswords_dovecotpw_method'] = 'SSHA512';
$config['dovecot_apppasswords_dovecotpw_with_method'] = true;
```

#### Configuration for Option B (full email):

```php
<?php
$config['dovecot_apppasswords_db_dsn'] = '';

// SQL queries using %u (full username including domain)
$config['dovecot_apppasswords_select_query'] = 
    'SELECT application, created FROM app_passwords WHERE email = "%u"';

$config['dovecot_apppasswords_insert_query'] = 
    'INSERT INTO app_passwords (email, application, password, created) 
     VALUES ("%u", "%a", "%D", NOW())';

$config['dovecot_apppasswords_delete_query'] = 
    'DELETE FROM app_passwords WHERE email = "%u" AND application = "%a"';

$config['dovecot_apppasswords_dovecotpw'] = '/usr/bin/doveadm pw';
$config['dovecot_apppasswords_dovecotpw_method'] = 'SSHA512';
$config['dovecot_apppasswords_dovecotpw_with_method'] = true;
```

### Step 4: Enable the Plugin in Roundcube

Edit your Roundcube configuration (`config/config.inc.php`):

```php
$config['plugins'] = array(
    // ... your other plugins ...
    'dovecot_apppasswords',
);
```

### Step 5: Configure Dovecot

This is the critical step that makes app passwords actually work. You need to tell Dovecot to check the `app_passwords` table during authentication.

**Warning:** Dovecot configuration varies significantly between setups. The examples below are starting points—you may need to adapt them.

#### Find Your Current Authentication Setup

First, identify how Dovecot currently authenticates users:

```bash
# Find your SQL configuration
grep -r "passdb" /etc/dovecot/

# Check what auth mechanisms are enabled
doveconf -n | grep -A 20 "passdb"
```

#### Example: Adding App Passwords to SQL Authentication

If you're using `/etc/dovecot/dovecot-sql.conf.ext`, you need to modify the `password_query` to check app passwords first.

**For Option A (username + domain):**

```conf
# /etc/dovecot/dovecot-sql.conf.ext

# Check app passwords first, then fall back to main password
password_query = \
    SELECT '%n' AS username, '%d' AS domain, password \
    FROM app_passwords \
    WHERE username = '%n' AND domain = '%d' \
    UNION ALL \
    SELECT username, domain, password \
    FROM users \
    WHERE username = '%n' AND domain = '%d' \
    LIMIT 1
```

**For Option B (full email):**

```conf
password_query = \
    SELECT '%u' AS user, password \
    FROM app_passwords \
    WHERE email = '%u' \
    UNION ALL \
    SELECT email AS user, password \
    FROM users \
    WHERE email = '%u' \
    LIMIT 1
```

#### Alternative: Separate passdb for App Passwords

You can also create a separate passdb that's checked before your main one:

```conf
# /etc/dovecot/conf.d/10-auth.conf

# App passwords - checked first
passdb {
    driver = sql
    args = /etc/dovecot/dovecot-sql-apppasswords.conf.ext
    result_success = return-ok
    result_failure = continue
    result_internalfail = continue
}

# Main passwords - checked if app password doesn't match
passdb {
    driver = sql
    args = /etc/dovecot/dovecot-sql.conf.ext
}
```

Then create `/etc/dovecot/dovecot-sql-apppasswords.conf.ext`:

```conf
driver = mysql
connect = host=localhost dbname=maildb user=mailuser password=secret

password_query = \
    SELECT username, domain, password \
    FROM app_passwords \
    WHERE username = '%n' AND domain = '%d'
```

#### Reload Dovecot

After making changes:

```bash
# Test configuration first
doveconf -n

# If no errors, reload
systemctl reload dovecot
```

### Step 6: Verify Everything Works

#### Test 1: Plugin appears in Roundcube

1. Log into Roundcube
2. Go to Settings
3. Confirm "App Passwords" appears in the menu
4. Create a test app password

#### Test 2: Password is stored correctly

```bash
# Check the database
mysql -e "SELECT * FROM app_passwords" maildb
```

You should see a row with a hashed password like `{SSHA512}base64encodedstring...`

#### Test 3: Dovecot accepts the password

```bash
# Test authentication with the app password
doveadm auth test user@example.com "the-generated-password"
```

Expected output:
```
passdb: user@example.com auth succeeded
extra fields:
  user=user@example.com
```

If this fails, check:
- Password hash format matches Dovecot's expectation
- Database query returns the correct columns
- Dovecot can connect to the database

#### Test 4: Email client works

Configure an email client (Thunderbird, etc.) using:
- Username: your full email address
- Password: the generated app password

## Configuration Reference

### SQL Query Macros

| Macro | Description | Example |
|-------|-------------|---------|
| `%u` | Full username | `user@example.com` |
| `%l` | Local part (before @) | `user` |
| `%d` | Domain part (after @) | `example.com` |
| `%a` | Application name | `Thunderbird` |
| `%p` | Plain text password | (avoid if possible) |
| `%D` | Dovecot-hashed password | `{SSHA512}xxxx...` |
| `%c` | Crypt-hashed password | `$2a$10$xxxx...` |
| `%n` | Generic hash | (configurable algorithm) |

### Password Hashing Options

#### Using doveadm pw (Recommended)

```php
// Path to doveadm
$config['dovecot_apppasswords_dovecotpw'] = '/usr/bin/doveadm pw';

// Hash scheme (run 'doveadm pw -l' for full list)
// Common: SSHA512, SSHA256, BLF-CRYPT, SHA512-CRYPT
$config['dovecot_apppasswords_dovecotpw_method'] = 'SSHA512';

// Include {SCHEME} prefix in stored hash
$config['dovecot_apppasswords_dovecotpw_with_method'] = true;
```

#### Using crypt() (%c macro)

Uses PHP's `crypt()` with Blowfish. Produces hashes like `$2a$10$...`

#### Using generic hash (%n macro)

```php
$config['dovecot_apppasswords_hash_algorithm'] = 'sha512';
$config['dovecot_apppasswords_hash_base64'] = false;
```

### Other Options

```php
// Convert IDN domains to ASCII (Punycode)
$config['dovecot_apppasswords_idn_ascii'] = false;

// Generated password length (default: 16)
$config['dovecot_apppasswords_password_length'] = 16;

// Use external database instead of Roundcube's
$config['dovecot_apppasswords_db_dsn'] = 'mysql://user:pass@localhost/maildb';
```

## Troubleshooting

### Plugin doesn't appear in Settings

1. Check Roundcube error log:
   ```bash
   tail -f /path/to/roundcube/logs/errors.log
   ```

2. Verify plugin is enabled:
   ```bash
   grep -r "dovecot_apppasswords" /path/to/roundcube/config/
   ```

3. Check for PHP syntax errors:
   ```bash
   php -l plugins/dovecot_apppasswords/dovecot_apppasswords.php
   ```

### "Failed to create app password"

1. Check database connectivity and permissions
2. Verify SQL queries are syntactically correct
3. Check Roundcube error log for specific SQL errors
4. Ensure the table exists and has correct columns

### Password created but doesn't work in email client

1. **Test with doveadm:**
   ```bash
   doveadm auth test user@example.com "apppassword"
   ```

2. **Check Dovecot logs:**
   ```bash
   tail -f /var/log/mail.log
   # or
   journalctl -u dovecot -f
   ```

3. **Verify hash format:**
   ```bash
   # What's stored in database?
   mysql -e "SELECT password FROM app_passwords LIMIT 1" maildb
   
   # What does Dovecot expect?
   doveadm pw -s SSHA512 -p testpassword
   ```

4. **Check Dovecot can read the table:**
   ```bash
   # Test the SQL query directly
   doveconf -n | grep password_query
   ```

### doveadm pw not working

1. Verify path:
   ```bash
   which doveadm
   ```

2. Check web server user can execute it:
   ```bash
   sudo -u www-data /usr/bin/doveadm pw -s SSHA512 -p test
   ```

3. If doveadm isn't available, use `%c` (crypt) instead of `%D`

### Hash format mismatch

The most common issue. Symptoms:
- Password saves successfully
- doveadm auth test fails
- No errors in logs, just "auth failed"

**Solution:** Ensure `dovecot_apppasswords_dovecotpw_method` matches what Dovecot expects, and `dovecot_apppasswords_dovecotpw_with_method` is set correctly.

```bash
# Check what schemes Dovecot supports
doveadm pw -l

# Generate a test hash and compare format
doveadm pw -s SSHA512 -p testpassword
```

## Supported Languages

- English (en_US)
- German (de_DE)
- French (fr_FR)
- Dutch (nl_NL)

## License

GPL-3.0-or-later

## Credits

Author: Lauris van Rijn

Inspired by the [application_passwords](https://github.com/dweuthen/roundcube-application_passwords) plugin by Daniel Weuthen.