<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_imports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('created_by');
            $t->foreign(['created_by', 'company_id'])->references(['id', 'company_id'])->on('users')->restrictOnDelete();
            $t->string('kind', 32);
            $t->string('filename');
            $t->string('status', 20)->default('uploaded');
            $t->longText('payload')->nullable();
            $t->json('mapping')->nullable();
            $t->json('result')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->index(['company_id', 'created_at']);
        });
        Schema::create('import_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('kind', 32);
            $t->string('external_id', 120);
            $t->string('fingerprint', 64);
            $t->unsignedBigInteger('record_id');
            $t->timestamps();
            $t->unique(['company_id', 'kind', 'external_id']);
        });
        Schema::table('sales', fn (Blueprint $t) => $t->boolean('is_historical_import')->default(false));
    }

    public function down(): void
    {
        // Imported business records must retain their origin and idempotency keys.
        throw new RuntimeException('Import history cannot be dropped. Use a forward migration.');
    }
};
