# MediConnect

MediConnect is a web application for managing medical appointments. Patients find a doctor and book a time slot, doctors run their schedule, consultations and prescriptions, and administrators approve doctors and manage accounts. The site is available in English (the default) and in French: the FR | EN switch sets the language, and emails follow the language of each account.

## 📸 Screenshots

### Home

![Home page](docs/screenshots/home.webp)

### Sign in

![Sign in page](docs/screenshots/login.webp)

### Sign up

![Sign up page](docs/screenshots/register.webp)

## 🛠️ Technologies

- **Backend**: PHP 8.4, Symfony 7.4 LTS, Doctrine ORM 3
- **Database**: MariaDB 10.11 or later (MySQL is not supported)
- **Frontend**: Twig, Bootstrap 5.1, plain CSS and JavaScript, Chart.js 4
- **Quality**: PHPUnit 13, PHPStan (level 8)

## 📋 Prerequisites

- PHP 8.4 or later, with the `ctype`, `fileinfo`, `iconv`, `intl` and `pdo_mysql` extensions, plus `pdo_sqlite` for the tests. With XAMPP, enable `intl` in `php.ini`.
- [Composer](https://getcomposer.org) 2
- MariaDB 10.11 or later

## 🚀 Installation

1. Get the code and its dependencies:

   ```bash
   git clone https://github.com/noorzaghouani/MediConnect-.git
   cd MediConnect-
   composer install
   ```

2. Copy `.env.example` to `.env`, then set:

   - `APP_SECRET`: create it with `php -r "echo bin2hex(random_bytes(32));"`.
   - `DATABASE_URL`: your password and the version shown by `SELECT VERSION();`. With XAMPP: `mysql://root:@127.0.0.1:3306/…`.

3. Create the database:

   ```bash
   php bin/console doctrine:database:create
   php bin/console doctrine:migrations:migrate
   php bin/console app:load-specialities
   ```

4. Create the first administrator:

   ```bash
   php bin/console app:create-admin
   ```

5. Start the server, then open <http://localhost:8000>:

   ```bash
   php -S localhost:8000 -t public
   ```

Sign up links and login codes can be read on <http://localhost:8000/_emails>.

For demo data, run `php bin/console app:create-demo-users` (it prints the passwords), then `php bin/console app:seed-disponibilites`. If you forget local passwords, run `php bin/console app:reset-passwords`.

## ✅ Tests

```bash
composer check
```

It runs PHPStan, PHPUnit and a search for known vulnerabilities. GitHub Actions also checks every push. The JavaScript tests need Chrome, and are skipped without it.

## 👤 Author

[@noorzaghouani](https://github.com/noorzaghouani)

## 📝 License

This project is licensed under the MIT License. See [LICENSE](LICENSE).
