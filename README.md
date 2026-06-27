# AI Document Chatbot — PHP, MySQL and OpenAI

DEMO: https://rasmus6992.com/randomaistuff/aichatbot/


A category-based, document-grounded chatbot that can be embedded on another website with one script tag. Administrators create categories, upload `.txt` or text-based `.pdf` documents, and the application stores extracted text in MySQL. Visitors select a category and ask questions; the backend retrieves relevant document chunks and instructs the OpenAI model to answer only from that context.

## Features

- Secure admin login with PHP password hashing and session cookies
- Category creation and deletion
- TXT and PDF upload with extension, MIME, size and duplicate validation
- Raw extracted text stored in `documents.file_text_content`
- Bundled dependency-free PDF text extraction with optional `pdftotext` fallback
- Lightweight lexical RAG: category documents are chunked and ranked against the question
- Strict grounded system prompt and exact not-found fallback
- OpenAI Chat Completions integration using cURL
- Rolling per-IP limit of 30 accepted questions in 24 hours
- MySQL named locks to prevent parallel requests bypassing the limit
- Configurable CORS allowlist for third-party website embedding
- Floating, responsive, Shadow DOM chat widget
- Prepared SQL statements, CSRF protection, output escaping and trusted-proxy controls
- No raw user question is stored; request logs retain only a SHA-256 question hash

## Project structure

```text
ai-document-chatbot/
├── admin/
│   ├── _helpers.php
│   ├── delete_category.php
│   ├── delete_document.php
│   ├── index.php
│   ├── login.php
│   ├── logout.php
│   └── upload.php
├── api/
│   ├── categories.php
│   └── chat.php
├── assets/js/widget.js
├── config/bootstrap.php
├── database/schema.sql
├── scripts/create_admin.php
├── src/
│   ├── Auth.php
│   ├── Config.php
│   ├── Cors.php
│   ├── Database.php
│   ├── DocumentExtractor.php
│   ├── DocumentRetriever.php
│   ├── Http.php
│   ├── OpenAIClient.php
│   ├── RateLimiter.php
│   └── Security.php
├── storage/logs/.gitkeep
├── .env.example
├── .gitignore
├── .htaccess
├── vendor/
│   ├── autoload.php
│   ├── dotenv/
│   └── smalot/pdfparser/
├── composer.json
├── index.php
└── README.md
```

## Composer-free deployment

This package already contains a self-contained `vendor/` directory. Upload the complete project as-is; do not delete `vendor/`. No `composer install` command is required.

The bundled PDF extractor supports common text-based PDFs. Scanned/image-only PDFs require OCR, while unusually encoded PDFs may require the optional `pdftotext` utility on the server. `.txt` uploads work without any external parser.

## Requirements

- PHP 8.1 or newer
- MySQL 8.0 or MariaDB with compatible InnoDB features
- PHP extensions: `curl`, `fileinfo`, `json`, `mbstring`, `pdo`, `pdo_mysql`
- Optional system package: `pdftotext` from Poppler for PDF fallback extraction
- HTTPS in production

## Installation

### 1. Upload or clone the project

Place the project on the server, for example:

```bash
cd /var/www
unzip ai-document-chatbot.zip
cd ai-document-chatbot
```

### 2. Create the database

Import the schema with a privileged MySQL account:

```bash
mysql -u root -p < database/schema.sql
```

The schema creates a database named `ai_document_chatbot`. To use a different name, edit the first lines of `database/schema.sql` and set the same name in `.env`.

Create a restricted database user rather than using `root` from PHP:

```sql
CREATE USER 'chatbot_user'@'localhost' IDENTIFIED BY 'replace-with-a-strong-password';
GRANT SELECT, INSERT, UPDATE, DELETE ON ai_document_chatbot.* TO 'chatbot_user'@'localhost';
FLUSH PRIVILEGES;
```

### 3. Configure environment values

```bash
cp .env.example .env
```

Update at least:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://chatbot.example.com

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ai_document_chatbot
DB_USERNAME=chatbot_user
DB_PASSWORD=replace-with-a-strong-password

OPENAI_API_KEY=sk-your-key-here
OPENAI_MODEL=gpt-4o-mini

ALLOWED_ORIGINS=https://www.yourwebsite.com,https://yourwebsite.com
```

`ALLOWED_ORIGINS` must contain the exact origins where the widget will run. Use `*` only when the API is intentionally public to every website. The per-IP rate limit still applies, but an open CORS policy increases exposure.

### 4. Create the first admin user

Use a password with at least 12 characters:

```bash
php scripts/create_admin.php admin 'replace-with-a-long-random-password'
```

Running the same command for an existing username resets that user's password and activates the account.

### 5. Configure the web server

Point the site to the project directory. The included Apache `.htaccess` blocks direct access to source, configuration, database, script, storage and vendor paths. Ensure `AllowOverride All` is enabled.

Example Nginx restrictions:

```nginx
server {
    listen 443 ssl http2;
    server_name chatbot.example.com;
    root /var/www/ai-document-chatbot;
    index index.php;

    location ~ ^/(config|database|scripts|src|storage|vendor)(/|$) {
        deny all;
    }

    location ~ /\. {
        deny all;
    }

    location / {
        try_files $uri $uri/ =404;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }
}
```

Adjust the PHP-FPM socket for the installed PHP version.

### 6. Open the admin panel

Visit:

```text
https://chatbot.example.com/admin/login.php
```

Create a category, then upload one or more `.txt` or text-based `.pdf` files into it. The original upload is not permanently stored by this application; only metadata, SHA-256 and extracted text are saved in MySQL.

## Embed the widget

Paste this immediately before the closing `</body>` tag of the website where the chatbot should appear:

```html
<script
  src="https://chatbot.example.com/assets/js/widget.js"
  data-base-url="https://chatbot.example.com"
  data-title="Ask our documents"
  data-greeting="Select a category, then ask a question."
  data-accent="#4f46e5"
  defer>
