# MVPs Retail — MASTER SPECIFICATION

Version: 1.0  
Project: MVPs Retail  
Domain: mvps.kz  
Type: Multi-tenant SaaS Retail Management Platform  
Initial market: Fashion Retail / Clothing Stores  
Primary deployment: PS.kz Shared Hosting / Plesk  
Primary language: Russian  
Currency: KZT  

---

# 1. PRODUCT VISION

Создать единую операционную систему для розничного бизнеса.

Первоначальная специализация:

**магазины одежды, обуви и аксессуаров.**

Система должна объединять:

- товары;
- размеры и цвета;
- магазины;
- склады;
- приёмку;
- остатки;
- перемещения;
- продажи;
- продавцов;
- клиентов;
- интернет-магазин;
- маркетинг;
- рекламную аналитику;
- прибыль;
- отчёты;
- AI-рекомендации.

Основная цепочка:

**Marketing → Customer → Sale → Product → Inventory → Purchase → Finance → AI**

Главный вопрос, на который должен отвечать MVPs Retail:

> **Что происходит с моим бизнесом, где я теряю деньги и что мне сделать дальше?**

---

# 2. PRODUCT POSITIONING

MVPs Retail не должен позиционироваться как бухгалтерская система.

Это:

> **Retail Operating System**

Основное позиционирование:

**Весь магазин. Одна система.**

Дополнительный вариант:

**От рекламного тенге до прибыли.**

Основное преимущество:

владелец бизнеса получает не набор разрозненных отчётов, а единую картину бизнеса.

Система должна быть:

- проще традиционных ERP;
- быстрее во внедрении;
- современной;
- mobile-friendly;
- специализированной под retail;
- доступной по цене;
- AI-native.

---

# 3. CORE PRODUCT PRINCIPLE

Один объект товара должен существовать во всей системе только один раз.

Пример:

Product → Product Variant → Inventory → Sale → Online Store → Marketing Analytics.

Если товар:

- добавлен;
- изменён;
- продан;
- перемещён;
- закончился;

это должно автоматически отражаться во всех связанных модулях.

Не должно быть отдельных независимых каталогов:

- для склада;
- сайта;
- POS;
- маркетинга.

---

# 4. MVP OBJECTIVE

Первая версия должна быть рабочим SaaS-продуктом, который можно:

- показать на AI & Digital Bridge;
- использовать как sales-demo;
- протестировать на реальном магазине;
- постепенно расширять до коммерческого продукта.

MVP не обязан сразу заменять:

- 1С;
- фискальную кассу;
- бухгалтерию;
- полноценную ERP.

На первом этапе MVPs Retail должен стать:

**управленческой системой + retail intelligence platform.**

---

# 5. TECH STACK

## Backend

Использовать:

- PHP 8.2+
- Laravel 12
- MySQL / MariaDB

Архитектура:

- MVC;
- Service Layer;
- Repository / Query Layer только там, где это оправдано;
- Laravel Policies;
- Jobs только при необходимости;
- Scheduler.

---

# 6. FRONTEND

Использовать:

- Blade;
- Tailwind CSS;
- Alpine.js;
- минимальный JavaScript.

Интерфейс:

- desktop;
- tablet;
- mobile responsive.

Не делать SPA без необходимости.

---

# 7. HOSTING RESTRICTIONS

Production MVP размещается на:

**PS.kz Shared Hosting Plan S**

Учитывать:

- ограниченную RAM;
- ограниченный CPU;
- ограниченный SSD;
- ограниченный PHP concurrency;
- shared MySQL;
- отсутствие постоянно работающих processes;
- отсутствие Docker;
- отсутствие Redis;
- отсутствие Node.js runtime;
- отсутствие Python runtime;
- отсутствие background workers 24/7.

Node/NPM допустим только локально для frontend build.

Production должен использовать уже собранные assets.

---

# 8. DO NOT USE

Не использовать в MVP:

- Docker;
- Kubernetes;
- Redis;
- Elasticsearch;
- RabbitMQ;
- Node.js backend;
- Python backend;
- WebSocket server;
- long-running queue worker;
- microservices.

MVP должен быть монолитным Laravel-приложением.

---

# 9. MULTI-TENANT ARCHITECTURE

Система должна быть SaaS.

Основная структура:

User  
→ Company  
→ Store  
→ Warehouse  
→ Products  
→ Employees  
→ Customers  
→ Sales  
→ Campaigns

Основной tenant:

`company_id`

Каждая business table должна иметь `company_id`, где это логически необходимо.

Данные разных компаний не должны пересекаться.

---

# 10. TENANT SECURITY

Обязательно исключить IDOR.

Нельзя позволить:

Company A

получить объект:

Company B

даже если пользователь вручную изменил URL ID.

Использовать:

- Policies;
- scopes;
- tenant middleware;
- query validation.

---

# 11. USER ROLES

Создать роли:

## Owner

Полный доступ.

## Manager

Операционное управление.

## Salesperson

Продажи.

## Warehouse

Склад.

## Marketing

Маркетинговый модуль.

## Super Admin

Управление SaaS.

---

# 12. PERMISSIONS

Архитектура должна позволять отдельно включать permissions:

- view_dashboard;
- manage_products;
- manage_inventory;
- manage_sales;
- manage_customers;
- manage_marketing;
- manage_employees;
- manage_online_store;
- view_finance;
- manage_settings.

Не hardcode permissions только через проверки role name.

---

# 13. COMPANY

Company содержит:

- name;
- legal_name;
- BIN optional;
- country;
- city;
- currency;
- timezone;
- logo;
- phone;
- email;
- subscription plan;
- status;
- is_demo.

