<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

class BuildDemo extends Command
{
    protected $signature = 'retail:demo {--end=2026-09-30 : Последний день шестимесячной истории} {--seed=20260401} {--reset : Пересоздать только зарегистрированное демо} {--force : Подтвердить сброс демо}';

    protected $description = 'Создать детерминированное публичное демо MVPs Demo Fashion';

    public function handle(DemoSeeder $seeder): int
    {
        if ($this->option('reset') && ! $this->option('force')) {
            $this->error('Для сброса только демонстрационного tenant нужны --reset --force.');

            return self::FAILURE;
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->option('end')) || ! ctype_digit((string) $this->option('seed'))) {
            $this->error('Неверная дата или seed.');

            return self::FAILURE;
        }
        $id = $seeder->run($this->option('end'), (bool) $this->option('reset'), (int) $this->option('seed'));
        $this->info('Демо готово: company #'.$id.'. Вход: /demo. Повтор без --reset сохраняет существующее демо.');

        return self::SUCCESS;
    }
}
