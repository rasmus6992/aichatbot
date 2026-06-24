# AI Document Chatbot

A self-hosted, category-based AI chatbot built with **PHP, MySQL, Vanilla JavaScript, Tailwind CSS, and the OpenAI API**.

Administrators can create knowledge categories and upload `.txt` or text-based `.pdf` documents. The application extracts and stores readable text in MySQL. Website visitors select a category and ask questions through an embeddable floating chat widget. The backend retrieves the most relevant document sections and instructs the model to answer only from the uploaded content.

> This project uses a lightweight lexical RAG workflow. It does not require a vector database for small and medium document collections.

---

## Table of contents

- [Features](#features)
- [How it works](#how-it-works)
- [Architecture](#architecture)
- [Technology stack](#technology-stack)
- [Project structure](#project-structure)
- [Database structure](#database-structure)
- [Requirements](#requirements)
- [Installation](#installation)
- [Environment configuration](#environment-configuration)
- [Creating the admin user](#creating-the-admin-user)
- [Using the admin panel](#using-the-admin-panel)
- [Embedding the chat widget](#embedding-the-chat-widget)
- [API reference](#api-reference)
- [PDF extraction workflow](#pdf-extraction-workflow)
- [Rate limiting](#rate-limiting)
- [Security](#security)
- [Privacy and stored data](#privacy-and-stored-data)
- [Production deployment](#production-deployment)
- [Troubleshooting](#troubleshooting)
- [Known limitations](#known-limitations)
- [Suggested improvements](#suggested-improvements)
- [Publishing on GitHub](#publishing-on-github)

---

## Features

### Admin panel

- Secure session-based administrator login
- Password hashing with PHP `password_hash()` and `password_verify()`
- Create and delete document categories
- Upload `.txt` and `.pdf` files
- Assign each document to a category
- Preview extracted document text
- Delete documents
- Automatic category deletion cascade for linked documents
- CSRF protection on admin write operations
- Responsive interface styled with Tailwind CSS

### Document processing

- Direct UTF-8 text extraction from `.txt` files
- Browser-side PDF extraction with PDF.js
- Server-side `pdftotext` fallback when available
- Bundled lightweight PHP PDF parser as a final fallback
- MIME type, extension, file size, hash, and readability validation
- Duplicate document prevention within the same category
- Extracted text stored directly in `documents.file_text_content`
- Rejection of binary, compressed, unreadable, encrypted, or empty content

### Chat and RAG

- Floating chatbot button at the bottom-right corner
- Responsive popup chat window
- Shadow DOM isolation to reduce conflicts with the host website
- Dynamic category dropdown loaded from the API
- Category-specific document retrieval
- Document chunking and lexical relevance ranking
- Configurable context size and number of retrieved chunks
- Strict prompt grounding
- Exact fallback response when the answer is not present
- OpenAI Chat Completions integration through PHP cURL
- No dependency on a vector database

### API and security

- Prepared PDO statements
- JSON API validation
- CORS origin allowlist
- Rolling per-IP request limit
- Trusted reverse-proxy support
- Safe HTML output escaping
- Secure session cookie settings
- Security response headers
- Raw questions are not stored in the database
- Question hashes and usage metadata are stored for audit and rate limiting

---

## How it works

### Document upload flow

1. An administrator signs in.
2. The administrator creates a category, such as `HR Policies` or `Product Support`.
3. A `.txt` or `.pdf` document is selected and assigned to the category.
4. TXT files are read directly by PHP.
5. PDF files are processed in the administrator's browser using PDF.js.
6. The extracted text is displayed as a preview.
7. PHP validates the uploaded file and the extracted text.
8. Readable text is normalized and stored in MySQL.
9. The original uploaded file is not permanently stored by the application.

### Question-answering flow

1. A visitor opens the floating chat widget.
2. The visitor selects a category.
3. The widget sends the selected category ID and question to `api/chat.php`.
4. The API validates the request and checks the IP rate limit.
5. Documents belonging to the selected category are loaded.
6. `DocumentRetriever` splits document text into chunks.
7. Chunks are scored using question terms and exact phrase matching.
8. The highest-ranked chunks are combined up to the configured context limit.
9. The selected context and question are sent to OpenAI.
10. The model is instructed to use only the supplied context.
11. The final answer is returned as JSON and displayed in the widget.

The strict system instruction is:

```text
You are a strict assistant. Answer the user's question ONLY using the provided context. If the answer cannot be found in the context, reply exactly with: 'I am sorry, but I cannot find that information in the provided documents.' Do not use any outside knowledge.
```

---

## Architecture

```mermaid
flowchart TD
    A[Administrator] --> B[Admin Panel]
    B --> C[Create Category]
    B --> D[Upload TXT or PDF]
    D --> E{File Type}
    E -->|TXT| F[PHP Text Reader]
    E -->|PDF| G[Browser PDF.js Extraction]
    G --> H[Server Validation]
    F --> H
    H --> I[(MySQL Documents Table)]

    J[Website Visitor] --> K[Floating Chat Widget]
    K --> L[Categories API]
    K --> M[Chat API]
    M --> N[IP Rate Limiter]
    N --> O[Document Retriever]
    I --> O
    O --> P[Relevant Context Chunks]
    P --> Q[OpenAI Chat Completions API]
    Q --> R[Grounded Answer]
    R --> K
```

---

## Technology stack

| Layer | Technology |
|---|---|
| Backend | PHP 8.1+ |
| Database | MySQL 8 / compatible MariaDB |
| Database access | PDO with prepared statements |
| AI integration | OpenAI Chat Completions API |
| HTTP client | Native PHP cURL |
| Admin UI | HTML5 and Tailwind CSS CDN |
| Widget | Vanilla JavaScript and Shadow DOM |
| PDF extraction | PDF.js in browser, `pdftotext` fallback, bundled PHP fallback |
| Configuration | `.env` file |
| Authentication | PHP sessions and password hashing |

---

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
│   ├── upload.php
│   └── view_document.php
│
├── api/
│   ├── categories.php
│   └── chat.php
│
├── assets/
│   └── js/
│       └── widget.js
│
├── config/
│   └── bootstrap.php
│
├── database/
│   ├── admin_user.sql
│   └── schema.sql
│
├── scripts/
│   └── create_admin.php
│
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
│
├── storage/
│   └── logs/
│       └── .gitkeep
│
├── vendor/
│   ├── autoload.php
│   ├── dotenv/
│   ├── composer/
│   └── smalot/
│
├── .env.example
├── .gitignore
├── .htaccess
├── composer.json
├── FIX-PDF-EXTRACTION.txt
├── INSTALL-NO-COMPOSER.txt
├── index.php
└── README.md
```

---

## Database structure

### `admin_users`

Stores administrator credentials and login metadata.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `username` | Unique administrator username |
| `password_hash` | Secure PHP password hash |
| `is_active` | Enables or disables the account |
| `last_login_at` | Last successful login time |
| `created_at` | Record creation time |
| `updated_at` | Last update time |

### `categories`

Stores chatbot knowledge categories.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `name` | Category display name |
| `slug` | Unique URL-friendly value |
| `created_at` | Record creation time |
| `updated_at` | Last update time |

### `documents`

Stores uploaded document metadata and extracted text.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `category_id` | Linked category |
| `original_filename` | Sanitized original filename |
| `mime_type` | Detected MIME type |
| `file_extension` | `txt` or `pdf` |
| `file_size` | Original file size in bytes |
| `file_sha256` | SHA-256 file fingerprint |
| `file_text_content` | Extracted readable document text |
| `created_at` | Upload time |
| `updated_at` | Last update time |

The combination of `category_id` and `file_sha256` is unique, preventing the same file from being uploaded twice to the same category.

### `chat_requests`

Stores rate-limit and request metadata.

| Column | Purpose |
|---|---|
| `id` | Primary key |
| `ip_address` | Client IP address |
| `category_id` | Selected category |
| `question_hash` | SHA-256 hash of the question |
| `status` | `pending`, `completed`, or `failed` |
| `answer_chars` | Answer length |
| `openai_request_id` | OpenAI response identifier when available |
| `prompt_tokens` | Input token usage when returned by the API |
| `completion_tokens` | Output token usage when returned by the API |
| `requested_at` | Request time |
| `completed_at` | Completion or failure time |

---

## Requirements

### Required

- PHP 8.1 or newer
- MySQL 8.0 or compatible MariaDB version
- HTTPS for production use
- An OpenAI API key
- A modern browser for the admin PDF extraction process

### Required PHP extensions

- `curl`
- `fileinfo`
- `json`
- `mbstring`
- `pdo`
- `pdo_mysql`
- `zlib`

You can view active extensions with:

```bash
php -m
```

### Optional server package

`pdftotext` from Poppler improves server-side PDF extraction when browser extraction is unavailable.

Ubuntu or Debian:

```bash
sudo apt-get update
sudo apt-get install poppler-utils
```

---

## Installation

## Option A: shared hosting or server without Composer

This build is distributed with a self-contained `vendor/` folder.

1. Upload the complete project folder to the server.
2. Do not remove the included `vendor/` directory.
3. Do not run `composer install` on the server for this bundled build.
4. Create a MySQL database.
5. Import `database/schema.sql`.
6. Copy `.env.example` to `.env`.
7. Add the database and OpenAI configuration.
8. Create or reset the administrator account.
9. Open `/admin/login.php`.

Example folder location:

```text
public_html/ai-document-chatbot/
```

Example application URL:

```text
https://example.com/ai-document-chatbot
```

## Option B: command-line server deployment

```bash
git clone YOUR_REPOSITORY_URL ai-document-chatbot
cd ai-document-chatbot
cp .env.example .env
mysql -u root -p < database/schema.sql
php scripts/create_admin.php admin "Use-A-Long-Random-Password"
```

> The current release uses a bundled compatibility `vendor/` directory. When `/vendor/` is ignored in Git, attach the complete deployment ZIP to GitHub Releases or include a documented dependency-installation process before expecting a source-only clone to run.

---

## Environment configuration

Copy the example file:

```bash
cp .env.example .env
```

Configure the values:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://chatbot.example.com
APP_TIMEZONE=Asia/Kolkata
SESSION_NAME=ai_chatbot_admin

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ai_document_chatbot
DB_USERNAME=chatbot_user
DB_PASSWORD=replace-with-a-strong-password
DB_CHARSET=utf8mb4

OPENAI_API_KEY=sk-your-openai-api-key
OPENAI_MODEL=gpt-4o-mini
OPENAI_TIMEOUT_SECONDS=45
OPENAI_MAX_OUTPUT_TOKENS=500

RATE_LIMIT_MAX=30
RATE_LIMIT_WINDOW_HOURS=24

MAX_UPLOAD_BYTES=10485760
MAX_DOCUMENT_CHARS=5000000
MAX_CONTEXT_CHARS=50000
RETRIEVAL_CHUNK_CHARS=1800
RETRIEVAL_TOP_CHUNKS=18

ALLOWED_ORIGINS=https://www.example.com,https://example.com
TRUSTED_PROXIES=
```

### Configuration reference

| Variable | Default | Description |
|---|---:|---|
| `APP_ENV` | `production` | Application environment |
| `APP_DEBUG` | `false` | Shows internal error details when enabled |
| `APP_URL` | — | Public base URL of the chatbot installation |
| `APP_TIMEZONE` | `Asia/Kolkata` | PHP application timezone |
| `SESSION_NAME` | `ai_chatbot_admin` | Admin session cookie name |
| `DB_HOST` | `127.0.0.1` | Database host |
| `DB_PORT` | `3306` | Database port |
| `DB_DATABASE` | `ai_document_chatbot` | Database name |
| `DB_USERNAME` | — | Restricted database username |
| `DB_PASSWORD` | — | Database password |
| `DB_CHARSET` | `utf8mb4` | Database character set |
| `OPENAI_API_KEY` | — | OpenAI API secret key |
| `OPENAI_MODEL` | `gpt-4o-mini` | Model used by the current code |
| `OPENAI_TIMEOUT_SECONDS` | `45` | Maximum API request duration |
| `OPENAI_MAX_OUTPUT_TOKENS` | `500` | Maximum model output tokens |
| `RATE_LIMIT_MAX` | `30` | Maximum questions per IP in the window |
| `RATE_LIMIT_WINDOW_HOURS` | `24` | Rolling rate-limit window |
| `MAX_UPLOAD_BYTES` | `10485760` | Maximum uploaded file size, 10 MB |
| `MAX_DOCUMENT_CHARS` | `5000000` | Maximum extracted characters per document |
| `MAX_CONTEXT_CHARS` | `50000` | Maximum context characters sent to the model |
| `RETRIEVAL_CHUNK_CHARS` | `1800` | Approximate document chunk size |
| `RETRIEVAL_TOP_CHUNKS` | `18` | Maximum number of ranked chunks selected |
| `ALLOWED_ORIGINS` | — | Comma-separated exact widget origins |
| `TRUSTED_PROXIES` | empty | Exact proxy IPs allowed to provide forwarded client IPs |

### CORS configuration

Use exact origins without paths:

```dotenv
ALLOWED_ORIGINS=https://example.com,https://www.example.com
```

Correct:

```text
https://example.com
```

Incorrect:

```text
https://example.com/some-page
```

Using `*` permits every website to call the public APIs. This is not recommended unless the widget is intentionally public to all domains.

### Trusted proxy configuration

By default, the application uses `REMOTE_ADDR`.

When the application is behind a known reverse proxy, add only the immediate proxy's exact IP:

```dotenv
TRUSTED_PROXIES=127.0.0.1,10.0.0.10
```

Do not trust forwarded IP headers from arbitrary clients.

---

## Creating the admin user

### Recommended method

Run:

```bash
php scripts/create_admin.php admin "Your-Long-Random-Password"
```

Running the same command again for an existing username resets the password and activates the account.

### Without SSH access

Generate a password hash locally on any computer with PHP:

```bash
php -r "echo password_hash('Your-Long-Random-Password', PASSWORD_DEFAULT), PHP_EOL;"
```

Then insert the generated hash through phpMyAdmin:

```sql
INSERT INTO admin_users (username, password_hash, is_active)
VALUES ('admin', 'PASTE_GENERATED_HASH_HERE', 1)
ON DUPLICATE KEY UPDATE
    password_hash = VALUES(password_hash),
    is_active = 1;
```

### Important GitHub security note

Do not publish a known production administrator password.

Before pushing a public repository:

- Remove any real admin password or credential from documentation.
- Remove or replace the ready-account `INSERT` block in `database/schema.sql`.
- Never commit `.env`.
- Rotate the OpenAI API key if it was ever exposed.

---

## Using the admin panel

Open:

```text
https://chatbot.example.com/admin/login.php
```

### Create a category

1. Sign in.
2. Enter a category name.
3. Submit the category form.
4. The application generates a unique slug.

### Upload a TXT document

1. Open **Upload document**.
2. Select a category.
3. Choose a `.txt` file.
4. Submit the form.
5. PHP validates and stores the text.

### Upload a PDF document

1. Open **Upload document**.
2. Select a category.
3. Choose a `.pdf` file.
4. Click **Extract and save document**.
5. Wait while the browser extracts each PDF page.
6. Confirm that the preview contains readable text.
7. The form submits the original file and extracted text to PHP.
8. PHP performs final validation before storing it.

### Verify stored text

Click the uploaded document name on the dashboard. Confirm that the database content is readable and not compressed or binary text.

---

## Embedding the chat widget

Paste the following immediately before the closing `</body>` tag of the website where the chatbot should appear:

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

For a chatbot installed inside a subfolder:

```html
<script
  src="https://example.com/ai-document-chatbot/assets/js/widget.js"
  data-base-url="https://example.com/ai-document-chatbot"
  data-title="Ask us anything"
  data-greeting="Choose a topic and ask your question."
  data-accent="#2563eb"
  defer>
</script>
```

### Widget attributes

| Attribute | Required | Description |
|---|---|---|
| `src` | Yes | Full URL to `assets/js/widget.js` |
| `data-base-url` | Recommended | Base URL used for API requests |
| `data-title` | No | Chat window title |
| `data-greeting` | No | Initial message shown to visitors |
| `data-accent` | No | Six-digit hexadecimal accent color |

The widget:

- Appears at the bottom-right of the page
- Uses a high `z-index`
- Uses Shadow DOM to isolate styles
- Switches to a near-fullscreen panel on small screens
- Escapes response text by rendering with `textContent`
- Allows only one widget instance per page

The domain hosting the widget must be added to `ALLOWED_ORIGINS`.

---

## API reference

## `GET /api/categories.php`

Returns categories containing at least one document.

### Example response

```json
{
  "categories": [
    {
      "id": 1,
      "name": "HR Policies",
      "document_count": 2
    }
  ]
}
```

## `POST /api/chat.php`

### Headers

```http
Content-Type: application/json
```

### Request body

```json
{
  "category_id": 1,
  "message": "How many annual leave days are available?"
}
```

### Success response

```json
{
  "answer": "Employees receive 18 annual leave days.",
  "remaining": 29,
  "category": "HR Policies"
}
```

### Not-found answer

When the information is not present in the retrieved context:

```json
{
  "answer": "I am sorry, but I cannot find that information in the provided documents.",
  "remaining": 28,
  "category": "HR Policies"
}
```

### Rate-limit response

HTTP status: `429`

```json
{
  "error": "Rate limit exceeded. Maximum 30 questions per day.",
  "remaining": 0
}
```

### Common API status codes

| Status | Meaning |
|---:|---|
| `200` | Request completed |
| `204` | CORS preflight accepted |
| `403` | Origin is not allowed |
| `404` | Category does not exist |
| `405` | HTTP method not allowed |
| `415` | Request is not JSON |
| `422` | Invalid category, empty question, missing documents, or invalid input |
| `429` | Rate limit exceeded |
| `502` | OpenAI or internal upstream request failed |

Questions are limited to 1,000 characters.

---

## PDF extraction workflow

The PDF extraction process is designed to prevent compressed PDF bytes from being stored as document text.

### Primary method: browser PDF.js

The admin upload page dynamically loads PDF.js from a CDN and extracts text page by page. The administrator sees:

- Current page extraction status
- Character count
- Readable text preview

The extracted text is submitted in a hidden form field and validated again by PHP.

### Server fallback order

When browser-extracted text is unavailable, PHP attempts:

1. `pdftotext`, when installed and executable
2. The bundled lightweight PHP parser
3. A readable-text validation check

### Scanned PDFs

Image-only PDFs do not contain selectable text and require OCR before upload.

Possible workflow:

1. Run OCR using Adobe Acrobat, Google Drive, Microsoft Lens, OCRmyPDF, or another OCR tool.
2. Save the searchable PDF or export it as TXT.
3. Upload the OCR-processed version.

### CDN access requirement

The administrator's browser needs internet access to load PDF.js from jsDelivr or unpkg. If both CDNs are blocked, upload a TXT version or host PDF.js locally and update the URLs in `admin/upload.php`.

---

## Rate limiting

The public chat endpoint uses a rolling per-IP limit.

Default policy:

```text
30 questions per IP address within the previous 24 hours
```

Implementation details:

- The window is rolling, not reset at midnight.
- The request is reserved before calling OpenAI.
- MySQL named locks reduce the chance of parallel requests bypassing the limit.
- Requests are stored in `chat_requests`.
- Failed requests remain counted because they consumed a reserved request slot.
- The API returns the remaining count after a successful reservation.

Configure it through:

```dotenv
RATE_LIMIT_MAX=30
RATE_LIMIT_WINDOW_HOURS=24
```

Optional cleanup query:

```sql
DELETE FROM chat_requests
WHERE requested_at < UTC_TIMESTAMP() - INTERVAL 90 DAY;
```

Run it through a scheduled task only if historical request metadata is no longer required.

---

## Security

Implemented controls include:

- PDO prepared statements
- CSRF tokens for admin write actions
- PHP password hashing
- Session ID regeneration after login
- Secure, HTTP-only, SameSite session cookies
- File extension and MIME validation
- Upload size restrictions
- Binary TXT detection
- PDF readability validation
- Filename sanitization
- HTML escaping in the admin interface
- `textContent` rendering in the widget
- CORS allowlist
- Trusted proxy restrictions
- HTTP security headers
- Direct-access protection through `.htaccess`
- Duplicate document hashing
- Short delay after failed login attempts

### Security headers

The application sends:

```text
X-Content-Type-Options: nosniff
X-Frame-Options: SAMEORIGIN
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: geolocation=(), microphone=(), camera=()
```

### Secrets

Never commit:

- `.env`
- OpenAI API keys
- Database passwords
- Real admin passwords
- Production backups

---

## Privacy and stored data

The application stores:

- Administrator account information
- Category names
- Document metadata
- Extracted document text
- Client IP address for rate limiting
- SHA-256 hash of each question
- Request status
- Answer length
- OpenAI request ID when available
- Token usage when returned by OpenAI

The application does not intentionally store:

- Raw visitor questions
- Full chatbot answers
- Original uploaded documents after processing
- Browser cookies for public visitors

Document context and visitor questions are sent to the configured OpenAI API endpoint when a chat request is made. Review your data-handling obligations before uploading confidential, personal, financial, legal, or regulated information.

---

## Production deployment

### Apache

The included `.htaccess`:

- Disables directory listing
- Blocks direct access to internal folders
- Blocks dotfiles, Composer metadata, and the README

Ensure Apache allows overrides:

```apache
<Directory /var/www/ai-document-chatbot>
    AllowOverride All
    Require all granted
</Directory>
```

### Nginx example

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

Adjust the PHP-FPM socket for your server.

### PHP upload settings

Ensure PHP limits are equal to or larger than `MAX_UPLOAD_BYTES`:

```ini
upload_max_filesize = 12M
post_max_size = 14M
max_execution_time = 120
memory_limit = 256M
```

### File permissions

Typical Linux permissions:

```bash
find . -type d -exec chmod 755 {} \;
find . -type f -exec chmod 644 {} \;
chmod 600 .env
```

### Database user

Use a restricted database account:

```sql
CREATE USER 'chatbot_user'@'localhost'
IDENTIFIED BY 'replace-with-a-long-random-password';

GRANT SELECT, INSERT, UPDATE, DELETE
ON ai_document_chatbot.*
TO 'chatbot_user'@'localhost';

FLUSH PRIVILEGES;
```

### Production checklist

- [ ] Set `APP_ENV=production`
- [ ] Set `APP_DEBUG=false`
- [ ] Use HTTPS
- [ ] Use a restricted database account
- [ ] Add exact widget domains to `ALLOWED_ORIGINS`
- [ ] Configure trusted proxy IPs only when required
- [ ] Replace any bundled bootstrap admin account
- [ ] Protect `.env`
- [ ] Confirm `/vendor`, `/src`, `/database`, and `/config` are not publicly accessible
- [ ] Confirm outbound HTTPS access to the OpenAI API
- [ ] Confirm PHP cURL and PDO extensions are enabled
- [ ] Confirm PDF extraction produces readable text
- [ ] Back up the MySQL database
- [ ] Monitor OpenAI usage and costs
- [ ] Configure log rotation and database retention

---

## Troubleshooting

### The floating icon does not appear

Check that the script URL works directly:

```text
https://chatbot.example.com/assets/js/widget.js
```

Also confirm:

- The script is placed after the page body exists or uses `defer`
- `data-base-url` points to the correct folder
- No browser extension is blocking the script
- The host page does not have a Content Security Policy blocking external scripts

### Categories are unavailable

Open:

```text
https://chatbot.example.com/api/categories.php
```

Confirm that:

- It returns JSON
- At least one category contains a document
- The host website origin exists in `ALLOWED_ORIGINS`
- The browser console does not show a CORS error

### Every answer says information cannot be found

Check the stored document text from the admin dashboard.

The content must be readable language. It must not look like compressed bytes, random symbols, or strings such as:

```text
ZZµº...
```

Resolution:

1. Delete the corrupted document.
2. Upload the original PDF again.
3. Wait for browser extraction to complete.
4. Verify the extracted text preview.
5. Click the filename after upload and confirm readable text is stored.
6. Ask the question again using the correct category.

Also confirm that the answer actually exists in the uploaded documents. The chatbot is intentionally prevented from using outside knowledge.

### PDF extraction library cannot load

The browser may not be able to reach jsDelivr or unpkg.

Solutions:

- Check browser internet access
- Allow the CDN in the site's Content Security Policy
- Upload a TXT version
- Host PDF.js locally and update `admin/upload.php`

### Scanned PDF produces no text

Run OCR before uploading. The application does not perform OCR.

### Upload is rejected even though the file is small

Increase:

- PHP `upload_max_filesize`
- PHP `post_max_size`
- Nginx `client_max_body_size`, when applicable
- Application `MAX_UPLOAD_BYTES`

### OpenAI request fails

Confirm:

- `OPENAI_API_KEY` is correct
- The server has outbound HTTPS access
- PHP cURL is enabled
- The API account can use the configured model
- `OPENAI_MODEL` is valid for the account
- The server clock and SSL certificates are correct

Temporarily enable debugging only in a protected environment:

```dotenv
APP_DEBUG=true
```

Set it back to `false` immediately after diagnosing the problem.

### Rate limit is reached unexpectedly

The limit is rolling and counts requests reserved before the OpenAI call, including failed requests.

Inspect recent records:

```sql
SELECT ip_address, status, requested_at
FROM chat_requests
ORDER BY requested_at DESC
LIMIT 100;
```

### Wrong IP address behind a proxy

Set the exact immediate proxy IP in `TRUSTED_PROXIES`. Do not add public visitor IP ranges.

### Duplicate document error

The same SHA-256 file cannot be uploaded twice to one category. Delete the existing record first or upload an updated file.

### Database text displays incorrectly

Confirm that:

- The database and tables use `utf8mb4`
- `DB_CHARSET=utf8mb4`
- The source TXT file is UTF-8 or a supported legacy encoding

---

## Known limitations

- Retrieval uses lexical term matching, not embeddings.
- The system does not perform OCR.
- The current UI supports a single administrator role level.
- The widget does not keep a server-side conversation history.
- Answers are not streamed token by token.
- PDF.js is loaded from external CDNs in the current admin upload page.
- Very large document collections may become slower because category documents are loaded and ranked per request.
- Document updates require deleting and re-uploading the file.
- There is no built-in API key usage dashboard.
- The current public API uses IP-based limits rather than authenticated visitor accounts.

---

## Suggested improvements

Possible next versions:

- OpenAI embeddings and vector search
- MySQL vector support, PostgreSQL with pgvector, Pinecone, Weaviate, or Qdrant
- Pre-generated document chunks stored in a separate table
- Background processing queue for large documents
- Local PDF.js assets instead of CDN imports
- OCR support for scanned files
- Multiple administrator roles and permissions
- Admin password-change screen
- OpenAI usage dashboard
- Per-category custom system instructions
- Source citations in chatbot responses
- Streaming responses
- Multi-language retrieval improvements
- Conversation history and session context
- CAPTCHA or visitor authentication
- Domain-specific rate limits
- Redis-based distributed rate limiting
- Automated tests and CI/CD pipeline

---

## Publishing on GitHub

Recommended repository hygiene:

```gitignore
/vendor/
/.env
/storage/logs/*.log
!/storage/logs/.gitkeep
.DS_Store
Thumbs.db
```

Before pushing:

1. Remove all real secrets.
2. Replace any known bootstrap admin credentials.
3. Keep `.env.example` with placeholders only.
4. Add screenshots to a `docs/screenshots/` folder if desired.
5. Add a license appropriate for your intended use.
6. Attach the complete no-Composer deployment ZIP to GitHub Releases if `vendor/` is excluded from source control.
7. Document any changes to the OpenAI model or API payload.

Suggested repository description:

```text
Self-hosted document-grounded AI chatbot built with PHP, MySQL, OpenAI, PDF.js, Tailwind CSS, and Vanilla JavaScript. Includes category-based RAG, admin uploads, strict context-only answers, rate limiting, and an embeddable floating widget.
```

Suggested topics:

```text
php mysql openai chatbot rag pdfjs tailwindcss vanilla-javascript ai-chatbot document-chatbot shared-hosting
```

---

## Disclaimer

This project is a production-oriented starter and should be reviewed against your own security, privacy, compliance, scalability, and data-retention requirements before public or commercial deployment.