---

# 14. STORES

Store:

- company_id;
- name;
- address;
- phone;
- manager;
- status.

Поддерживать несколько магазинов.

---

# 15. WAREHOUSES

Warehouse:

- company_id;
- name;
- address;
- status.

Store также может иметь собственное inventory location.

Архитектура должна позволять:

- отдельный центральный склад;
- товар внутри магазинов.

---

# 16. PRODUCT CATALOG

Product:

- company_id;
- name;
- slug;
- SKU base;
- brand_id;
- category_id;
- description;
- season;
- collection;
- supplier;
- status;
- primary_image;
- created_at;
- updated_at.

---

# 17. PRODUCT VARIANTS

Fashion retail требует variants.

Product Variant содержит:

- product_id;
- SKU;
- barcode;
- size;
- color;
- purchase_price;
- selling_price;
- compare_price optional;
- status.

Пример:

Nike Hoodie

→ Black / M  
→ Black / L  
→ Black / XL  
→ White / M  
→ White / L

---

# 18. PRODUCT CATEGORIES

Поддержать категории:

- T-Shirts;
- Shirts;
- Polo;
- Hoodies;
- Sweaters;
- Jackets;
- Jeans;
- Trousers;
- Shoes;
- Accessories.

Категории configurable.

---

# 19. BRANDS

Brand:

- name;
- logo optional;
- description;
- status.

---

# 20. PRODUCT IMAGES

Поддержать несколько изображений товара.

При upload:

- validate MIME;
- ограничивать размер;
- оптимизировать;
- сохранять WebP;
- создавать thumbnail.

Использовать Laravel Filesystem.

Не жёстко привязывать код к local storage.

Architecture должна позволять позже перейти на S3-compatible storage.

---

# 21. BARCODE SUPPORT

Barcode scanner должен работать как keyboard input.

Основные сценарии:

- product search;
- stock receipt;
- POS;
- inventory;
- transfer;
- return.

Если barcode найден:

открыть товар.

Если нет:

предложить создать product / variant.

---

# 22. STOCK RECEIPTS

Stock Receipt:

- company_id;
- warehouse/location;
- supplier;
- receipt date;
- status;
- items.

Receipt Item:

- product_variant_id;
- quantity;
- purchase_price.

При подтверждении:

создать Inventory Movements.

---

# 23. INVENTORY MODEL

Inventory не должен существовать только как поле `stock`.

Создать ledger:

`inventory_movements`

Типы:

- receipt;
- sale;
- return;
- transfer_out;
- transfer_in;
- adjustment;
- write_off;
- reservation;
- reservation_release.

---

# 24. INVENTORY BALANCE

Текущий остаток должен быть получен из movements или корректно поддерживаемого balance layer.

Не допускать несогласованности:

inventory balance ≠ movements.

---

# 25. STOCK TRANSFERS

Transfer:

Store A → Store B

Структура:

- source_location;
- destination_location;
- status;
- transfer items;
- created_by;
- completed_at.

При completion:

создать:

`transfer_out`

и:

`transfer_in`.

---

# 26. INVENTORY COUNT

Inventory Count:

- location;
- date;
- items;
- expected_qty;
- actual_qty;
- difference.

После подтверждения:

создать adjustment movement.

---

# 27. WRITE OFF

Поддержать причины:

- damaged;
- lost;
- expired;
- defect;
- other.

---

# 28. LOW STOCK

Для variant хранить configurable:

- reorder_point;
- safety_stock;
- supplier lead time.

Dashboard должен находить low stock.

---

# 29. POS

Создать простой POS.

Функции:

- barcode scan;
- product search;
- cart;
- quantity;
- discount;
- customer;
- salesperson;
- payment method;
- promo code;
- marketing source;
- complete sale.

---

# 30. FISCALIZATION

MVPs Retail в MVP НЕ является ККМ.

Не реализовывать собственную фискализацию.

Подготовить integration layer для будущих:

- POS;
- fiscal systems;
- existing cash software.

---

# 31. SALE MODEL

Sale:

- company_id;
- store_id;
- salesperson_id;
- customer_id nullable;
- campaign_id nullable;
- source_id nullable;
- promo_code;
- subtotal;
- discount;
- total;
- COGS;
- gross_profit;
- payment_method;
- status;
- sold_at.

---

# 32. SALE ITEM

Sale Item:

- sale_id;
- product_variant_id;
- quantity;
- unit_price;
- discount;
- cost_basis;
- total;
- gross_profit.

Financial calculations must use sale item level.

---

# 33. RETURNS

Return:

- original_sale;
- items;
- quantity;
- reason;
- amount;
- status.

Причины:

- wrong_size;
- customer_changed_mind;
- defect;
- exchange;
- other.

Return должен корректно влиять на:

- stock;
- net revenue;
- profit;
- analytics.

---

# 34. CUSTOMER CRM

Customer:

- company_id;
- name;
- phone;
- email;
- birthday optional;
- gender optional;
- first_source;
- last_source;
- first_campaign;
- last_campaign;
- created_at.

---

# 35. CUSTOMER ANALYTICS

Для клиента вычислять:

- total revenue;
- gross profit;
- purchases count;
- average check;
- last purchase;
- first purchase;
- LTV;
- preferred categories;
- frequent sizes;
- repeat rate.

---

# 36. CUSTOMER SEGMENTS

Поддержать:

- new;
- repeat;
- VIP;
- inactive;
- high LTV;
- discount-driven;
- frequent buyer.

Первоначально segment можно вычислять rules-based.

---

# 37. ONLINE STOREFRONT

Создать публичный сайт магазина.

