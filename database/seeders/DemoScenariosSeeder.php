<?php

namespace Database\Seeders;

use App\Demo\DemoContext;
use Illuminate\Database\Seeder;

/** Plans A–J before stock allocation. Every scenario is later executed by the normal domain services. */
class DemoScenariosSeeder extends Seeder
{
    public function run(DemoContext $d): void
    {
        for ($month = 0; $month < 6; $month++) {
            foreach ([4, 12, 24, 24, 6] as $size => $qty) {
                for ($unit = 0; $unit < $qty; $unit++) {
                    $d->event($d->start->addMonths($month)->addDays(1 + ($unit * 7 + $size * 3) % 26)->setTime(11 + $unit % 7, $size * 7), 0, [$d->item(0, $size)], customer: ($unit + $size) % 10 < 6 ? 30 + ($month * 70 + $size * 24 + $unit) % 570 : null, campaign: $unit % 10 < 6 ? 4 + ($month + $size) % 7 : null, scenario: 'A');
                }
            }
        }
        for ($i = 0; $i < 4; $i++) {
            $d->event($d->start->addDays($i)->setTime(12, 0), 0, [$d->item(1, 2)], scenario: 'B');
        }
        $last = $d->end->startOfMonth();
        $d->event($last->addDays(2)->setTime(12, 0), 0, [$d->item(2, 3)], scenario: 'C');
        for ($i = 0; $i < 12; $i++) {
            $d->event($last->addDays($i + 1)->setTime(12, 0), 1, [$d->item(2, 3)], scenario: 'C');
        }
        foreach ([2, 8, 35, 40, 3] as $size => $qty) {
            $d->event($last->addDays(20 + $size)->setTime(12, 0), 0, [$d->item(6, $size, $qty)], scenario: 'H');
        }
        for ($i = 0; $i < 20; $i++) {
            $d->event($last->addDays($i)->setTime(12, 0), 0, [$d->item(7, 3)], scenario: 'I');
        }
        for ($i = 0; $i < 30; $i++) {
            $d->event($last->subMonth()->startOfMonth()->addDays(min($i, $last->subMonth()->daysInMonth - 1))->setTime(12, 0), 2, [$d->item(8, 2)], scenario: 'J');
        }
        for ($i = 0; $i < 15; $i++) {
            $d->event($last->addDays(min($i * 2, $last->daysInMonth - 1))->setTime(12, 0), 2, [$d->item(8, 2)], scenario: 'J');
        }
        for ($i = 0; $i < 55; $i++) {
            $d->event($last->addDays($i % 27)->setTime(13, $i % 60), 0, [$d->item(9, $i % 5)], campaign: 0, scenario: 'D');
        }
        for ($i = 0; $i < 20; $i++) {
            $d->event($last->addDays($i)->setTime(14, 0), 1, [$d->item(10, $i % 5)], campaign: 1, scenario: 'E');
        }
        for ($i = 0; $i < 18; $i++) {
            $d->event($d->start->addDays(10 + $i)->setTime(12, 0), 0, [$d->item(11, $i % 5)], customer: $i, campaign: 2, scenario: 'F');
        }
        for ($i = 18; $i < 30; $i++) {
            for ($m = 0; $m < 6; $m++) {
                $d->event($d->start->addMonths($m)->addDays($i - 15)->setTime(12, 0), 1, [$d->item(12, $i % 5)], customer: $i, campaign: $m === 0 ? 3 : null, scenario: 'F');
            }
        }
        for ($i = 0; $i < 20; $i++) {
            $d->event($last->addDays($i)->setTime(15, 0), 0, [$d->item(4, $i % 5)], person: 1, discount: 2000000, scenario: 'G');
        }
        for ($i = 0; $i < 18; $i++) {
            $d->event($last->addDays($i)->setTime(16, 0), 0, [$d->item(5, $i % 5)], person: 2, scenario: 'G');
        }
    }
}
