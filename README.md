# DarkCert 5.0

**English** · [Español](README.es.md)

Web tool to generate and convert SSL/TLS certificates without memorizing OpenSSL or keytool
commands: CSR, your own CA, mTLS, **post-quantum hybrid certificates**, PFX/P12/PEM and Java
keystores. Users with roles, an encrypted database and a Spanish / English interface.

![Dashboard](docs/screenshots/dashboard.png)

| Section | What it does |
|---|---|
| **Requests** | CSR + key for one domain, or with several names / IPs (SAN). RSA or ECDSA |
| **Issuance** | Self-signed · Local CA (optional AES-256 encrypted key) · Sign with CA: server or client mTLS (+ `.p12`) · Post-quantum hybrid ECDSA + ML-DSA |
| **Formats** | PFX / P12 (with 3DES compatibility mode) · PEM with the full chain |
| **Java Keytool** | Create JKS + CSR · CSR from JKS · Import the signed certificate · Add ROOT/CA to `cacerts` or a truststore · PFX to JKS · Inspect |
| **Reference** | OpenSSL and keytool commands ready to copy |
| **Administration** | Users and roles, temporary passwords, unlocks and an encrypted audit log |

Every operation runs in a private temporary folder that is deleted at the end of the request:
**no private key is ever kept on the server**.

![Users and roles](docs/screenshots/users.png)

---

## Contents