Использовать тот же Product Catalog.

Не создавать отдельный ecommerce database.

Функции:

- homepage;
- catalog;
- category;
- search;
- product page;
- size selector;
- color selector;
- stock availability;
- cart;
- checkout;
- customer;
- delivery;
- pickup.

---

# 38. ONLINE STOCK

Если товар продан offline:

online availability должна измениться.

Если online order создан:

создать reservation.

Если order отменён:

reservation_release.

---

# 39. ONLINE ORDER

Online Order:

- customer;
- source;
- UTM;
- campaign;
- items;
- delivery type;
- address;
- payment method;
- status;
- reservation.

---

# 40. WEBSITE MANAGEMENT

На первом этапе storefront может иметь стандартный theme.

Позже добавить:

- banners;
- hero section;
- collections;
- featured products;
- promotions.

---

# 41. MARKETING MODULE

Marketing должен быть first-class module.

Channel:

- Instagram;
- Meta;
- TikTok;
- Google;
- Influencer;
- Kaspi;
- Organic;
- Direct;
- Other.

---

# 42. CAMPAIGNS

Campaign:

- company_id;
- name;
- channel;
- start_date;
- end_date;
- spend;
- status;
- utm_source;
- utm_medium;
- utm_campaign;
- promo_code.

---

# 43. MARKETING IMPORT

В MVP:

marketing spend может быть:

- entered manually;
- imported CSV/XLSX.

Не делать сложные рекламные API integrations первым этапом.

---

# 44. UTM TRACKING

Storefront сохраняет:

- utm_source;
- utm_medium;
- utm_campaign;
- utm_content.

Сохранять first touch и last touch там, где возможно.

---

# 45. PROMO ATTRIBUTION

Promo code может быть связан с:

- campaign;
- influencer;
- marketing source.

При offline sale salesperson может применить promo code.

---

# 46. ATTRIBUTION PRINCIPLE

Всегда разделять:

### Attributed Revenue

Есть подтверждённый source/campaign.

### Unattributed Revenue

Источник неизвестен.

Не приписывать рекламе продажи искусственно.

---

# 47. MARKETING KPI

Для campaign рассчитывать:

- spend;
- attributed orders;
- attributed customers;
- attributed revenue;
- COGS;
- attributed gross profit;
- profit after advertising;
- ROAS;
- CAC;
- average order;
- repeat revenue;
- customer LTV.

---

# 48. ROAS

Формула:

Attributed Revenue / Ad Spend.

---

# 49. CAC

Ad Spend / New Attributed Customers.

---

# 50. MARKETING PROFIT

Attributed Gross Profit − Ad Spend.

Именно этот показатель должен быть одним из ключевых.

---

# 51. OWNER DASHBOARD

Главный экран должен отвечать:

> Что происходит с бизнесом?

Показывать:

- Today Revenue;
- Month Revenue;
- Gross Profit;
- Margin;
- Transactions;
- Average Check;
- Inventory Value;
- Low Stock;
- Dead Stock;
- Marketing Spend;
- Attributed Revenue;
- Marketing Profit;
- ROAS;
- New Customers;
- Repeat Customers.

---

# 52. DASHBOARD COMPARISONS

Показывать:

- vs yesterday;
- vs previous week;
- vs previous month;
- same weekday;
- configurable period.

---

# 53. PRODUCT ANALYTICS

На уровне SKU:

- units sold;
- revenue;
- COGS;
- gross profit;
- margin;
- stock;
- stock value;
- days since last sale;
- sell-through;
- average sales/day;
- estimated stock days.

---

# 54. PRODUCT CLASSIFICATION

Классифицировать:

- FAST;
- NORMAL;
- SLOW;
- DEAD STOCK.

Thresholds configurable.

---

# 55. DEAD STOCK

Пример rule:

product variant with:

- stock > 0;
- no sales >= N days.

Показывать:

- units;
- cost value;
- retail value;
- days without sale.

---

# 56. SIZE ANALYTICS

Для fashion отдельно анализировать:

- size demand;
- sales per size;
- stock per size;
- stockout frequency;
- size curve.

---

# 57. COLOR ANALYTICS

Аналогично:

- demand by color;
- slow colors;
- fast colors.

---

# 58. STORE ANALYTICS

Для каждого магазина:

- revenue;
- gross profit;
- transactions;
- average check;
- stock value;
- dead stock;
- top products;
- employees;
- growth/decline.

---

# 59. STAFF ANALYTICS

Для продавцов:

- sales revenue;
- gross profit;
- transactions;
- average check;
- discounts;
- returns;
- items per basket.

Не оценивать только по turnover.

---

# 60. PURCHASE RECOMMENDATIONS

Создать rules-based recommendations.

Types:

- REORDER;
- DO_NOT_REORDER;
- TRANSFER;
- DISCOUNT;
- DEAD_STOCK.

---

# 61. REORDER LOGIC

Начальная formula:

average_daily_sales × lead_time

+

safety_stock

−

current_available_stock.

---

# 62. TRANSFER RECOMMENDATIONS

Если:

Store A:
excess stock.

Store B:
low stock / stockout.

И Store B имеет historically stronger demand:

создать transfer recommendation.

---

# 63. DISCOUNT RECOMMENDATIONS

Rule-based анализ:

- days without sale;
- stock volume;
- sell-through;
- season;
- margin.

Не давать скидку автоматически.

Только recommendation.

---

# 64. AI ARCHITECTURE

AI должен быть отдельным layer.

Создать:

`AiProviderInterface`

Implementations:

- OpenAiProvider;
- NvidiaProvider.

---

# 65. AI CONFIGURATION

API keys только `.env`.

