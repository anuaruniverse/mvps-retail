<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CheckProduction extends Command
{
    protected $signature = 'retail:check-production';

    protected $description = 'Read-only deployment checks; never prints credentials or changes configuration';

    public function handle(): int
    {
        $checks = [
            'APP_ENV=production' => app()->environment('production'),
            'Debug disabled' => ! config('app.debug'),
            'Application key configured' => filled(config('app.key')),
            'HTTPS application URL' => str_starts_with((string) config('app.url'), 'https://'),
            'Secure, HttpOnly, SameSite session cookie' => config('session.secure') === true && config('session.http_only') === true && in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Persistent sessions' => in_array(config('session.driver'), ['file', 'database', 'redis'], true),
            'Persistent shared cache for locks/quotas' => in_array(config('cache.default'), ['file', 'database', 'redis'], true),
            'MySQL/MariaDB target' => in_array(config('database.default'), ['mysql', 'mariadb'], true),
            'Production assets built; no Vite hot file' => is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot')),
            'No public environment file' => ! file_exists(public_path('.env')),
            'Writable private storage' => is_dir(storage_path('app/private')) && is_writable(storage_path('app/private')) && is_writable(storage_path('framework')) && is_writable(base_path('bootstrap/cache')),
            'Configuration/routes cached' => app()->configurationIsCached() && app()->routesAreCached(),
        ];
        try {
            DB::select('SELECT 1');
            $checks['Database connection'] = true;
            $applied = Schema::hasTable('migrations') ? DB::table('migrations')->pluck('migration')->all() : [];
            $expected = array_map(fn ($path) => basename($path, '.php'), glob(database_path('migrations/*.php')) ?: []);
            $checks['All migrations applied'] = ! array_diff($expected, $applied);
        } catch (\Throwable) {
            $checks['Database connection and migrations'] = false;
        }
        foreach (['pdo_mysql', 'gd', 'zip', 'dom', 'simplexml', 'xmlreader', 'xmlwriter', 'mbstring', 'bcmath'] as $extension) {
            $checks['PHP extension: '.$extension] = extension_loaded($extension);
        }
        foreach ($checks as $label => $ok) {
            $this->line(($ok ? 'PASS' : 'FAIL').'  '.$label);
        }
        $this->newLine();
        $this->line('Also verify on the target host: HTTPS/proxy, document root, cron, restore from backup, concurrency, resource limits and API access. This command cannot certify them.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
