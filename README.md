# MVPs Retail

**Весь магазин. Одна система.** Управленческая SaaS-система для fashion retail в Казахстане.

Реализованы **Phase 0 — Foundation** и **Phase 1 — Catalog** из [MASTER_SPEC.md](MASTER_SPEC.md). Регистрация создаёт компанию и владельца в одной транзакции. Доступны вход, выход, рабочее пространство, защищённый обзор и редактирование компании. Интерфейс на русском, Blade + Tailwind CSS + Alpine.js. Добавлен каталог: категории, бренды, товары, варианты, цены, штрихкоды и фотографии. Следующий этап — складской учёт (Phase 2).

Продажи, склад, аналитика, публичное демо и AI ещё не реализованы. Dashboard показывает отсутствие данных, без вымышленных KPI. Super Admin можно создать CLI-командой; панели управления SaaS и сброса демо будут реализованы позже.

## Требования

- PHP 8.2+ и расширения Laravel, GD с WebP, PDO MySQL; для тестов — PDO SQLite.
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

Phase 0–1 проверены на PHP 8.3, SQLite и Node.js 22. MySQL/MariaDB и PS.kz/Plesk требуют отдельной проверки в целевом окружении. Публикация на mvps.kz не выполнялась. Полное demo dataset и DemoDataConsistencyTest запланированы на Phase 8.

## Каталог (Phase 1)

Откройте **Товары** → **Категории**, добавьте стандартные 10 категорий кнопкой или свои категории. В **Бренды** добавьте собственные бренды. Затем создайте товар и добавьте варианты (размер + цвет), цены и штрихкоды. Никакого отдельного demo каталога нет.

- Поиск: название, базовый SKU, SKU варианта и точный штрихкод. Пагинация 20 товаров, фильтры категории/статуса.
- Scanner: keyboard input → Enter. Неизвестный код предлагает создать товар или вариант. Ведущие нули сохраняются; активный SKU архивированного товара не доступен для barcode lookup.
- Деньги хранятся в **тиынах** (`BIGINT`), формы принимают тенге с точкой/запятой и максимум двумя знаками. `Money` не использует float. Ограничение ввода: до 999 999 999,99 ₸.
- SKU и barcode уникальны внутри tenant; один size/color на товар. Пустой barcode допустим. Зарезервированные исторические SKU не переиспользуются.
- Композитные foreign keys запрещают чужие category/brand/product IDs также на уровне БД. Nested route binding проверяет принадлежность variant/image товару.
- Архивирование меняет статус, сохраняет товар, варианты, фотографии и историю. Восстановление — редактирование статуса. Физического удаления через UI нет.
- `price_change` и `product_status_change` записываются в tenant `audit_logs` с user, before/after, IP и временем; изменение данных и аудит в одной транзакции. Аудит-экран появится позже.
- Demo company может читать каталог, но любые catalog mutations запрещены policies.
- Фото: JPG/PNG/WebP, до 4 МБ и 2400 × 2400, до 8 фото на товар; GD re-encode WebP, длинная сторона ≤1000 px и thumbnail ≤320 px, quality 80. Первое фото основное. Оригинал upload не сохраняется. Лимит размера готового WebP не гарантируется, зависит от фотографии.
- `CATALOG_IMAGE_DISK=local`: private Laravel Filesystem. Фото выдаются через authenticated tenant route; `storage:link` не нужен. Смена disk для новых uploads возможна через config, каждое фото хранит имя disk. Для S3 потребуется штатный Flysystem adapter. Нельзя переключать старый disk root без переноса старых файлов.
- Ошибка storage/DB приводит к удалению новых неподключённых файлов. Disk quota/orphan cleanup и импорт запланированы на следующие фазы.

Проверки: **32 tests / 178 assertions**, Pint, production build Node.js 22, route/view cache. Browser: создание товара и варианта, barcode + Enter, mobile 390 px без горизонтального скролла страницы. Тесты БД выполнялись на SQLite; проверка MySQL/MariaDB и shared hosting остаётся обязательной перед production.

Инструкция: [DEPLOYMENT.md](DEPLOYMENT.md). История: [CHANGELOG.md](CHANGELOG.md).