Пример:

OPENAI_API_KEY

OPENAI_MODEL

NVIDIA_API_KEY

NVIDIA_MODEL

Никогда не commit secrets.

---

# 66. AI ROLE

AI используется для:

- explanations;
- summaries;
- recommendations;
- natural language interface;
- Daily Brief.

AI НЕ является источником финансовых расчётов.

---

# 67. AI DATA PRINCIPLE

Все KPI считает application backend.

AI получает structured business context.

Пример:

```json
{
  "metric": "dead_stock",
  "sku": "JACKET-XL-BLACK",
  "stock": 36,
  "inventory_cost": 1980000,
  "units_sold_90_days": 4,
  "days_since_last_sale": 43
}
```

После этого AI формирует explanation.

---

# 68. ASK YOUR BUSINESS

Создать AI Copilot:

### Спросите свой бизнес

Примеры:

- Почему упала прибыль?
- Что заказать?
- Что плохо продаётся?
- Какая реклама прибыльна?
- Какие товары переместить?
- Что уценить?
- Какой магазин слабее?
- Какой продавец приносит больше прибыли?
- Где заморожены деньги?

---

# 69. AI QUERY PROCESS

Flow:

User question

↓

Intent detection

↓

Backend query

↓

Structured metrics

↓

LLM

↓

Natural language response.

Нельзя отправлять всю database в prompt.

---

# 70. AI DAILY BRIEF

Каждый день система формирует:

- yesterday result;
- anomalies;
- low stock;
- dead stock;
- marketing alerts;
- store alerts;
- recommendations.

Запуск через Laravel Scheduler.

---

# 71. AI SAFETY

AI должен:

- clearly distinguish fact vs recommendation;
- не выдумывать sales;
- не выдумывать stock;
- не изменять данные без подтверждения;
- не автоматически делать закуп/скидку.

---

# 72. REPORTS

Создать reports:

- Sales;
- Profit;
- Inventory;
- Dead Stock;
- Store Performance;
- Staff;
- Customers;
- Marketing;
- Product Performance.

---

# 73. EXPORTS

Поддержать:

- CSV;
- XLSX.

PDF позже.

---

# 74. IMPORTS

Обязательно:

- Products;
- Product Variants;
- Inventory;
- Customers;
- Historical Sales;
- Marketing Spend.

---

# 75. IMPORT PROCESS

Flow:

Upload

↓

Preview

↓

Validation

↓

Mapping

↓

Import.

Показывать:

- imported;
- skipped;
- duplicated;
- invalid.

---

# 76. AUDIT LOG

Логировать:

- price change;
- stock adjustment;
- sale cancellation;
- discount;
- user role change;
- campaign spend change;
- product delete;
- manual inventory adjustment.

---

# 77. AUDIT LOG FIELDS

- user;
- company;
- action;
- model;
- model_id;
- before;
- after;
- IP;
- timestamp.

---

# 78. SECURITY

Использовать:

- CSRF;
- Laravel validation;
- policies;
- password hashing;
- rate limiting;
- secure uploads;
- mass assignment protection;
- tenant isolation.

---

# 79. PRODUCTION SECURITY

Production:

APP_DEBUG=false.

Не показывать stack traces.

Secrets only in `.env`.

---

# 80. DATABASE INDEXES

Добавить indexes минимум:

- company_id;
- store_id;
- product_id;
- product_variant_id;
- customer_id;
- campaign_id;
- sold_at;
- barcode;
- SKU.

---

# 81. PERFORMANCE

Избегать:

- N+1;
- loading entire tables;
- PHP aggregation большого объёма.

Использовать:

- SQL aggregation;
- eager loading;
- pagination;
- indexes;
- caching selective.

---

# 82. CACHE

На shared hosting использовать filesystem/database cache.

Не требовать Redis.

---

# 83. IMAGES PERFORMANCE

Images:

- WebP;
- optimized;
- thumbnail;
- lazy loading.

---

# 84. SUPER ADMIN

Создать SaaS Super Admin.

Возможности:

- companies;
- users;
- plans;
- demo reset;
- system status.

---

# 85. DEMO MODE

Demo является полноценным tenant.

`company.is_demo = true`

Не создавать отдельные:

demo_products;
demo_sales;
demo_customers.

Demo использует те же таблицы.

---

# 86. DEMO COMPANY

Создать:

**MVPs Demo Fashion**

Business:

Men's Fashion Retail.

City:

Astana.

Currency:

KZT.

---

# 87. DEMO STORES

Создать:

- MEGA Silk Way;
- Keruen;
- Abu Dhabi Plaza.

---

# 88. DEMO WAREHOUSE

Создать:

Central Warehouse.

---

# 89. DEMO HISTORY

Создать минимум:

6 месяцев данных.

Default range:

01.04.2026–30.09.2026.

Architecture должна позволять shift dates.

---

# 90. DEMO PRODUCTS

Создать:

150–200 product models.

Variants:

700–1000 SKU.

---

# 91. DEMO BRANDS

Использовать fictitious brands.

Пример:

- Northline;
- Formen;
- Urban Republic;
- Avenue;
- Mason Club;
- NORD;
- Prime Wear;
- Everyday Man.

---

# 92. DEMO PRODUCT PRICES

Примерные диапазоны:

T-Shirts:
8 000–20 000 ₸

Polo:
15 000–30 000 ₸

Shirts:
18 000–40 000 ₸

Trousers:
20 000–45 000 ₸

Hoodies:
25 000–50 000 ₸

Jackets:
40 000–120 000 ₸

Shoes:
30 000–90 000 ₸

Accessories:
5 000–30 000 ₸

