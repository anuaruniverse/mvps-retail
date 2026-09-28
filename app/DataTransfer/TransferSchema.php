<?php

namespace App\DataTransfer;

final class TransferSchema
{
    public const TYPES = [
        'products' => ['Товары и варианты', 'manage_products', 'Одна строка — один SKU. Новые варианты добавляются; существующие записи не перезаписываются.'],
        'inventory' => ['Начальные остатки', 'manage_inventory', 'Только положительные остатки SKU в локациях без складской истории. Для изменения существующих остатков используйте инвентаризацию.'],
        'customers' => ['Клиенты', 'manage_customers', 'Новые клиенты. Совпадения по телефону или email пропускаются без изменения карточек.'],
        'sales' => ['История продаж', 'manage_sales', 'Завершённые чеки из прошлой системы. Учитываются в аналитике без списания текущих остатков. Себестоимость задаётся в файле.'],
        'marketing_spend' => ['Расходы на маркетинг', 'manage_marketing', 'Расходы по существующим каналам и кампаниям. Идентификатор расхода защищает от повторной загрузки.'],
    ];

    // Asterisk denotes a required column. IDs in reference columns always belong to the current tenant.
    public const FIELDS = [
        'products' => ['sku_base' => 'Артикул модели*', 'name' => 'Название модели*', 'sku' => 'SKU*', 'size' => 'Размер*', 'color' => 'Цвет*', 'purchase_price' => 'Закупочная цена*', 'selling_price' => 'Цена продажи*', 'barcode' => 'Штрихкод', 'category_id' => 'ID категории', 'brand_id' => 'ID бренда', 'season' => 'Сезон', 'reorder_point' => 'Порог остатка', 'safety_stock' => 'Страховой запас', 'lead_time_days' => 'Срок поставки, дней'],
        'inventory' => ['external_id' => 'ID строки источника*', 'location_id' => 'ID магазина/склада*', 'sku' => 'SKU*', 'quantity' => 'Количество*', 'unit_cost' => 'Себестоимость единицы*'],
        'customers' => ['external_id' => 'ID клиента источника*', 'name' => 'Имя*', 'phone' => 'Телефон', 'email' => 'Email', 'birthday' => 'Дата рождения', 'gender' => 'Пол: female/male/unspecified'],
        'sales' => ['external_id' => 'ID чека источника*', 'sold_at' => 'Дата и время продажи*', 'location_id' => 'ID магазина*', 'salesperson_id' => 'ID продавца*', 'customer_id' => 'ID клиента', 'sku' => 'SKU*', 'quantity' => 'Количество*', 'unit_price' => 'Цена единицы до скидки*', 'unit_cost' => 'Себестоимость единицы*', 'discount' => 'Скидка на строку', 'payment_method' => 'Оплата: cash/card/mixed*', 'campaign_id' => 'ID кампании'],
        'marketing_spend' => ['external_id' => 'ID расхода источника*', 'spent_on' => 'Дата расхода*', 'channel_id' => 'ID канала*', 'campaign_id' => 'ID кампании', 'amount' => 'Сумма*', 'note' => 'Примечание'],
    ];

    public static function required(string $kind): array
    {
        return array_keys(array_filter(self::FIELDS[$kind], fn ($label) => str_ends_with($label, '*')));
    }
}