1. [Requirements](#requirements)
2. [Run it with Docker (recommended)](#run-it-with-docker-recommended)
3. [Install without Docker](#install-without-docker)
4. [First sign-in and passwords](#first-sign-in-and-passwords)
5. [Users and roles](#users-and-roles)
6. [Keeping it updated (security fixes)](#keeping-it-updated-security-fixes)
7. [Languages](#languages)
8. [Encrypted database and master key](#encrypted-database-and-master-key)
9. [Configuration](#configuration)
10. [Tests](#tests)
11. [Security](#security)
12. [Project structure](#project-structure)

---

## Requirements

With **Docker** you only need Docker (with the Compose plugin); the image already includes
everything else.

Without Docker:

| Tool | Version | Needed for |
|---|---|---|
| PHP | 8.1+ (8.4 recommended) | The app |
| PHP extensions | `openssl`, `pdo_sqlite`, `sodium`, `zip`, `mbstring` | The app, database encryption, ZIP downloads |
| OpenSSL (command line) | 3.0+ · **3.5+** for post-quantum | Every certificate operation |
| Java `keytool` | Any JRE 8+ | Java Keytool section (optional) |
| Apache 2.4 with `mod_rewrite` and `mod_headers` | — | Production (or nginx + PHP-FPM) |
| `curl`, `unzip` | — | Only to run the test suite |

Install them:

```bash
# Debian 13 / Ubuntu 25.04+ (OpenSSL 3.5 -> post-quantum included)
sudo apt install php php-cli php-sqlite3 php-zip php-mbstring openssl \
                 default-jre-headless apache2 libapache2-mod-php curl unzip

# RHEL / Rocky / Alma 9+
sudo dnf install php php-cli php-pdo php-mbstring php-sodium php-pecl-zip openssl \
                 java-21-openjdk-headless httpd curl unzip

# macOS (Homebrew), for development
brew install php openssl@3 openjdk
```

Then check that nothing is missing:

```bash
php bin/check.php
```

```
  OK   PHP >= 8.1             8.4.28
  OK   ext-pdo_sqlite         loaded
  ...
  OK   ML-DSA (OpenSSL 3.5+)  post-quantum enabled
  OK   keytool (Java)         found
Ready.
```

---

## Run it with Docker (recommended)

The image is based on `php:8.4-apache-trixie` (Debian 13, **OpenSSL 3.5**, Java 21), so every
option works, post-quantum included.

```bash
git clone https://github.com/StealthByte0/DarkCert.git
cd DarkCert
docker compose up -d --build
docker compose exec darkcert cat storage/keys/admin-inicial.txt   # initial admin password
```

Open **http://localhost:8080** and sign in as `admin` with that password.

Or use the published image (rebuilt every week with the latest security fixes), without cloning:

```bash
docker run -d --name darkcert --restart unless-stopped -p 127.0.0.1:8080:80 \
  -v darkcert-data:/var/www/darkcert/storage \
  -v darkcert-keys:/var/www/darkcert/storage/keys \
  ghcr.io/stealthbyte0/darkcert:latest
docker exec darkcert cat storage/keys/admin-inicial.txt
```

- **Two volumes:** `darkcert-data` (database and logs) and `darkcert-keys` (the master key that
  encrypts the database). Back them up **separately**.
- **HTTPS:** the port is published only on `127.0.0.1`. Put a reverse proxy with a certificate in
  front of it, because passwords and private keys must not travel in clear text. Example with Caddy:

  ```
  darkcert.example.com {
      reverse_proxy 127.0.0.1:8080
  }
  ```

  Then uncomment `DARKCERT_TRUSTED_PROXIES` in `docker-compose.yml` so DarkCert trusts the
  proxy's `X-Forwarded-For` / `X-Forwarded-Proto` headers. With that set, cookies are marked
  `Secure`, HSTS is sent, and brute-force limits and the audit log use the real client IP. From
  any other source those headers are ignored.
- **Health:** the container has a `HEALTHCHECK` (`docker ps` shows `healthy`).

---

## Install without Docker

```bash
sudo git clone https://github.com/StealthByte0/DarkCert.git /var/www/darkcert
cd /var/www/darkcert
php bin/check.php
sudo chown -R www-data:www-data storage && sudo chmod -R 700 storage
```

1. **The DocumentRoot must point to `public/`**, never to the project root. A complete Apache
   example with HTTPS is in [`deploy/apache-darkcert.conf`](deploy/apache-darkcert.conf):
   ```bash
   sudo cp deploy/apache-darkcert.conf /etc/apache2/sites-available/darkcert.conf   # edit names/paths
   sudo a2enmod rewrite headers ssl && sudo a2ensite darkcert && sudo systemctl reload apache2
   ```
2. Open the site and follow [First sign-in](#first-sign-in-and-passwords).

For a quick local test, PHP's built-in server is enough:

```bash
php -S 127.0.0.1:8080 -t public public/index.php
```

---

## First sign-in and passwords

**There is no default password.**

1. **The initial admin is created automatically.** The first time DarkCert is opened and no
   users exist, it creates the user `admin` (or the name in `DARKCERT_ADMIN_USER`) with a
   **random 16-character password**, different on every installation. The password is written
   to `storage/keys/admin-inicial.txt` with permissions `0600`. It is never shown on the web
   or in the logs.
   ```bash
   cat storage/keys/admin-inicial.txt                                 # without Docker
   docker compose exec darkcert cat storage/keys/admin-inicial.txt    # with Docker
   ```
2. **Sign in with it.** DarkCert requires you to change it before using anything else. Once you
   do, the file is deleted.
3. **New users get a temporary password.** When an admin creates a user (or resets their
   password), DarkCert generates a random temporary password and shows it **only once**. It is
   not stored anywhere. Share it over a secure channel. The user must change it on first sign-in.
4. **Password policy:**
   - at least 12 characters;
   - at least 3 of these 4: lowercase, uppercase, numbers, symbols;
   - it cannot contain the username;
   - it is hashed with Argon2id, and the hash itself is encrypted in the database.
5. **Forgotten password:** an admin uses **Temporary password / unlock** on the user. If the
   only admin forgets theirs, run this on the server:
   ```bash
   php bin/user.php passwd admin                              # or: docker compose exec darkcert php bin/user.php passwd admin
   ```
6. **Brute force:** after 5 failed attempts per user (20 per IP) within 15 minutes, sign-in is
   blocked. Unlock with `php bin/user.php unlock <user>` or from **Users**.
7. **Session changes:** changing or resetting a password, or disabling a user, immediately
   closes that user's open sessions. Sessions also expire after 30 minutes of inactivity.

---

## Users and roles

**Administration → Users** (admin only).

| Role | Can |
|---|---|
| **Administrator** | Everything, plus users and the audit log |
| **Operator** | Generate, sign and convert certificates and keystores |
| **Viewer** | See the home page and the command reference |

The last active administrator cannot be disabled or demoted.

From the command line (inside Docker prefix with `docker compose exec darkcert`):

```bash
php bin/user.php create <user> [--role=operador]      # roles: admin | operador | consulta
php bin/user.php passwd <user>                        # new password, closes their sessions
php bin/user.php role <user> <admin|operador|consulta>
php bin/user.php enable|disable|unlock|delete <user>
php bin/user.php list
php bin/user.php log 100                              # decrypted audit log
```

The **audit log** records sign-ins (successful, failed and blocked), user changes, denied
access and every certificate generated. It never contains passwords or keys, and it is stored
encrypted.

---

## Keeping it updated (security fixes)

DarkCert is built to stay patched without manual work:

| What | How |
|---|---|
| **Weekly image** | `.github/workflows/docker.yml` rebuilds the image every Monday from the newest base image with `apt-get upgrade`, runs the full test suite inside it, scans it with **Trivy** and publishes `ghcr.io/stealthbyte0/darkcert:latest`. A fixable CRITICAL vulnerability stops the publication. |
| **Dependabot** | Opens a pull request when the base image or a GitHub Action has a new version. |
| **Security tab** | Trivy results are uploaded to **Security → Code scanning**. |
| **Tests on every change** | `.github/workflows/tests.yml` runs the suite on every push and pull request. |

Update your installation:

```bash
docker compose pull && docker compose up -d        # published image
git pull && docker compose up -d --build           # built from source
```

Optional, fully automatic: [Watchtower](https://containrrr.dev/watchtower/) can pull the new
image and restart the container on its own.

Without Docker, keep the OS updated (`apt upgrade` / `dnf upgrade`) and run `git pull`.

Found a vulnerability? See [SECURITY.md](SECURITY.md).

---

## Languages

Use the **ES · EN** switch at the top right (also on the sign-in page). If you have not chosen
a language, DarkCert uses your browser's. Views are written in Spanish. In English the rendered
HTML is translated with `lang/en.php` (phrases) and `lang/en_patterns.php` (messages with
numbers or names). Commands inside `<code>`/`<pre>` are never translated.

To add new text, write it in Spanish in the view and add its translation to `lang/en.php`.
`tests/run.sh` visits every page in English and **fails if any text is left untranslated**.

---

## Encrypted database and master key

DarkCert uses its own SQLite database (`storage/darkcert.sqlite`, permissions 0600),
encrypted with libsodium.

- **Encrypted fields:**
  - users' name and email, and the **password hash**;
  - the audit log's detail and IP, using XChaCha20-Poly1305.
- **Failed sign-ins:** the username and IP are stored only as HMACs, never in clear text.
  Someone who gets the database without the key cannot even start cracking passwords.
- **Each value is bound to its row and column** (AEAD associated data), so copying an admin's
  encrypted hash onto another user does not work.
- **Master key:** `storage/keys/master.key` (0600), or the path in `DARKCERT_MASTER_KEY`.
  **Back it up separately.** Without it the data cannot be read. If the key is missing, DarkCert
  does not silently create a new one; it stops with a clear message.

---

## Configuration

Edit `config/config.php` to change suggested Subject values, session timeouts, upload limits or
the master key path.

| Environment variable | Purpose |
|---|---|
| `DARKCERT_ADMIN_USER` | Name of the initial admin (default `admin`) |
| `DARKCERT_MASTER_KEY` | Path of the master key |
| `DARKCERT_STORAGE` | Storage folder (database, logs, temp) |
| `DARKCERT_TRUSTED_PROXIES` | Reverse proxy IPs / CIDRs whose `X-Forwarded-*` headers are trusted (empty = none) |
| `DARKCERT_BASE_PATH` | If it lives in a subfolder, e.g. `/darkcert` |
| `DARKCERT_OPENSSL`, `DARKCERT_KEYTOOL` | Paths of the binaries |
| `DARKCERT_DEBUG` | Show error details (never in production) |

---

## Tests

```bash
./tests/run.sh                                       # needs curl, unzip, openssl (+ keytool)
docker run --rm -v "$PWD:/src" -w /src --entrypoint ./tests/run.sh darkcert:ci   # inside the image
```

The suite starts the app on a local port with temporary storage and runs **278 tests**.

- **Functionality:** every option is exercised, and the generated certificates are verified
  with `openssl verify` and `keytool`.
- **Attacks:**
  - command injection, path traversal, CSRF and brute force;
  - privilege escalation between roles and session revocation;
  - open redirects and spoofed proxy headers;
  - checks that the database is encrypted;
  - checks that no text is left untranslated.

---

## Security

| Area | Measure |
|---|---|
| Commands | `proc_open` with an argument array, **no shell**; allow-list validation; passwords passed through environment variables, never on the command line |
| Access | Every route requires a session and a role (private by default); CSRF token on every POST; `SameSite=Strict` cookies |
| Passwords | Argon2id, strong policy, lockout, random initial admin, mandatory change of temporary passwords |
| Sessions | New ID on sign-in, inactivity timeout, instant revocation |
| Data | Encrypted database (libsodium), separate master key, audit log without secrets |
| Files | Private temporary folder per request (0700), deleted at the end; sanitized names; nothing sensitive in `public/` |
| Browser | Strict Content-Security-Policy (no inline scripts, no CDNs), X-Frame-Options, nosniff, Referrer-Policy, HSTS over HTTPS, `no-store` |
| Container | Code is root-owned and read-only for Apache, `no-new-privileges`, `ServerTokens Prod`, weekly patched image |

---

## Project structure

```
public/            the ONLY folder exposed to the web (index.php + assets)
app/
  Core/            App kernel, Router, Request, Response, Session, Csrf, Crypto, I18n...
  Controllers/     Auth, Admin, Profile, Dashboard, Csr, Issue, Pkcs12, Pem, Keytool, Tools
  Services/        CSR, issuing, bundles, keystores, process runner, temporary workspace, validation
  Models/          User, LoginAttempt, AuditLog (encrypted SQLite)
  Views/           templates
config/            config.php, routes.php, menu.php, openssl_commands.php
lang/              English translations
storage/           database, logs, temp and keys (private, outside public/)
bin/               user.php (user admin), check.php (requirements)
tests/run.sh       functional and security tests
deploy/            Apache example
.github/           tests, weekly image build + scan, Dependabot
```

---

## License

[GPL-3.0](LICENSE)

© DarkCertificate, All Right Reserved by [Bl4ckD34thz](https://x.com/bl4ckd34thz)