---

# 93. DEMO PRODUCT MARGINS

Margin должна отличаться.

Не использовать один процент для всего catalog.

---

# 94. DEMO SIZES

Fashion sizes:

S
M
L
XL
XXL

Alternative:

46
48
50
52
54

Shoes:

40
41
42
43
44
45

---

# 95. DEMO COLORS

- Black;
- White;
- Navy;
- Grey;
- Beige;
- Brown;
- Green.

---

# 96. DEMO INVENTORY

Начальный stock создаётся только через Inventory Movements.

Не вставлять stock magic values напрямую.

---

# 97. DEMO SALES

Создать:

2000–3000 Sales.

Sale Items:

3000–5000+.

---

# 98. SALES DISTRIBUTION

Продажи должны выглядеть натурально.

Добавить:

- weekdays;
- weekends;
- peaks;
- weak days;
- seasonal changes;
- store differences.

---

# 99. DEMO CUSTOMERS

Создать:

500–800 customers.

60–70% sales identified.

30–40% anonymous.

---

# 100. CUSTOMER PURCHASE DISTRIBUTION

Большинство:

1–3 purchases.

Некоторые:

5–10 purchases.

---

# 101. DEMO MARKETING

Создать:

10–15 campaigns.

Channels:

- Instagram;
- Meta;
- TikTok;
- Google;
- Influencer;
- Kaspi;
- Organic;
- Direct.

---

# 102. ATTRIBUTION DISTRIBUTION

Пример:

55% attributable.

45% unknown/direct/unattributed.

Не делать 100% attribution.

---

# 103. DEMO RECEIPTS

Создать:

30–50 stock receipts.

---

# 104. DEMO TRANSFERS

Создать:

100+ transfer events.

---

# 105. DEMO RETURNS

Создать:

50–100 returns.

---

# 106. DEMO BUSINESS SCENARIO A

## Bestseller Low Stock

Product:

Essential Polo.

Sales:

60–80 units/month.

Stock:

M = sufficient.

L = low.

XL = critical.

XXL = normal.

System должна автоматически найти risk.

---

# 107. SCENARIO B

## Dead Stock

Product:

Urban Winter Jacket.

Purchased:

~40 units.

Sales over 90 days:

3–5.

Stock:

35+.

Inventory cost:

примерно 1.5–2.5 млн ₸.

Expected:

DEAD_STOCK

и recommendation:

DISCOUNT / DO_NOT_REORDER.

---

# 108. SCENARIO C

## Transfer Opportunity

Store A:

XL stock = 8–12.

Low demand.

Store B:

XL stock = 0.

High historical demand.

Expected:

TRANSFER recommendation.

---

# 109. SCENARIO D

## Successful Marketing Campaign

Campaign:

Instagram — Autumn Collection.

Spend:

~200 000 ₸.

Attributed Revenue:

~1.5–1.8 млн ₸.

Gross Profit > ad spend.

Expected:

high ROAS.

Positive marketing profit.

---

# 110. SCENARIO E

## Bad Influencer Campaign

Spend:

~300 000 ₸.

Revenue:

350–450k.

Attributed Gross Profit:

below ad spend.

Expected:

negative marketing profit.

---

# 111. SCENARIO F

## LTV vs CAC

Instagram:

lower CAC.

Higher initial purchase.

Low repeat.

Google:

higher CAC.

Lower initial purchase.

Higher repeat.

After months:

Google customer LTV significantly higher.

---

# 112. SCENARIO G

## Excessive Discounts

Salesperson A:

higher revenue.

Higher discount rate.

Salesperson B:

slightly lower revenue.

Higher gross profit.

AI должен объяснить разницу.

---

# 113. SCENARIO H

## Size Curve

L / XL sell faster.

S / XXL slower.

Purchase Recommendation должен учитывать size curve.

---

# 114. SCENARIO I

## Stockout Opportunity

Popular size заканчивается до конца demo period.

После stockout:

model sales decline.

System может показывать:

estimated lost opportunity.

Но не выдавать estimate за fact.

---

# 115. SCENARIO J

## Slow Store

Store показывает:

Revenue down.

Transactions down.

Average check relatively stable.

Expected:

system определяет main driver = transaction decline.

---

# 116. DEMO DATA PRINCIPLE

Demo Data не должны быть случайным Faker dump.

Данные должны рассказывать одну историю.

Если открыть:

Product

↓

Sales

↓

Customer

↓

Campaign

↓

Inventory

цифры должны совпадать.

---

# 117. DEMO DETERMINISM

Использовать deterministic random seed.

Critical scenarios A–J должны всегда существовать.

---

# 118. DEMO FACTORIES

Создать:

CompanyFactory

StoreFactory

WarehouseFactory

BrandFactory

CategoryFactory

ProductFactory

ProductVariantFactory

CustomerFactory

CampaignFactory

SaleFactory.

---

# 119. DEMO SEEDERS

Создать:

DemoSeeder

DemoCompanySeeder

DemoUsersSeeder

DemoCatalogSeeder

DemoInventorySeeder

DemoCustomersSeeder

DemoMarketingSeeder

DemoSalesSeeder

DemoReturnsSeeder

DemoTransfersSeeder

DemoScenariosSeeder.

---

# 120. DEMO SEED ORDER

DemoSeeder запускает всё в правильном порядке.

---

# 121. DEMO RESET

Super Admin:

Reset Demo Company.

Процесс:

- удалить demo tenant;
- удалить связанные данные;
- пересоздать DemoSeeder.

Никогда не затрагивать real tenants.

---

# 122. DEMO BADGE

Demo tenant показывает:

**DEMO**

в UI.

