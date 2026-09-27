# Changelog

## 0.8.0 — 2026-09-28

Phase 7 — Recommendations и обновление дизайна:
- Пять типов объяснимых рекомендаций с учётом спроса, возвратов, резервов, сроков поставки, сезона и товарной маржи.
- Перемещения распределяют доступный излишек один раз между получателями; закупка покрывает оставшийся дефицит. Расчёт только читает данные.
- Общий современный интерфейс: sidebar, KPI, формы, рабочее пространство, вход и мобильное меню с управлением фокусом.
- Editorial-витрина с AI-обложкой, адаптивным каталогом и карточкой товара; короткие анимации и prefers-reduced-motion.
- 121 tests / 2058 assertions; визуальная проверка 1440/390 px и пути покупателя до оформления.
- Без новых миграций, зависимостей и фоновых процессов. MySQL/Plesk и production-нагрузка требуют проверки на сервере.

Дальше: Phase 8 — публичное демо, шестимесячная история и сценарии A–J.

## 0.7.0 — 2026-09-28

Phase 6 — Online Store:
- Публичные витрины на общем каталоге: категории, поиск, фото, размер/цвет, доступное наличие, корзина и checkout.
- Настройки магазина выдачи, самовывоза/доставки, контактов и срока резерва; постоянный slug и отдельные корзины компаний.
- Заказы с неизменяемыми ценами/источниками, UTM first/last touch, private token status и tenant/session isolation.
- Атомарные резервы, отмена, expiry scheduler и выдача через POS: один чек, COGS, клиент, атрибуция, аналитика и стандартные возвраты.
- Складской журнал показывает резервы и ссылки на заказы. Аудит публичных действий не использует чужую admin-сессию.
- По четыре учебных заказа в обеих локальных компаниях; дополнительная выдача проверена через браузер. Production sample-загрузка запрещена.
- 110 tests / 2002 assertions, responsive 390 px, полный browser checkout → выдача → продажа; build и caches проверены.
- Оплата при получении; онлайн-эквайринг, расчёт доставки и уведомления не подключены. Live MySQL concurrency и Plesk cron требуют целевой проверки.

Дальше: Phase 7 — рекомендации по пополнению, перемещениям, скидкам и залежавшимся товарам.

## 0.6.0 — 2026-09-28

Phase 5 — Marketing:
- Каналы, кампании, архив, UTM и промокоды; подтверждённая атрибуция в POS и legacy-подтверждение без переписывания продаж.
- Расходы вручную и атомарный CSV импорт с idempotency, tenant/demo защитой и аудитом.
- Campaign/channel KPI: net revenue/COGS/profit, Marketing Profit, ROAS, CAC, чеки, покупатели, repeat revenue и LTV; unknown revenue отдельно.
- First/last UTM touch в карточке клиента и маркетинговые карточки общего dashboard.
- Тестовый маркетинг в обеих локальных компаниях; 95 tests / 1868 assertions, browser expense/KPI и mobile 390 px.
- XLSX, рекламные API, storefront tracking и live MySQL/Plesk ещё не проверены/не подключены.

Дальше: Phase 6 — интернет-магазин, корзина, заказы и резервы.

## 0.5.1 — 2026-09-28

- Добавлена локальная команда retail:sample-data для заполнения выбранной компании вымышленными товарами, остатками, продажами и возвратами.
- Данные за 60 дней наполняют графики, сравнения, отчёты SKU/store/customer и примеры low/dead stock.
- Атомарная загрузка через доменные сервисы, tenant isolation, защита от повторной загрузки и запрет production.
- Предупреждение в аналитике о тестовых данных. 84 tests / 1685 assertions; данные локальной базы не включены в Git.

## 0.5.0 — 2026-09-28

Phase 4 — Business Analytics:
- Dashboard с фактическими net KPI, сравнением периодов и дневными/месячными графиками.
- Отчёты по SKU, магазинам и продавцам; размеры/цвета и дневная частота отсутствия наличия.
- Низкий остаток по каждому месту хранения, залежавшийся капитал, настраиваемые пороги и аудит.
- Независимая агрегация возвратов по дате оформления, точные суммы, tenant isolation и pagination.
- 82 tests / 1652 assertions, Pint, production build; browser KPI/графики/фильтры и mobile 390 px.
- Live MySQL/MariaDB и развёртывание на PS.kz/Plesk ещё требуют проверки.

Дальше: Phase 5 — каналы, кампании, расходы и маркетинговая атрибуция.

## 0.4.0 — 2026-09-28

Phase 3 — Sales:
- POS: barcode + Enter, поиск, корзина, магазин/продавец, покупатель, скидка, оплата, промокод и ручной marketing source.
- Immutable sales/items с snapshot цены и товара, точные line totals/COGS/gross profit и UUID idempotency.
- Средневзвешенная себестоимость по месту хранения; ledger стоимости, сохранение стоимости перемещений и backfill Phase 2.
- Частичные возвраты с проверкой количества, исходной скидкой/COGS, восстановлением stock и net показателей.
- Клиенты, архив, история, LTV/net revenue/profit/average check, первая/последняя покупка и ручные источники.
- Tenant policies/composite FK, demo protection, atomic stock/audit и контракт будущей интеграции без фискализации.
- 68 tests / 1455 assertions на PHP 8.3/SQLite; Pint, Composer validation, build/caches, browser sale/return/customer и mobile POS 390 px.
- Live MySQL/MariaDB и PS.kz/Plesk ещё требуют проверки. Реальные платежи/выплаты не выполняются.

Дальше: Phase 4 — dashboard и бизнес-аналитика.

## 0.3.0 — 2026-09-28

Phase 2 — Inventory:
- Магазины, склады и tenant locations с сохранением истории при отключении.
- Ledger остатков, фильтры, низкое наличие и журнал движений по SKU.
- Черновики и подтверждение приёмки, перемещения, инвентаризации, корректировки и списания.
- Атомарные движения и аудит, идемпотентность, блокировки мест хранения и запрет отрицательного доступного остатка.
- Проверка версии инвентаризации, immutable история и композитные tenant FK.
- Scanner + Enter, закупочные цены в тиынах и настройки порогов вариантов.
- 50 tests / 352 assertions, Pint, Composer validation, production build и caches; browser приёмка/перемещение и mobile 390 px.
- Физический учёт; себестоимость, продажи/возвраты и операции резервирования остаются для следующих фаз. MySQL/Plesk ещё не проверены в целевом окружении.

Дальше: Phase 3 — POS, продажи, возвраты, покупатели.

## 0.2.0 — 2026-09-28

Phase 1 — Catalog:
- Tenant categories/brands с созданием, редактированием, архивом и 10 стандартными категориями.
- Каталог и карточка товара, редактирование, поиск/фильтры и архив без удаления history.
- Варианты размеров/цветов, SKU, точные цены в тиынах, compare price и barcode scanner input.
- Tenant unique constraints, композитные FK, policies, nested binding и demo write protection.
- Private GD/WebP фотографии + thumbnails через Laravel Filesystem, safe upload limits и cleanup on failure.
- Транзакционный аудит изменений цен и статусов.
- 32 tests / 178 assertions на PHP 8.3 + SQLite; production build Node.js 22, Pint и browser mobile проверка.

Дальше: Phase 2 — магазины, склады, ledger, приёмки, перемещения, инвентаризация.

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