</script>
```

Only `src` is mandatory when the script remains in the included folder structure. `data-base-url`, `data-title`, `data-greeting`, and `data-accent` are optional. `data-accent` should be a six-digit hexadecimal color.

Remember to add the host website's exact origin to `ALLOWED_ORIGINS`, then reload PHP-FPM if environment variables are cached by the server.

## API behavior

### `GET /api/categories.php`

Returns categories that contain at least one document:

```json
{
  "categories": [
    { "id": 1, "name": "HR Policies", "document_count": 2 }
  ]
}
```

### `POST /api/chat.php`

Request:

```json
{
  "category_id": 1,
  "message": "How many annual leave days are available?"
}
```

Success:

```json
{
  "answer": "Employees receive 18 annual leave days.",
  "remaining": 29,
  "category": "HR Policies"
}
```

Rate limit response:

```json
{
  "error": "Rate limit exceeded. Maximum 30 questions per day.",
  "remaining": 0
}
```

## RAG and grounding flow

1. The category ID is validated against MySQL.
2. All document text for that category is loaded.
3. `DocumentRetriever` splits text into configurable chunks.
4. Chunks are scored using question terms and exact-phrase matches.
5. The highest-ranked chunks are assembled up to `MAX_CONTEXT_CHARS`.
6. The context and question are sent to OpenAI with the strict system prompt.
7. The JSON answer is returned to the widget.

This is lightweight lexical retrieval, not vector embedding search. It works well for small and medium knowledge collections without an additional vector database. For very large collections, replace `DocumentRetriever` with embeddings plus a vector store while keeping the same strict grounding and API contract.

## Important configuration options

| Variable | Default | Purpose |
|---|---:|---|
| `RATE_LIMIT_MAX` | `30` | Maximum questions per IP in the rolling window |
| `RATE_LIMIT_WINDOW_HOURS` | `24` | Rolling window length |
| `MAX_UPLOAD_BYTES` | `10485760` | Maximum upload size, 10 MB |
| `MAX_DOCUMENT_CHARS` | `5000000` | Maximum extracted characters per document |
| `MAX_CONTEXT_CHARS` | `50000` | Maximum context sent to OpenAI |
| `RETRIEVAL_CHUNK_CHARS` | `1800` | Approximate chunk size |
| `RETRIEVAL_TOP_CHUNKS` | `18` | Maximum selected chunks |
| `OPENAI_TIMEOUT_SECONDS` | `45` | cURL request timeout |
| `OPENAI_MAX_OUTPUT_TOKENS` | `500` | Maximum answer tokens |
| `TRUSTED_PROXIES` | empty | Exact reverse-proxy IPs allowed to supply forwarded client IPs |

## PDF notes

- Normal text PDFs are parsed using `smalot/pdfparser`.
- If extraction fails and `pdftotext` is installed and executable, it is used as a fallback.
- Encrypted, malformed and image-only scanned PDFs may not produce text.
- Run OCR externally before uploading scanned documents.

On Debian or Ubuntu, the optional fallback can be installed with:

```bash
sudo apt-get install poppler-utils
```

## Security and production checklist

- Keep `.env` outside version control and rotate exposed API keys immediately.
- Serve only over HTTPS.
- Keep `APP_DEBUG=false` in production.
- Use an exact CORS origin allowlist.
- Configure `TRUSTED_PROXIES` only when requests pass through a known reverse proxy.
- Restrict database privileges to this database.
- Keep PHP and the bundled project code patched.
- Configure web-server upload limits consistently with `MAX_UPLOAD_BYTES`.
- Back up MySQL, especially the `documents.file_text_content` data.
- Monitor `chat_requests` for abuse and OpenAI usage for unexpected cost.
- Consider a scheduled cleanup if request logs do not need long retention:

```sql
DELETE FROM chat_requests WHERE requested_at < UTC_TIMESTAMP() - INTERVAL 90 DAY;
```

## Troubleshooting

**Categories do not load in the widget**  
Confirm the website origin is in `ALLOWED_ORIGINS`, inspect browser console CORS errors, and verify `/api/categories.php` returns JSON.

**Every OpenAI request fails**  
Confirm `OPENAI_API_KEY`, outbound HTTPS access, PHP cURL support, account billing and the configured model name.

**PDF reports no readable text**  
The PDF may be scanned, encrypted or malformed. Apply OCR or install `pdftotext` as a fallback.

**Incorrect client IP behind Cloudflare or a load balancer**  
Add only the immediate trusted proxy's exact IP to `TRUSTED_PROXIES`. Never trust `X-Forwarded-For` from arbitrary clients.

**Upload rejected even below the application limit**  
Increase PHP's `upload_max_filesize` and `post_max_size`, and the corresponding web-server body-size limit.