---

# 123. PUBLIC DEMO

На главной:

**Посмотреть Demo**

↓

автоматический вход Demo Owner.

---

# 124. PUBLIC DEMO SECURITY

Public demo:

не может:

- delete company;
- change user passwords;
- damage demo;
- execute destructive operations.

---

# 125. DEMO PRESENTATION FLOW

На Digital Bridge demo проходит:

## Step 1

Dashboard.

## Step 2

Dead Stock.

## Step 3

Low Stock.

## Step 4

Transfer Recommendation.

## Step 5

Marketing Campaign Comparison.

## Step 6

Customer LTV.

## Step 7

Ask Your Business.

---

# 126. DEMO AI QUESTION

Главный question:

> Что мне сделать сегодня, чтобы увеличить прибыль?

AI должен использовать текущие demo facts.

---

# 127. FINANCIAL CONSISTENCY

Все KPI должны рассчитываться.

Revenue =
sum actual sale items.

COGS =
sum cost basis.

Gross Profit =
Revenue − COGS.

Marketing Profit =
Attributed Gross Profit − Ad Spend.

ROAS =
Attributed Revenue / Ad Spend.

CAC =
Ad Spend / New Attributed Customers.

Average Check =
Net Revenue / Completed Sales.

---

# 128. NO HARDCODED KPI

Нельзя hardcode:

- dashboard values;
- charts;
- AI answers;
- campaign results;
- stock numbers.

---

# 129. HISTORICAL CHARTS

Создать:

- Revenue by Day;
- Revenue by Month;
- Gross Profit by Month;
- Transactions;
- Average Check;
- Sales by Store;
- Revenue by Category;
- Marketing Spend vs Revenue;
- New vs Returning;
- Inventory Value.

---

# 130. DEMO PRODUCT IMAGES

Использовать lightweight placeholder/product-style images.

WebP.

Размер:

600–1000 px.

Желательно:

<100 KB.

---

# 131. DEMO SQL DUMP

После stable Demo:

создать:

`demo_database.sql.gz`

Dump не source of truth.

Source of truth:

- migrations;
- factories;
- seeders.

---

# 132. REAL PILOT

Demo architecture = Real architecture.

После Digital Bridge система должна быть готова подключить настоящий магазин.

---

# 133. REAL DATA IMPORT

Подготовить templates:

products.xlsx

inventory.xlsx

customers.xlsx

sales.xlsx

marketing_spend.xlsx.

---

# 134. PS.KZ DEPLOYMENT

Source:

GitHub.

Production:

Plesk Git.

Flow:

Local Development

↓

Codex

↓

Git Commit

↓

GitHub

↓

Plesk Git

↓

mvps.kz.

---

# 135. GIT BRANCHES

Использовать:

`main`

Production.

`develop`

Development.

Feature branches optional.

---

# 136. GIT PRINCIPLE

GitHub является source of truth.

Не редактировать production файлы вручную через File Manager без крайней необходимости.

---

# 137. ENVIRONMENT

`.env` никогда не commit.

Создать:

`.env.example`.

---

# 138. PLESK DOCUMENT ROOT

Laravel `/public` должен быть web root.

Нельзя expose:

- `.env`;
- storage private;
- vendor internals;
- application files.

---

# 139. FRONTEND BUILD

Assets собираются локально.

Production deployment не зависит от Node runtime.

---

# 140. COMPOSER

Composer dependencies устанавливаются средствами доступного Plesk environment.

---

# 141. ARTISAN

Migration / seed / scheduler запускать через доступные Plesk/Laravel mechanisms.

Не рассчитывать на SSH.

---

# 142. SCHEDULER

Laravel Scheduler использовать для:

- AI Daily Brief;
- cleanup;
- data aggregation;
- scheduled reports.

---

# 143. QUEUES

На MVP избегать jobs, требующих постоянный worker.

Если job нужен:

использовать database queue + scheduler processing либо synchronous mode для небольших workloads.

---

# 144. FILE STORAGE

Из-за ограниченного disk:

- optimize images;
- удалять orphaned uploads;
- использовать thumbnails;
- подготовить migration to object storage.

---

# 145. REPOSITORY FILES

Обязательно:

README.md

MASTER_SPEC.md

DEPLOYMENT.md

CHANGELOG.md

.env.example

---

# 146. README

Содержит:

- requirements;
- install;
- local setup;
- migrations;
- seed;
- frontend build;
- test;
- demo.

---

# 147. DEPLOYMENT DOCUMENTATION

DEPLOYMENT.md должен описывать:

- GitHub;
- Plesk Git;
- PHP;
- MySQL;
- Document Root;
- `.env`;
- Composer;
- migrations;
- demo import;
- scheduler;
- rollback.

---

# 148. TESTING

Использовать Laravel tests.

---

# 149. AUTH TESTS

Проверить:

- register;
- login;
- logout;
- permissions.

---

# 150. TENANT TESTS

Обязательный:

TenantIsolationTest.

Company A не может access Company B.

---

# 151. PRODUCT TESTS

Проверить:

- create;
- variants;
- barcode;
- pricing.

---

# 152. INVENTORY TESTS

Проверить:

- receipt;
- sale;
- return;
- transfer;
- adjustment;
- stock balance.

---

# 153. SALE TESTS

Проверить:

- sale total;
- COGS;
- gross profit;
- stock decrease.

---

# 154. MARKETING TESTS

Проверить:

- attribution;
- campaign revenue;
- ROAS;
- CAC;
- marketing profit.

---

# 155. DEMO CONSISTENCY TEST

Создать:

`DemoDataConsistencyTest`

---

