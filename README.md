# MediConnect

MediConnect is a web application for managing medical appointments. Patients find a doctor and book a time slot, doctors run their schedule, consultations and prescriptions, and administrators approve doctors and manage accounts.

## 🛠️ Technologies

- **Backend**: PHP 8.4, Symfony 7.4 LTS, Doctrine ORM 3
- **Database**: MariaDB (11.4 LTS in Docker, 10.11 or later on a workstation). MySQL is not supported: the migrations refuse to run on it.
- **Frontend**: Twig, Bootstrap 5.1, plain CSS and JavaScript modules, Chart.js 4. There is no build step.
- **Quality**: PHPUnit 13, PHPStan (level 8)

## 📋 Prerequisites

- PHP 8.4 or later, with the `ctype`, `fileinfo`, `iconv`, `intl` and `pdo_mysql` extensions, plus `pdo_sqlite` to run the tests. XAMPP ships with `intl` turned off: enable it in `php.ini`, or add `-d extension=intl` after `php` when starting the server.
- [Composer](https://getcomposer.org) 2
- MariaDB 10.11 or later

## 🚀 Installation

1. Get the code and its dependencies:

   ```bash
   git clone https://github.com/noorzaghouani/MediConnect-.git
   cd MediConnect-
   composer install
   ```

2. Copy `.env.example` to `.env`, then set two values in it:

   - `APP_SECRET`: create it with `php -r "echo bin2hex(random_bytes(32));"`.
   - `DATABASE_URL`: your password, and the version shown by `SELECT VERSION();`. With XAMPP, `root` has no password: `mysql://root:@127.0.0.1:3306/…`.

3. Create the database, its tables and the list of medical specialties:

   ```bash
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate
   php bin/console app:load-specialities
   ```

   If the tables come from an old SQL import instead of the migrations, `migrate` stops before changing them. Start from a new database in that case.

4. Create the first administrator. The command asks for an email and a password:

   ```bash
   php bin/console app:create-admin
   ```

5. Start the server, then open <http://localhost:8000>:

   ```bash
   php -S localhost:8000 -t public
   ```

To try the application with data, run `php bin/console app:create-demo-users`, which prints the generated passwords, then `php bin/console app:seed-disponibilites`. If you have forgotten the passwords of a local database, `php bin/console app:reset-passwords` lists its accounts and gives them all a new one. These three commands exist only in development.

## ✉️ Emails

A new account opens with a link sent by email, a forgotten password is replaced the same way, and doctors and administrators enter a 6-digit code at each login. Sign-ups that are never confirmed are deleted after 7 days.

Patients are told by email when an appointment is confirmed or cancelled, doctors when a confirmed appointment is cancelled or moved, or when their account is approved. `php bin/console app:envoyer-rappels` sends each patient one reminder 24 hours before the appointment; the Docker image runs it every 15 minutes.

On a workstation nothing is sent by default: read the latest messages on <http://localhost:8000/_emails>. To send them to any address (Gmail, Hotmail, Yahoo…), add these two lines to `.env`:

- `MAILER_DSN`, with a free account:
  - Gmail: turn on two-step verification, create an app password, then write `MAILER_DSN=smtps://your.address%40gmail.com:APP_PASSWORD@smtp.gmail.com:465` (`%40` stands for `@`).
  - Brevo: create an SMTP key, then write `MAILER_DSN=smtps://LOGIN:SMTP_KEY@smtp-relay.brevo.com:465`.
- `EMAIL_EXPEDITEUR`: the address of that account.

Both are required in production, and every doctor and administrator needs an address they can read.

## 📁 Project structure

```
MediConnect-/
├── config/               # Symfony configuration
├── docker/               # Image, proxy, Vault and deployment scripts
├── migrations/           # Database migrations
├── public/               # Web root: entry point, CSS, JavaScript, images
├── src/
│   ├── Command/          # Console commands
│   ├── Controller/       # HTTP only: read the request, call a service, return a response
│   ├── Entity/           # Data and the rules that protect it
│   ├── Enum/             # Appointment status, gender
│   ├── EventListener/    # Error messages and security headers
│   ├── Form/             # Forms and their validation
│   ├── Repository/       # Every database query
│   ├── Security/         # Login, areas and access rules (voters)
│   ├── Service/          # Business operations, each in its own transaction
│   ├── Twig/             # Template helpers
│   └── Validator/        # Password, phone number and diploma rules
├── templates/            # Pages (admin, medecin, patient…) and shared fragments (components)
├── tests/                # Unit, Integration, Functional
└── var/                  # Cache, logs and uploaded diplomas (never committed)
```

## ✅ Tests and checks

```bash
composer check              # everything below
vendor/bin/phpunit          # tests, on a temporary SQLite database
vendor/bin/phpstan analyse  # static analysis
composer audit              # known vulnerabilities
```

GitHub Actions runs these checks; Jenkins runs the tests and the dependency audit. Any failure stops the pipeline.

The JavaScript is tested on the real pages in headless Chrome, with no server and no network. Without Chrome, as in the Jenkins container, these tests are skipped.

## 🐳 Running with Docker

On a Linux machine with Docker, from the project folder:

```bash
bash docker/installer.sh
```

It builds the image, starts everything and creates the first administrator. The site answers on <https://mediconnect.com>, on this machine only: the installer writes the name in `/etc/hosts`, creates a local certificate and adds it to Firefox. Close Firefox and open it again to see the padlock. For another name, run `bash docker/installer.sh example.com`.

On a public server, put the real certificate of your domain, for example from Let's Encrypt, in `docker/certs/cert.pem` and its key in `docker/certs/key.pem`, owned by user 101, before running the installer: it is then used as it is.

Passwords live in [HashiCorp Vault](https://developer.hashicorp.com/vault), never in a file of the project. The installer shows the unseal key **once**: keep it safe. Vault closes at each restart of the machine, and the site waits until it is opened again:

```bash
docker compose exec vault vault operator unseal
```

Without an email service, the messages are read on <http://localhost:8025>. To send them for real, store the two values described in the Emails section:

```bash
docker compose exec vault sh /vault/config/modifier.sh MAILER_DSN
docker compose exec vault sh /vault/config/modifier.sh EMAIL_EXPEDITEUR
```

The container waits for the database, runs the migrations, then starts Apache. If a step fails, it stops instead of serving an incomplete application. `/health` answers 200 only when the database answers too.

MariaDB reads its passwords only when the database is created. To change one later, run `ALTER USER` in MariaDB, then store the new value with `modifier.sh`.

## 📦 Deployment

The `Jenkinsfile` has seven stages, run one after the other: checkout, security (Gitleaks, Composer audit and Semgrep, together), test (PHPUnit), build, scan (Trivy and SBOM), deploy and dast (an OWASP ZAP baseline on the deployed site). Jenkins looks for a new commit every five minutes and starts by itself. Each stage keeps its report in the artifacts, and the test results have their own tab. The first run of the day installs the latest Debian fixes in the image. Deploy backs up the database and the files first. If the new version does not respond, or if ZAP finds a blocking alert, the previous image and the database are restored automatically. Semgrep skips `docker/jenkins/`, as Jenkins needs the Docker socket to build images.

Production is installed once with `docker/installer.sh`; its passwords stay in Vault, on the server. Jenkins runs next to it:

```bash
cd docker/jenkins && DOCKER_GID=$(stat -c %g /var/run/docker.sock) docker compose up --detach --build --wait
docker exec jenkins cat /var/jenkins_home/secrets/initialAdminPassword
```

It answers on <http://localhost:8080>, on this machine only. Create a Pipeline job, choose "Pipeline script from SCM", then Git, with the address of this repository, the branch `*/main` and the script path `Jenkinsfile`. The repository is public, so no credential is needed. Click "Build Now" the first time: after that, Jenkins follows the branch by itself.

To prove the automatic rollback, this script deploys a broken version on purpose and checks that the previous one comes back with its data. The site is down for about four minutes:

```bash
docker exec jenkins sh -c 'bash /var/jenkins_home/workspace/*/docker/scripts/cd-essai-retour.sh'
```

To restore a version by hand:

```bash
bash docker/scripts/cd-rollback.sh <image> <backup.sql>
```

After a change to `docker/nginx/default.conf`, recreate the proxy: the pipeline only replaces the application.

```bash
docker compose up -d --no-deps --force-recreate reverse-proxy
```

## 👤 Author

[@noorzaghouani](https://github.com/noorzaghouani)

## 📝 License

This project is licensed under the MIT License. See [LICENSE](LICENSE).
