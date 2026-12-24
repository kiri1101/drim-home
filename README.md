<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Local development with Docker

You need Docker Desktop, and a `.env` file copied from `.env.example`. Run the commands from this folder, in PowerShell or Git Bash.

| Task | Command |
|---|---|
| Build the PHP image (first time, or after changing `docker/php`) | `docker compose build app` |
| Start the API, database, Valkey and Mailpit | `docker compose up -d` |
| Also start the queue worker, scheduler and Reverb | `docker compose --profile workers up -d` |
| Run an Artisan command | `docker compose exec app php artisan migrate` |
| Run Composer | `docker compose run --rm app composer install` |
| Run the whole test suite | `docker compose run --rm tests` |
| Run some tests | `docker compose run --rm tests sh /src/docker/tests/run.sh --filter=CatalogueCache` |
| Run one quarter of the suite | `docker compose run --rm -e SHARD=1/4 tests` |
| Stop everything and keep the data | `docker compose --profile workers --profile tests down` |

| Service | Address on this PC |
|---|---|
| API | http://localhost:8000 |
| Mailpit (caught emails) | http://localhost:8025 |
| PostgreSQL 16.16 | `127.0.0.1:5433` |
| Valkey 9.1.5 | `127.0.0.1:6380` |
| Reverb | `127.0.0.1:8085` |

- **`docker compose down -v` deletes the development database.** Leave out `-v` to keep it.
- The containers replace the host names, ports and local URLs from `.env`. Every other setting still comes from `.env`.
- Mailpit receives emails only when `.env` has `MAIL_MAILER=smtp`. With `log`, they go to `storage/logs`.
- Tests run on a copy of the code, against a separate in-memory PostgreSQL server that can't reach the development database.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