# 156. DEMO CONSISTENCY CHECKS

Проверять:

- stock >= 0 unless intentional;
- sale total = items;
- COGS correct;
- campaign revenue correct;
- returns correct;
- transfers balanced;
- customer LTV correct;
- inventory value correct;
- tenant isolation;
- Scenarios A–J exist.

---

# 157. FINANCIAL UNIT TESTS

Критичные финансовые calculations покрыть unit tests.

---

# 158. UX PRINCIPLE

Не создавать интерфейс как ERP 2005 года.

UI должен быть:

- clean;
- modern;
- lightweight;
- visual;
- responsive.

---

# 159. NAVIGATION

Основное меню:

Dashboard

Sales

Products

Inventory

Customers

Marketing

Online Store

AI

Reports

Settings.

---

# 160. OWNER EXPERIENCE

Owner должен получить answer максимум за 2–3 клика.

---

# 161. MOBILE EXPERIENCE

Owner dashboard должен быть удобным на iPhone.

Основные cards:

- sales;
- profit;
- stock alerts;
- AI alerts.

---

# 162. POS UX

POS interface должен быть максимально быстрым.

Focus:

barcode → cart.

---

# 163. AI UX

AI interface напоминает chat.

Но рядом показывать referenced metrics.

Пример:

AI:

«Campaign X убыточна.»

Под ответом:

Spend: 300k

Gross Profit: 165k

Marketing Profit: −135k.

---

# 164. NOTIFICATIONS

Подготовить notification system.

Types:

- low stock;
- dead stock;
- unusual sales decline;
- marketing loss;
- transfer opportunity.

MVP:

in-app notifications.

Later:

email / Telegram / WhatsApp.

---

# 165. FUTURE INTEGRATIONS

Architecture предусмотреть для:

- Kaspi;
- Meta Ads;
- Google Ads;
- TikTok Ads;
- payment gateways;
- fiscal systems;
- accounting systems;
- delivery services.

Не реализовывать все сразу.

---

# 166. API INTEGRATION ARCHITECTURE

Каждая внешняя integration через service adapter.

Пример:

MarketingProviderInterface

CommerceProviderInterface

PaymentProviderInterface.

---

# 167. FUTURE KASPI

В будущем:

- catalog sync;
- stock sync;
- orders;
- prices.

Но не blocking feature для MVP.

---

# 168. FUTURE META ADS

Позже:

автоматический import:

- spend;
- campaign;
- adsets;
- ads;
- clicks.

---

# 169. FUTURE GOOGLE ADS

Аналогично.

---

# 170. FUTURE POS INTEGRATION

Импорт sales из existing retail software.

Это может быть основной route для клиентов, которые не хотят менять кассу.

---

# 171. COMMERCIAL MODEL

Архитектура SaaS должна позволять plans.

Example:

START

BUSINESS

AI.

Не нужно делать production billing на первом этапе.

---

# 172. PLAN LIMITS

Позже configurable:

- stores;
- users;
- products;
- AI requests;
- integrations.

---

# 173. SYSTEM DESIGN PRINCIPLE

Не строить architecture ради architecture.

Приоритет:

1. working;
2. maintainable;
3. understandable;
4. scalable enough;
5. deployable on PS.kz.

---

# 174. CODE QUALITY

Использовать:

- typed methods where practical;
- Form Requests;
- Policies;
- Enums where helpful;
- Services for business logic.

Не помещать сложную business logic в Controllers.

---

# 175. CONTROLLERS

Controllers должны:

- validate/request;
- authorize;
- call service;
- return response.

---

# 176. BUSINESS SERVICES

Пример:

InventoryService

SalesService

MarketingAnalyticsService

RecommendationService

AiBusinessContextService.

---

# 177. DATABASE TRANSACTIONS

Использовать DB transactions для:

- sales;
- returns;
- transfers;
- receipts.

---

# 178. SOFT DELETES

Использовать там, где deletion может влиять на history.

Не удалять historical product/sale records физически без необходимости.

---

# 179. MONEY STORAGE

Деньги хранить безопасно.

Предпочтительно:

integer minor units

или decimal с чётким precision.

Не использовать float.

---

# 180. TIMEZONE

Store timestamps в database consistently.

Company timezone configurable.

Initial:

Asia/Almaty.

---

# 181. LOCALIZATION

Первоначально:

Russian.

Architecture должна позволять:

Kazakh

English.

---

# 182. DEVELOPMENT PHASES

Разрабатывать строго по фазам.

---

# PHASE 0 — FOUNDATION

Создать:

- Laravel project;
- auth;
- companies;
- tenants;
- roles;
- permissions;
- UI shell;
- PS.kz compatible structure;
- migrations;
- Git repository.

---

# PHASE 1 — CATALOG

Создать:

- categories;
- brands;
- products;
- variants;
- images;
- barcode.

---

# PHASE 2 — INVENTORY

Создать:

- stores;
- warehouses;
- receipts;
- movements;
- balances;
- transfers;
- adjustments;
- stock count.

---

# PHASE 3 — SALES

Создать:

- POS;
- sales;
- sale items;
- customers;
- returns;
- salesperson.

---

# PHASE 4 — BUSINESS ANALYTICS

Создать:

- dashboard;
- product analytics;
- store analytics;
- employee analytics;
- low stock;
- dead stock.

---

# PHASE 5 — MARKETING

Создать:

- channels;
- campaigns;
- spend;
- UTM;
- promo;
- attribution;
- ROAS;
- CAC;
- Marketing Profit.

---

# PHASE 6 — ONLINE STORE

Создать:

- storefront;
- catalog;
- product page;
- cart;
- orders;
- reservations.

