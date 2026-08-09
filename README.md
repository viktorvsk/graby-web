# Graby HTTP Wrapper Server

High-performance HTTP wrapper for Graby content extraction packages. This server provides RESTful API endpoints to extract article content from URLs or HTML.

## Features

- **High Concurrency**: Optimized Nginx + PHP-FPM configuration for handling hundreds of simultaneous requests
- **Two Extraction Methods**: Extract from URL or raw HTML content
- **Comprehensive Error Handling**: Graceful error handling with appropriate HTTP status codes
- **Dockerized**: Complete Docker setup with multi-stage builds for optimal image size
- **Production Ready**: Optimized configurations for production use

## API Endpoints

### GET /extract_from_url

Extract content from a URL.

**Query Parameters:**
- `url` (required): The URL to extract content from (URL encoded)

**Example:**
```bash
curl "http://localhost:8080/extract_from_url?url=https%3A%2F%2Fexample.com%2Farticle"
```

**Response:**
```json
{
  "url": "https://example.com/article",
  "title": "Article Title",
  "content": "<div>Article content...</div>",
  "language": "en",
  "published_at": "2024-01-01T12:00:00+00:00",
  "authors": "John Doe, Jane Smith",
  "origin_url": "https://example.com/article"
}
```

### POST /extract_from_html

Extract content from raw HTML.

**Request Body:**
- JSON: `{"html": "<html>...</html>"}`
- Form-encoded: `html=<html>...</html>`
- Raw HTML: Direct HTML content in body
- Optional source context: `X-Source-URL: https://example.com/article` (used for site rules and metadata; never fetched by this endpoint)

**Example:**
```bash
curl -X POST http://localhost:8080/extract_from_html \
  -H "Content-Type: application/json" \
  -H "X-Source-URL: https://example.com/article" \
  -d '{"html": "<html><body><h1>Title</h1><p>Content</p></body></html>"}'
```

**Response:**
The response includes the article HTML in `content`, normalized article
`text`, normalized `full_page_text`, and `extractor_version`.

### GET /health

Health check endpoint for monitoring.

**Response:**
```json
{
  "status": "ok"
}
```

## Installation

### Using Docker (Recommended)

1. Build and run with Docker Compose:
```bash
docker compose up --build
```

The server will be available at `http://localhost:8080`

The entrypoint recreates Nginx runtime directories when `/var/lib/nginx` is a
tmpfs, so the image supports read-only-root deployments. Such deployments must
grant the entrypoint the minimal `CHOWN`, `SETUID`, `SETGID`, and
`NET_BIND_SERVICE` capabilities needed before Nginx and PHP-FPM drop to the
unprivileged `nginx` account.

### Manual Installation

1. Install dependencies:
```bash
composer install --no-dev --optimize-autoloader
```

2. Configure Nginx and PHP-FPM using the provided configuration files

3. Start services:
```bash
php-fpm
nginx
```

## Configuration

### Environment Variables

- `DISPLAY_ERROR_DETAILS`: Set to `true` to display detailed error information (default: `false`)
- `ALLOW_REMOTE_FETCH`: Set to `false` to disable `/extract_from_url`
- `GRABY_WEB_VERSION`: Version string returned by health and extraction responses

### PHP-FPM Configuration

The `php-fpm.conf` file is optimized for high concurrency:
- Dynamic process management
- Max 50 children processes
- Request timeout: 300 seconds

### Nginx Configuration

The `nginx.conf` file is optimized for performance:
- Worker processes: auto (CPU cores)
- Worker connections: 2048
- Client max body size: 20MB
- Gzip compression enabled

## Error Handling

The API returns appropriate HTTP status codes:

- `400`: Bad Request (invalid input, missing parameters)
- `404`: Not Found (URL not found)
- `408`: Request Timeout
- `500`: Internal Server Error
- `503`: Service Unavailable

Error responses follow this format:
```json
{
  "error": "Error message description"
}
```

## Edge Cases Handled

- Invalid or malformed URLs
- Unreachable URLs (timeouts, network errors)
- Empty or missing parameters
- Extremely large HTML payloads (max 10MB)
- Malformed HTML content
- Missing or incomplete extraction data
- SSL certificate issues
- Redirects (followed appropriately)

## Performance

The server is optimized for I/O-bound operations with:
- Efficient worker pool management
- Appropriate timeout settings for network operations
- Memory limits sufficient for large HTML documents
- Opcache enabled for production

## Dependencies

- PHP 8.2+
- j0k3r/graby: Content extraction
- j0k3r/graby-site-config: Site-specific configurations
- j0k3r/php-readability: Readability enhancement
- Slim Framework 4: Minimal PSR-compliant framework
- Monolog: Logging

## Code Quality

This project uses several tools to maintain code quality:

### PHPStan

Static analysis tool for finding bugs in code without running it.

```bash
vendor/bin/phpstan analyse
```

Configuration: `.phpstan.neon` (Level 8 - strictest)

### PHP-CS-Fixer

Automatically fixes code style issues to follow PSR-12 standards.

```bash
vendor/bin/php-cs-fixer fix
```

Configuration: `.php-cs-fixer.php`

### Running All Quality Checks

```bash
# Install dependencies
composer install

# Run static analysis
vendor/bin/phpstan analyse

# Fix code style
vendor/bin/php-cs-fixer fix

# Run tests
vendor/bin/phpunit
```

## License

MIT. See [LICENSE](LICENSE).
