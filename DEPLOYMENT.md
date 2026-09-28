# Развёртывание на PS.kz / Plesk

Это инструкция для будущего развёртывания; развёртывание на PS.kz и проверка домена ещё не выполнены. Текущая версия — Phase 0–5, без публичного демо.

## Подготовка релиза

1. Выполните тесты, Pint и сборку локально на поддерживаемой версии Node.js. `public/build` включён в Git; `npm run dev` на production не нужен.
2. Убедитесь, что `.env`, API keys, SQLite, backups и пользовательские uploads не попали в Git.
3. Создайте GitHub repository, добавьте remote и отправьте `main` и `develop`. Remote URL задаёт владелец проекта. `main` предназначен для production, `develop` для разработки.
4. В Plesk Git подключите репозиторий и production branch `main`. Используйте проверенный commit/release; не включайте автоматический deploy непроверенных изменений.

## PHP, база и web root

- Выберите PHP 8.2+ с расширениями Laravel, PDO MySQL и GD с WebP. Текущий lock разрешён и протестирован на PHP 8.3.
- Создайте MySQL/MariaDB-базу и пользователя с доступом только к этой базе.
- Document Root домена должен указывать строго на `<deployment-directory>/public`.
- Включите HTTPS. Закрытые application files, `.env` и vendor должны оставаться вне document root.
- `storage/` и `bootstrap/cache/` должны быть writable для PHP, без прав 777.

## Environment

Создайте `.env` средствами Plesk вне Git:

```dotenv
APP_NAME="MVPs Retail"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://mvps.kz
APP_LOCALE=ru
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_database_user
DB_PASSWORD=
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=file
QUEUE_CONNECTION=sync
FILESYSTEM_DISK=local
```

Введите DB_PASSWORD приватно в Plesk. APP_KEY создайте `key:generate` **один раз**, не меняйте при обновлениях. AI keys пока не используются; когда появятся, они останутся только в environment.

## Composer и Artisan без обязательного SSH

Используйте доступные функции Plesk Composer/Laravel Toolkit или разовые Scheduled Tasks с абсолютным путём к PHP и `artisan`. Проверьте их наличие для вашего тарифа: эта инструкция не предполагает, что SSH или Toolkit обязательно доступны. Если механизмов нет, запросите у поддержки PS.kz поддерживаемый способ запуска Composer и Artisan; не создавайте публичный HTTP endpoint для миграций.

В каталоге release:

