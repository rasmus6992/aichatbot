# Bundled vendor folder

This project includes a self-contained autoloader because some shared-hosting servers cannot run Composer.

It provides:

- PSR-4 loading for the project's `App\\` classes.
- A small `Dotenv\\Dotenv`-compatible `.env` loader.
- A lightweight `Smalot\\PdfParser\\Parser`-compatible PDF text extractor for common text-based PDFs.

No command is required on the server. Upload the complete project, including this `vendor` directory.

## PDF limitation

Image-only/scanned PDFs still require OCR. Complex PDFs that use custom embedded font encodings may also need the server's optional `pdftotext` utility. Plain `.txt` uploads are fully supported without external software.
