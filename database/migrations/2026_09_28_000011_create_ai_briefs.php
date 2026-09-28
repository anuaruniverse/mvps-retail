<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('ai_provider', 16)->nullable();
            $table->boolean('ai_enabled')->default(false);
            $table->boolean('ai_daily_brief')->default(false);
        });
        Schema::create('ai_briefs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->date('brief_date');
            $table->json('context');
            $table->json('answer');
            $table->timestamps();
            $table->unique(['company_id', 'brief_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_briefs');
        Schema::table('companies', fn (Blueprint $table) => $table->dropColumn(['ai_provider', 'ai_enabled', 'ai_daily_brief']));
    }
};