```sh
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan db:seed --class=RolePermissionSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

RolePermissionSeeder нужен при первой установке; повторная загрузка восстановит стандартные permissions. Последующие migrations не требуют автоматического повторного seed. Production не использует queue worker.

## Демо и scheduler

В Phase 0–3 нет DemoSeeder, demo login, demo reset и SQL dump. Не запускайте отсутствующие команды и не выдавайте обычную компанию за публичное демо. После Phase 8 добавьте процедуру безопасного seed/reset только tenant с `is_demo=true`.

Для освобождения просроченных онлайн-резервов Phase 6 настройте Plesk task раз в минуту:

```sh
/absolute/path/to/php /absolute/path/to/app/artisan schedule:run
```

Команда retail:expire-orders выполняется каждые пять минут. Заданий AI Daily Brief сейчас нет. Проверьте список через `php artisan schedule:list`. Для будущих tenant jobs контекст компании должен задаваться явно; каждый запуск должен иметь ограниченную длительность и не требовать постоянных processes.

## Проверка после deploy

Проверьте landing, регистрацию новой тестовой компании, вход/выход и сохранение профиля. Проверьте, что чужой company ID даёт 404, permission блокирует настройки, HTTPS cookie установлен, private files недоступны, assets загружаются без Node, логи не содержат секретов. До real pilot прогоните тесты на отдельной MySQL/MariaDB базе; SQLite-проверка не заменяет это.

## Backup и rollback

Перед migrations сохраните backup базы и файлов (uploads + приватный `.env`), зафиксируйте предыдущий commit и проверьте восстановление. При обновлении используйте maintenance mode, если deployment не атомарный. Для отката приложения верните предыдущий совместимый commit через Plesk Git, выполните Composer install и пересоздайте caches. Не запускайте `migrate:rollback` вслепую: откат текущей foundation migration удалит таблицы компаний и прав. Если новая схема несовместима, используйте заранее проверенный backup/recovery plan.

На production запрещён `migrate:fresh`. Пользовательские данные не должны перезаписываться checkout из Git.

## Каталог и uploads

После обновления Phase 1 выполните `migrate --force`: создаются catalog tables, audit_logs и image query index; существующие companies/users сохраняются. Стандартные категории добавляются отдельно внутри компании через UI, без production demo seed.

Для фото включите GD/WebP и проверьте PHP `upload_max_filesize` ≥4M, `post_max_size` ≥8M, `memory_limit` ≥128M с учётом лимитов хостинга. Приложение ограничивает входные размеры 2400 × 2400 px и количество фото на товар. Используется `CATALOG_IMAGE_DISK=local` (private storage), публичный storage symlink не требуется. Проверьте загрузку фото и появление миниатюры; не делайте private каталог публичным. Большие файлы, отвергнутые самим PHP/web server, требуют настройки Plesk, а не изменения application validation.

При rollback код до Phase 1 не использует новые catalog tables; сохраняйте таблицы и uploads. Не запускайте down-migrations каталога для отката кода: они удаляют history. Новые товары и фотографии должны пережить deployment.

## Склад и миграция Phase 2

`migrate --force` добавляет магазины, склады, locations, документы, строки, ledger и параметры пополнения вариантов; текущие компании и каталог сохраняются. Добавляется unique index `(id, company_id)` для users, используемый tenant foreign keys. Начальные остатки создавайте подтверждённой приёмкой с документом.

Проверьте InnoDB, выполнение composite foreign keys и миграции на отдельной MySQL/MariaDB базе. Перед пилотом проверьте два одновременных подтверждения одного документа и конкурирующие расходные документы на один SKU: один документ проводится только один раз, доступный остаток не уходит в минус. SQLite-тесты и компиляция SQL не проверяют серверные row locks и изоляцию MySQL.

После deploy проверьте приёмку, перемещение между двумя местами, парные движения и остатки, инвентаризацию с изменившимся журналом, отказ при нехватке и запрет чтения документов другого tenant. Для списания требуется причина. Для этих операций workers и scheduler не нужны.

Откат кода до Phase 2 допустим при сохранении новых таблиц и данных. Down-migration склада удаляет ledger и документы: не используйте её для отката приложения. Сохраняйте backup до обновления и проверяйте восстановление истории. Не переустанавливайте APP_KEY и не заменяйте пользовательские данные тестовыми fixtures.

## Продажи, клиенты и оценка склада (Phase 3)

Обновление добавляет customers/sales/returns и стоимость движений, сохраняя количества и документы. Перед `migrate --force` сделайте backup и остановите запись через maintenance mode (`php artisan down`); после migration/Composer/caches верните `php artisan up`. Backfill проходит ledger по ID пакетами по 500 записей. Время и память зависят от объёма исторических SKU/мест хранения: проверьте на копии базы заранее. При нехватке времени запуска Plesk согласуйте разовый CLI/Scheduled Task с поддержкой, не создавайте web endpoint.

Backfill использует цены receipt snapshots, переносит стоимость transfer out/in, корректировки без приёмки оценивает по средней или текущей каталожной закупочной цене. Проверьте оценки перед финансовым пилотом. Несогласованный ledger (отрицательный остаток, отсутствующий transfer out) останавливает обновление. MySQL DDL не полностью транзакционен: после ошибки используйте recovery plan/backup, не запускайте миграцию повторно вслепую поверх частично созданных таблиц.

Проверьте старые receipts/transfers и неизменность количеств, затем POS → продажу со скидкой → частичный/полный возврат → карточку клиента и ledger. На живом MySQL/MariaDB проверьте одновременные продажи последнего SKU, повтор UUID и параллельные возвраты: никакого overselling, двойного списания или сверхвозврата. Обязательны tenant checks для customer/store/salesperson/variant/sale-item IDs.

`SaleExport` не интегрирован с ККМ или платёжным провайдером; продажа/возврат здесь — управленческий учёт. Фискальные чеки и выплаты выполняются отдельно. Новых workers, API keys или повторного permissions seed эта фаза не требует.

Down-migration Phase 3 запрещена. Старый Phase 2 код несовместим с ledger продаж/возвратов: откат к нему требует восстановления согласованного backup базы и кода, с учётом новых операций после backup. Сохраняйте APP_KEY, uploads и данные клиентов; тестовые fixtures не переносите в production.

## Обновление Phase 4 — Analytics

Миграция добавляет настройки компании и индексы sales/returns/ledger, не пересчитывает историю и не меняет остатки. Перед обновлением выполните backup, включите maintenance, примените migrate, обновите assets/caches и проверьте dashboard/products/stores/employees/sizes/colors в tenant-входе.

Проверьте отчёт на живом MySQL/MariaDB: возврат продажи прошлого периода, сутки по часовому поясу компании, STRICT/ONLY_FULL_GROUP_BY и планы SQL на объёме production. Особенно важны время выполнения size/color stockout reports за 366 дней и параллельные продажи во время чтения отчёта. Локальные тесты SQLite не заменяют эти проверки. Аналитика использует PHP tzdata и не требует загрузки MySQL timezone tables.


## Обновление Phase 5 — Marketing

После backup/maintenance примените migrate: новые каналы/кампании/расходы/атрибуция/UTM touches. Старые продажи и ledger не изменяются; источники ручного текста не превращаются автоматически в атрибуцию. Выполните build/cache и проверьте marketing, POS, expense CSV и возврат продажи прошлого периода под владельцем и маркетологом.

На живом MySQL/MariaDB проверьте composite FK, nullable unique promo/UTM, STRICT/ONLY_FULL_GROUP_BY, cohort/LTV queries и планы на объёме production. Сверьте суммы кампаний/каналов с атрибутированным итогом, учитывая расходы без кампании и пересекающихся покупателей. Down маркетинга запрещён для сохранения истории. Команды sample-data/sample-marketing доступны только local/testing и не предназначены для production.

## Обновление Phase 6 — Online Store

Сделайте backup и включите maintenance, затем примените миграцию 000009, assets и caches. Она добавляет storefronts/orders/items и связь резерва с ledger; существующие остатки и продажи не пересчитываются. Новая витрина по умолчанию выключена. Повтор permissions seed не нужен: manage_online_store уже входит в стандартные права владельца и менеджера.

В Plesk обязательно настройте `php /absolute/path/to/app/artisan schedule:run` каждую минуту, используя ту же версию PHP и пользователя/окружение, что и сайт. `schedule:list` должен показать retail:expire-orders каждые пять минут. Проверьте однократный запуск вручную и создание/освобождение просроченного резерва. Постоянный worker не требуется. Публичные страницы выполняют ограниченную дополнительную очистку, но не заменяют cron.

На отдельной MySQL/MariaDB базе проверьте composite FK/nullable unique, одновременный POS и checkout последней единицы, повтор одного checkout, два параллельных подтверждения и гонку cancel/expire/complete. Place захватывает company/storefront/order и затем location до обычных чтений остатков; complete — company/order/location. Все складские writers используют общий location lock; транзакции повторяются при deadlock. SQLite-тесты не доказывают эти свойства на живом MySQL.

Включайте витрину после проверки каталога и выбора магазина выдачи: её активные товары и фото станут доступны без входа. Проверьте HTTPS/secure session cookies, серверный session/cache storage, rate limit checkout, отсутствие публичного доступа к private uploads, обе компании и токены заказов. Оплата/доставка согласуются магазином; эквайринг, фискализация и уведомления не реализованы.

Down миграции запрещён для сохранения истории. Код до Phase 6 не знает связи новых движений с заказами и несовместим с их журналом: откат требует согласованного восстановления кода/БД или подготовленной forward-fix, с учётом новых заказов. Команда sample-storefront запрещена в production. Смена slug витрины запрещена, чтобы сохранить выданные ссылки на заказы.


## Обновление Phase 7 и дизайна

Новых миграций, permissions seed, API-ключей или cron-задач нет. Обновите код, собранные public/build и public/images/storefront-editorial-v1.png; выполните обычные config/route/view caches. Существующий cron освобождения резервов Phase 6 остаётся необходимым. Данные и цены не пересчитываются и не перезаписываются.

Проверьте /recommendations под владельцем/менеджером и запрет под продавцом, фильтры и отсутствие чужих мест хранения. На MySQL/MariaDB проверьте STRICT/ONLY_FULL_GROUP_BY, согласованность read transaction при параллельных продажах и время/память расчёта на полном каталоге: варианты читаются пакетами, все предложения для пагинации хранятся в памяти. Большие каталоги могут потребовать отдельного хранения снимков рекомендаций в следующей итерации.

Проверьте локальную витрину с реальными фотографиями перед публикацией. Поставляемая обложка — явно подписанная AI-иллюстрация; заглушки каталога не заменяют фото конкретного товара. Проверьте 390 px, клавиатуру, системный reduced motion, размер/цвет → корзина → checkout. Перед публичным запуском отдельно проверьте производительность загрузки 2,1 МБ PNG на мобильной сети.


## Обновление Phase 8 — Public Demo

Примените миграцию `000010_create_demo_instance`, обновите assets и caches. Пустая строка реестра сама по себе не публикует tenant. Подготовьте вымышленные данные явной командой `php artisan retail:demo`; обычный DatabaseSeeder не запускает этот тяжёлый набор. Default 01.04–30.09.2026, только отдельная компания is_demo. Реальные компании и локальные sample-наборы не выбираются.

Проверьте `/demo` → вход → сценарии → dashboard/marketing/recommendations и учебную витрину `/shop/mvps-demo`. Пароль для демо публиковать не нужно. Чужая активная сессия при входе в demo очищается; для возврата в обычную компанию нужно выйти и авторизоваться снова. POST/PATCH/DELETE для демо должны возвращать 403, а `/logout` работать. Проверьте отсутствие реальных контактов и публичных order-токенов.

Super Admin входит обычным `/login`, затем попадает на `/admin/demo`. Там доступно только управление демо, не полная SaaS-панель. Сброс требует ввода RESET DEMO и проверяет ID текущего demo; устаревшая форма отклоняется. CLI-сброс: `php artisan retail:demo --reset --force`. Для сдвига используйте `--end=YYYY-MM-DD` (последний день месяца). Не запускайте reset автоматическим cron на каждом запросе или деплое.

На shared hosting предпочтителен CLI: сборка выполняет тысячи обычных складских и финансовых операций в одной транзакции. Проверьте PHP max_execution_time, память, место на диске и timeout proxy; локальный SQLite не доказывает допустимость HTTP-сброса на Plesk. Ошибка откатывает старую компанию. После сетевого timeout сначала посмотрите состояние реестра; не повторяйте сброс вслепую. Повтор обычного build без --reset безопасно возвращает готовое демо.

Перед production проверьте на MySQL/MariaDB блокировку singleton registry, одновременные reset/login/read, ограничивающие FK и rollback после ошибки. FK не отключаются, глобального truncate/delete нет. Общая логика финансовых запросов проверена локально; эти проверки не заменяют проверку целевой СУБД. Новые API-ключи, Redis или workers не нужны; cron резервов Phase 6 сохраняется.
