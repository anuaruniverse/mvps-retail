<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_imports', fn (Blueprint $table) => $table->index('expires_at', 'imports_expiration'));
    }

    public function down(): void
    {
        Schema::table('data_imports', fn (Blueprint $table) => $table->dropIndex('imports_expiration'));
    }
};