---

# PHASE 7 — RECOMMENDATIONS

Создать rules engine:

- REORDER;
- TRANSFER;
- DISCOUNT;
- DO_NOT_REORDER;
- DEAD_STOCK.

---

# PHASE 8 — DEMO INTELLIGENCE

Создать:

- full Demo Dataset;
- 6 month history;
- Scenarios A–J;
- public demo;
- demo reset;
- DemoDataConsistencyTest.

---

# PHASE 9 — AI

Создать:

- AI Providers;
- Ask Your Business;
- Daily Brief;
- explanations;
- business context builder.

---

# PHASE 10 — IMPORT / EXPORT

Создать:

- products import;
- stock import;
- customers import;
- sales import;
- marketing import;
- export.

---

# PHASE 11 — PRODUCTION HARDENING

Проверить:

- performance;
- indexes;
- security;
- tests;
- tenant isolation;
- deployment.

---

# PHASE 12 — PS.KZ DEPLOYMENT

Развернуть:

mvps.kz

и Demo Tenant.

---

# 183. CODEX DEVELOPMENT RULES

Codex должен соблюдать следующие правила.

---

# 184. NEVER BUILD EVERYTHING AT ONCE

Не пытаться реализовать весь MASTER_SPEC одной итерацией.

---

# 185. BEFORE EACH PHASE

Codex должен:

1. прочитать MASTER_SPEC;
2. изучить существующий код;
3. описать краткий implementation plan;
4. проверить зависимости.

---

# 186. AFTER EACH PHASE

Обязательно:

1. run tests;
2. fix tests;
3. review migrations;
4. run lint/format if available;
5. update documentation;
6. commit.

---

# 187. GIT COMMITS

Коммиты должны быть логическими.

Пример:

`feat: add product catalog and variants`

а не:

`update stuff`

---

# 188. NO MOCK BUSINESS LOGIC

Mock можно использовать для frontend prototype.

Но к завершению соответствующей Phase:

реальная database implementation обязательна.

---

# 189. NO HARDCODED DEMO

Demo values должны быть database-driven.

---

# 190. NO SECRET LEAKAGE

Перед commit:

проверять:

- API keys;
- passwords;
- `.env`;
- DB credentials.

---

# 191. MIGRATION SAFETY

Новые migrations не должны уничтожать production data без явной необходимости.

---

# 192. DOCUMENTATION

При существенном architectural decision обновить:

README / MASTER_SPEC / CHANGELOG.

---

# 193. MVP ACCEPTANCE CRITERIA

MVP считается готовым для Digital Bridge если:

1. `mvps.kz` открывается.
2. Landing объясняет product за 10 секунд.
3. Есть Public Demo.
4. Demo Dashboard заполнен.
5. Есть Products.
6. Есть Variants.
7. Есть Inventory.
8. Есть 3 stores.
9. Есть POS/Sales.
10. Есть Customers.
11. Есть Marketing.
12. Есть campaign profitability.
13. Есть dead stock.
14. Есть low stock.
15. Есть transfer recommendation.
16. Есть size analytics.
17. Есть storefront.
18. Есть AI Copilot.
19. AI использует реальные database metrics.
20. Demo Scenarios A–J работают.
21. Все основные KPI математически сходятся.
22. UI работает на iPhone.
23. Tenant isolation tests проходят.
24. Production deployment работает на PS.kz.

---

# 194. DIGITAL BRIDGE DEMO SCRIPT

Demo должен укладываться примерно в 3–5 минут.

---

## STEP 1

Открыть:

mvps.kz

Показать:

> Весь магазин. Одна система.

---

## STEP 2

Нажать:

**Посмотреть Demo**

---

## STEP 3

Dashboard:

показать:

- revenue;
- profit;
- inventory;
- marketing;
- alerts.

---

## STEP 4

Открыть AI Insight:

> В 1.98 млн ₸ заморожено в медленно продающейся куртке.

---

## STEP 5

Открыть Low Stock:

> XL почти закончился.

---

## STEP 6

Открыть Transfer:

> Переместить товар между магазинами.

---

## STEP 7

Открыть Marketing:

показать:

Successful Campaign

против

Unprofitable Influencer Campaign.

---

## STEP 8

Показать:

Revenue

не равно

Profit.

---

## STEP 9

Открыть Customer:

показать LTV.

---

## STEP 10

AI question:

> Что мне сделать сегодня, чтобы увеличить прибыль?

AI отвечает из реальных данных.

---

# 195. PRODUCT SUCCESS METRIC

Главный показатель успеха MVP:

владелец магазина после демонстрации должен сказать:

> **«Я хочу видеть такие данные по своему магазину.»**

Не:

> «Красивый сайт.»

---

# 196. PRODUCT NORTH STAR

MVPs Retail должен постепенно стать системой, которая соединяет:

**товар**

+

**деньги**

+

**клиента**

+

**маркетинг**

+

**операционную деятельность**

и превращает их в:

**понятные решения владельцу бизнеса.**

---

# 197. FINAL PRODUCT PRINCIPLE

Не пытаться создать продукт, которого не существует на рынке.

Цель:

создать существующий класс retail-систем:

- проще;
- удобнее;
- современнее;
- дешевле;
- лучше адаптированный под fashion retail;
- лучше адаптированный под Казахстан;
- с сильной сквозной аналитикой;
- с полезным AI.

---

# FINAL VISION

### MVPs Retail

**Весь магазин. Одна система.**

Товары.  
Склад.  
Продажи.  
Клиенты.  
Сайт.  
Маркетинг.  
Прибыль.  
AI.

### От рекламного тенге до чистой прибыли.