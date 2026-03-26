# Attendance Operations Sample

Public-safe code sample of a PHP attendance platform with admin authentication, QR/NFC enrollment flows, and CSV export logic.

Included:
- representative `public/` screens and handlers
- JSON-style API endpoints under `public/api/`
- one schema migration
- Composer metadata and a placeholder env bootstrap

Quick start:
```bash
composer install
cp .env.example.php .env.php
php -S 127.0.0.1:8080 -t public
```

Notes:
- this export is intentionally partial and focuses on workflow and backend patterns
- real client data, private configuration, and internal deployment details were removed
