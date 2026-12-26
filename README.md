# Secure File Encryption & Decryption

A Laravel web application for encrypting and decrypting files with OpenSSL (AES-256-CBC).

Users can select any file, view its details, choose encryption or decryption, pick the output filename and save location, track progress live, and save the result.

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
- PHPStan level 8
- Laravel Telescope (local development only)

## How It Works

1. The browser uploads the file to `POST /api/v1/file-operations`.
2. Laravel stores it privately under a UUID name and dispatches a queue job.
3. The job encrypts or decrypts the file in 4 MB chunks, so memory stays flat for any file size.
4. The browser follows the status over Server-Sent Events (`GET /api/v1/file-operations/{id}/events`).
5. When the job completes, the browser opens a "Save as" dialog and streams the result to the chosen location.
6. Results are kept for 24 hours so the download can be retried, then pruned by the scheduler.

### Encrypted File Format

```text
SFE1 (4 bytes) | IV (16 bytes) | ciphertext | HMAC-SHA256 (32 bytes)
```

- AES-256-CBC with a random IV per file and PKCS#7 padding.
- Encrypt-then-MAC: the HMAC covers the header and ciphertext and is verified before decrypting, so modified files are rejected.
- Encryption and HMAC use separate 32-byte keys, both taken from `FILE_CIPHER_KEY`.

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
- `queue` — queue worker that encrypts and decrypts files
- `scheduler` — runs `model:prune` hourly to remove expired operations and their files
- `mysql` — MySQL on host port `3307`

Open:

```text
http://localhost:8000
```

### Environment and secrets

Docker Compose loads `backend/.env.production` via `env_file`. Laravel's `.env` file is not used by Docker Compose.

`.env.example` contains working defaults so the project runs out of the box for testing:

- `APP_KEY`
- `FILE_CIPHER_KEY`
- `DB_DATABASE=laravel`
- `DB_USERNAME=laravel`
- `DB_PASSWORD=secret`

> [!WARNING]
> These values are for testing only. The `FILE_CIPHER_KEY` in `.env.example` is public, so anyone with the repository could decrypt files encrypted with it. Before using the app for real files, generate your own keys:
>
> ```bash
> openssl rand -base64 64      # FILE_CIPHER_KEY
> php artisan key:generate --show   # APP_KEY
> ```
>
> Changing `FILE_CIPHER_KEY` makes files encrypted with the old key impossible to decrypt.

Docker overrides `DB_CONNECTION`, `DB_HOST`, and `DB_PORT` to connect to the MySQL service.

Database credentials apply when the MySQL volume is first created. If you change them afterward, recreate the volume with `docker compose down -v` before starting again.

### Scaling queue workers

Each worker processes one file at a time. Run more workers to process several files in parallel:

```bash
docker compose up -d --scale queue=4
```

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

Start the queue worker and the scheduler in separate terminals:

```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --timeout=600
php artisan schedule:work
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
OCTANE_MAX_EXECUTION_TIME=0
FRANKENPHP_MAX_THREADS=32
FILE_CIPHER_KEY=<base64-encoded-64-byte-key>
FILE_CIPHER_CHUNK_SIZE=4194304
FILE_CIPHER_MAX_UPLOAD_KB=1572864
FILE_OPERATION_RETENTION_HOURS=24
FILE_OPERATION_SSE_MAX_STREAM_SECONDS=300
```

| Key | Purpose |
|---|---|
| `OCTANE_MAX_EXECUTION_TIME` | Request time limit. `0` keeps long status streams and large downloads from being cut off. |
| `FRANKENPHP_MAX_THREADS` | Maximum PHP threads FrankenPHP can scale up to under load. Must be at least the threads started at boot (about 2x CPU cores + 1). |
| `FILE_CIPHER_CHUNK_SIZE` | Bytes processed per chunk. Must be a multiple of 16. |
| `FILE_CIPHER_MAX_UPLOAD_KB` | Maximum upload size (1.5 GB by default). |
| `FILE_OPERATION_RETENTION_HOURS` | How long results are kept before the scheduler prunes them. |
| `FILE_OPERATION_SSE_MAX_STREAM_SECONDS` | How long one status stream stays open before the browser reconnects. |

File operation disk and output-name settings are configured in `config/file-operations.php`. Queue job (`job`) and SSE (`sse`) settings are in the same file.

Upload limits are configured for files up to 1.5 GB (`1572864 KB`), with transport headroom for multipart overhead:

```text
docker/php/softlock-uploads.ini
docker/caddy/Caddyfile
```

## Browser Support

Choosing the save location uses the File System Access API (`showSaveFilePicker`), available in Chromium-based browsers (Chrome, Edge, Opera). Firefox and Safari fall back to a regular download into the browser's download folder.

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

- Any file type is accepted. Uploads are stored privately under UUID filenames with no extension, outside the public folder, so they are never executed or served directly.
- Output files are always downloaded as `application/octet-stream` attachments.
- The user-chosen output name is validated and only used in the download header, never as a filesystem path.
- Encrypted files are authenticated with HMAC-SHA256 and verified before decryption.
- Input files are deleted right after processing.
- Results are kept for 24 hours, then deleted by the scheduler.
