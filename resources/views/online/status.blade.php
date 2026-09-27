{{ ['reserved'=>'В резерве','completed'=>'Выдан','cancelled'=>'Отменён','expired'=>'Резерв истёк'][$order->status] ?? $order->status }}
