# Secure File Encryption & Decryption

A Laravel web application for encrypting and decrypting files with OpenSSL.

Users can select a file, view its details, choose encryption or decryption, choose the output filename, track progress, and download the result.

## Tech Stack

- Laravel 13
- PHP 8.3+
- FrankenPHP + Laravel Octane
- MySQL 8.4
- Blade
- Tailwind CSS
- Vanilla JavaScript
- Server-Sent Events
- Docker Compose
- Pest
- PHPStan level 6
- Laravel Telescope (local development only)

## Requirements

- Docker and Docker Compose

No PHP, Composer, Node.js, or npm installation is needed on the host. Dependencies, frontend assets, and migrations are handled inside Docker.

## Setup with Docker

Docker is the recommended setup.

### 1. Create the environment file

```bash
cd backend
cp .env.example .env.production
```

### 2. Start the application

```bash
docker compose up -d --build
```

Docker builds PHP and frontend dependencies, builds assets, runs migrations, and starts all services.

Services started:

- `backend` — Laravel application on port `8000`
- `queue` — queue worker
- `mysql` — MySQL on host port `3307`

Open:

```text
http://localhost:8000
```

### Environment and secrets

Docker Compose loads `backend/.env.production` via `env_file`. Laravel's `.env` file is not used by Docker Compose.

`.env.example` already contains working defaults for:

- `APP_KEY`
- `FILE_CIPHER_KEY`
- `DB_DATABASE=laravel`
- `DB_USERNAME=laravel`
- `DB_PASSWORD=secret`

Update `.env.production` with your own values for your environment. Docker overrides `DB_CONNECTION`, `DB_HOST`, and `DB_PORT` to connect to the MySQL service.

Database credentials apply when the MySQL volume is first created. If you change them afterward, recreate the volume with `docker compose down -v` before starting again.

### Useful commands

```bash
docker compose logs -f backend
docker compose logs -f queue
docker compose exec backend php artisan migrate
docker compose down
```

## Optional Local Development

This section is only for running outside Docker and requires PHP, Composer, Node.js, and npm on the host.

Start MySQL:

```bash
docker compose up -d mysql
```

Use these values in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=laravel
DB_USERNAME=laravel
DB_PASSWORD=secret
```

Run migrations and build assets:

```bash
php artisan migrate
npm install
npm run build
```

Start the web server:

```bash
php artisan serve
```

Start the queue worker in a separate terminal:

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --timeout=600
```

Optional frontend watch mode:

```bash
npm run dev
```

## Configuration

Important `.env` values:

```env
QUEUE_CONNECTION=database
OCTANE_SERVER=frankenphp
FILE_CIPHER_KEY=<base64-encoded-64-byte-key>
FILE_CIPHER_MAX_UPLOAD_KB=1572864
```

File operation disk and output-name settings are configured in `config/file-operations.php`. Queue job settings are in `config/file-operation-job.php`, and SSE settings are in `config/sse.php`.

Upload limits are configured for files up to 1.5 GB (`1572864 KB`), with transport headroom for multipart overhead:

```text
docker/php/softlock-uploads.ini
docker/caddy/Caddyfile
```

## Laravel Telescope

Telescope is a dev dependency and is available when running locally with dev dependencies installed:

```text
http://localhost:8000/telescope
```

The production-style Docker image uses `composer install --no-dev`, so Telescope is not included there.

## Testing and Static Analysis

```bash
composer test
composer analyse
npm run build
```

## Security

- Uploads are stored privately under UUID filenames.
- Output files are downloaded as `application/octet-stream`.
- Dangerous executable extensions are blocked.
- Input files are deleted after processing.
- Output files are deleted after download.
- AES-256-CBC files are protected with HMAC-SHA256.
