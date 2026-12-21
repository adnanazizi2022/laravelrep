# Local Identity OCR

This service extracts text and image-quality metadata from identity documents for Admin review. It does not match identities, determine authenticity, or return an approval/rejection decision. A human Admin remains responsible for the final outcome.

## Runtime

Install Python 3.11 or newer, Tesseract OCR, and the `eng`, `fas`, and `pus` Tesseract language data. On Windows, set `TESSERACT_CMD` to the installed `tesseract.exe` path if it is not on `PATH`; set `TESSERACT_LANGUAGES` to the installed languages joined with `+` if your language packs differ.

From this directory, create and activate a virtual environment, install `requirements.txt`, then start the service bound to loopback only:

```powershell
python -m venv .venv
.\.venv\Scripts\Activate.ps1
python -m pip install -r requirements.txt
$env:IDENTITY_OCR_TOKEN = (python -c "import secrets; print(secrets.token_urlsafe(48))")
python -m uvicorn app:app --host 127.0.0.1 --port 8090
```

Keep the token in the service process environment or a secret manager. Do not put it in source control or expose it in logs. The service rejects tokens shorter than 32 characters and accepts uploads only from an authenticated request. It has no document persistence or public API documentation endpoint.

## Laravel Worker

Set these process/deployment values for the Laravel web and worker processes using a secret manager or protected environment configuration:

```text
IDENTITY_OCR_ENABLED=true
IDENTITY_OCR_URL=http://127.0.0.1:8090
IDENTITY_OCR_TOKEN=<same secret as the OCR service>
```

Run the Laravel worker for the analysis queue:

```powershell
php artisan queue:work --queue=identity-analysis,default --tries=3 --timeout=60
```

Uploads are queued only when OCR is enabled and a token is present. Laravel sends the stored private file to a literal loopback address, refuses redirects, validates the response, and stores the OCR result encrypted. The analysis table migration must be reviewed and applied through the project’s approved database process before enabling the queue. No migration is run by starting either service.

## Tests

```powershell
python -m pytest
```
