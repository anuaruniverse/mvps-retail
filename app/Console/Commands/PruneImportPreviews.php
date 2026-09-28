<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneImportPreviews extends Command
{
    protected $signature = 'retail:prune-imports';

    protected $description = 'Remove expired encrypted import payloads and abandoned export temp files';

    public function handle(): int
    {
        // Maintenance-only update across tenants, never business records.
        DB::table('data_imports')->where('expires_at', '<', now())->whereNotNull('payload')->update(['payload' => null, 'mapping' => null, 'status' => 'expired', 'updated_at' => now()]);
        foreach (glob(storage_path('app/private/exports/export-*')) ?: [] as $path) {
            if (is_file($path) && filemtime($path) < time() - 86400) {
                unlink($path);
            }
        }

        return self::SUCCESS;
    }
}
