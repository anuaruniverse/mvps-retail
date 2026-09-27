# Changelog

## 0.1.0 — 2026-09-28

Phase 0 — Foundation:
- Laravel 12, Blade, Tailwind CSS, Alpine.js; production build в репозитории.
- Русский landing, регистрация/вход/выход и адаптивное рабочее пространство.
- Companies, DB roles и permissions; atomic registration, hashed passwords, CSRF и auth throttling.
- Tenant context до model binding, fail-closed Company scope, CompanyPolicy и tenant trait для будущих модулей.
- Company profile, блокировка inactive tenants и изменений demo settings.
- Роль Super Admin и интерактивная CLI-команда создания без встроенных credentials.
- 17 tests, 63 assertions; PHP 8.3 / SQLite. Проверка MySQL/Plesk остаётся для целевого окружения.
- MASTER_SPEC сохранён без изменений; инструкции установки и PS.kz deployment.

Дальше: Phase 1 — categories, brands, products, variants, images, barcode.
