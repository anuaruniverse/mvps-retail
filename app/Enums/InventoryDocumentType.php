<?php

namespace App\Enums;

enum InventoryDocumentType: string
{
    case Receipt = 'receipt';
    case Transfer = 'transfer';
    case Count = 'count';
    case Adjustment = 'adjustment';
    case WriteOff = 'write_off';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Приёмка', self::Transfer => 'Перемещение', self::Count => 'Инвентаризация', self::Adjustment => 'Корректировка', self::WriteOff => 'Списание'
        };
    }
}
