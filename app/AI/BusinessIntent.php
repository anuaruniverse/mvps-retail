<?php

namespace App\AI;

final class BusinessIntent
{
    public const QUESTIONS = [
        'profit' => 'Почему изменилась прибыль?',
        'reorder' => 'Что заказать?',
        'dead' => 'Где заморожены деньги?',
        'marketing' => 'Какая реклама прибыльна?',
        'transfer' => 'Какие товары переместить?',
        'discount' => 'Что уценить?',
        'stores' => 'Какой магазин слабее?',
        'employees' => 'Какой продавец приносит больше прибыли?',
    ];

    public function detect(string $question): ?string
    {
        $q = mb_strtolower($question);
        foreach ([
            'employees' => '/продав|сотрудник/u', 'marketing' => '/реклам|маркетинг|кампан|roas|cac/iu',
            'stores' => '/магазин|точк/u', 'transfer' => '/перемест|перемещ/u',
            'discount' => '/уцен|скидк/u', 'dead' => '/заморож|плохо прода|залеж|неликвид/u',
            'reorder' => '/заказ|закуп|пополн/u', 'profit' => '/прибыл|выруч|продаж/u',
        ] as $intent => $pattern) {
            if (preg_match($pattern, $q)) {
                return $intent;
            }
        }

        return null;
    }
}
