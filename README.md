# MVPs Retail

**Весь магазин. Одна система.** Управленческая SaaS-система для fashion retail в Казахстане.

Реализован **Phase 0 — Foundation** из [MASTER_SPEC.md](MASTER_SPEC.md). Регистрация создаёт компанию и владельца в одной транзакции. Доступны вход, выход, рабочее пространство, защищённый обзор и редактирование компании. Интерфейс на русском, Blade + Tailwind CSS + Alpine.js. Следующий этап — каталог товаров (Phase 1).

Продажи, склад, аналитика, публичное демо и AI ещё не реализованы. Dashboard показывает отсутствие данных, без вымышленных KPI. Super Admin можно создать CLI-командой; панели управления SaaS и сброса демо будут реализованы позже.

## Требования

- PHP 8.2+ и расширения Laravel, PDO MySQL; для тестов — PDO SQLite.
- Composer 2; MySQL/MariaDB для production.
- Node.js 20.19+ или 22.12+ и npm **только для сборки assets**.
- Document Root: `public/`. Redis, Docker и постоянно работающие workers не нужны.

## Установка

```sh
composer install
cp .env.example .env
php artisan key:generate
```

Настройте `DB_*` в `.env`, создайте пустую MySQL-базу. Затем:

```sh
php artisan migrate --seed
npm ci
npm run build
php artisan serve
```

Откройте http://localhost:8000 и зарегистрируйте компанию. Предустановленных паролей и пользователей нет. Повторный запуск `RolePermissionSeeder` восстанавливает стандартные наборы прав — не используйте его поверх изменённых прав без необходимости.

Для локального запуска без MySQL можно указать `DB_CONNECTION=sqlite`, абсолютный путь файла в `DB_DATABASE` и создать этот файл до миграции. `.env` и SQLite-базы исключены из Git. Рабочее окружение этого проекта уже настроено локально на SQLite; шаблон `.env.example` рассчитан на MySQL.

```sh
php artisan retail:create-super-admin
```

Команда интерактивно запросит имя, email и скрытый пароль. Такой пользователь не входит в tenant-пространство и не получает автоматический обход tenant isolation.

## Проверки

```sh
php artisan test
vendor/bin/pint --test
composer validate --strict
npm run build
```

Feature-тесты проверяют регистрацию и запрет передачи привилегий, вход/выход, throttling, права, IDOR, приостановленную компанию, защиту demo settings и очистку контекста между запросами. TenantModelTest проверяет общий trait для будущих business-моделей.

## Архитектура и границы безопасности

- Один пользователь принадлежит одной компании; `company_id` и `role_id` не принимаются из публичных форм.
- `TenantContext` — scoped binding; middleware определяет компанию из авторизованного пользователя и очищает контекст в `finally`. Выполняется до route model binding.
- Company имеет global scope: без tenant контекста запрос не возвращает данные. CompanyPolicy отдельно проверяет принадлежность и permission.
- Роли и permissions находятся в БД; доступ проверяется по permission, без сравнений названий ролей.
- Будущие tenant-модели используют `BelongsToCompany`: фильтрация чтения, проверка создания и запрет переназначения владельца. Для CLI/seed/scheduler устанавливайте контекст явно и очищайте его в `finally`.
- User, Role и Permission — инфраструктура авторизации, без tenant global scope. Будущие административные запросы пользователей обязаны фильтровать `company_id` и иметь policy. Прямые SQL/bulk updates обходят model events: никогда не используйте их для изменения владения tenant.
- `withoutGlobalScopes()` допустим только в явно проверенном системном коде. Super Admin не отключает scopes автоматически.
- Схема UTC для timestamps, пользовательский timezone компании — Asia/Almaty. Валюта KZT.
- Production assets включены в Git; серверу нужен только PHP. `.env`, vendor, node_modules и пользовательские данные не включены.

## Статус проверки

Phase 0 проверен на PHP 8.3, SQLite и Node.js 22. MySQL/MariaDB и PS.kz/Plesk требуют отдельной проверки в целевом окружении. Публикация на mvps.kz не выполнялась. Полное demo dataset и DemoDataConsistencyTest запланированы на Phase 8.

Инструкция: [DEPLOYMENT.md](DEPLOYMENT.md). История: [CHANGELOG.md](CHANGELOG.md).
