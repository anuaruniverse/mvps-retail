# MVPs Retail — дизайн 0.8

Рабочие экраны используют светлый фон, тёмную постоянную навигацию, зелёный акцент и спокойные карточки. Самая заметная метрика — выручка, рядом прибыль, число продаж и средний чек. Фильтры и реальные данные сохраняются; декоративные цифры, неподтверждённые отзывы и обещания доставки не добавлены.

Витрина использует визуальный язык fashion-редакции: крупный serif-заголовок, обложка, светлая сетка товаров, свободное пространство. Каталог и действия покупки доступны без каруселей, автопрокрутки, параллакса и всплывающих предложений. Размер, цвет, наличие и цена остаются рядом с действием добавления в корзину. Без фото конкретного товара отображается явно подписанная SVG-заглушка.

Навигация адаптируется в боковое меню на узких экранах. При открытии фокус переходит на закрытие; Escape закрывает меню и возвращает фокус. Основной экран inert при открытом меню. Есть видимый focus-visible и ссылка перехода к содержимому. Поля на телефоне имеют 16 px; короткие CSS-анимации отключаются через prefers-reduced-motion. Проверка браузера 390/1440 px не является полной сертификацией доступности.

## Основания решений

- [NN/g: visual hierarchy](https://www.nngroup.com/articles/visual-hierarchy-ux-definition/) — размер, контраст и группировка показывают, что важнее и что связано.
- [NN/g: ecommerce homepages and listing pages](https://www.nngroup.com/articles/ecommerce-homepages-listing-pages/) — главная ведёт к ассортименту, карточки и фильтры помогают выбирать.
- [NN/g: ecommerce product pages](https://www.nngroup.com/articles/ecommerce-product-pages/) — заметные сведения о товаре и действии покупки.
- [W3C: prefers-reduced-motion](https://www.w3.org/WAI/WCAG22/Techniques/css/C39) — уважение системной настройки снижения движения.

## Обложка и происхождение

Режим: встроенный image_gen, генерация нового изображения через skill imagegen. Без CLI/API-ключа, без исходных фото людей или товаров.

Файл проекта: `public/images/storefront-editorial-v1.png` (1536 × 1024, около 2,1 МБ). Это иллюстрация настроения, а не фотография имеющегося товара; подпись на витрине сообщает «Редакционный образ · AI-иллюстрация». Оригинал скопирован без редактирования пикселей; кадрирование выполняется CSS object-fit/object-position.

Промпт генерации:

> Use case: photorealistic-natural. Asset type: premium fashion ecommerce homepage hero, landscape 1536x1024. Primary request: sophisticated contemporary editorial fashion photograph, no text. Two adult fashion models, a woman and a man in their late twenties, natural Central Asian features, wearing refined unbranded minimalist autumn clothing, woman in sculptural ivory knit and flowing black tailored trousers, man in dark charcoal wool jacket over light t-shirt and relaxed tailored trousers. Architectural setting: monumental warm limestone courtyard, curved wall, hard late-afternoon side sunlight, long sculptural shadows, quiet editorial attitude, tactile fabric, film-grain realism. Composition: full-body figures standing/walking on the RIGHT TWO THIRDS, left third mostly dark shaded limestone with clean negative space for website type overlay. Warm ivory, deep charcoal, stone taupe palette. Camera: high-end fashion magazine, 50mm natural perspective, subtly candid movement, realistic hands/faces. No logos, no lettering, no watermarks, no collage, no borders. This is a mood image, not a depiction of specific catalog products.

Перед публичным запуском: добавить собственные фото каталога, проверить отображение названия/контактов реального магазина и загрузку обложки на мобильной сети. Для текущих тестовых компаний сохранены явные подписи [ТЕСТ].
