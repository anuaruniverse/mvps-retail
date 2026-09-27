<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case Receipt = 'receipt';
    case Sale = 'sale';
    case Return = 'return';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case Adjustment = 'adjustment';
    case WriteOff = 'write_off';
    case Reservation = 'reservation';
    case ReservationRelease = 'reservation_release';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Приёмка',self::Sale => 'Продажа',self::Return => 'Возврат',self::TransferOut => 'Перемещение: расход',self::TransferIn => 'Перемещение: приход',self::Adjustment => 'Корректировка',self::WriteOff => 'Списание',self::Reservation => 'Резерв',self::ReservationRelease => 'Снятие резерва'
        };
    }
}
