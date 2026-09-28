<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One explicit pointer: public login must never choose an arbitrary is_demo tenant.
        Schema::create('demo_instances', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->foreignId('company_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->unsignedInteger('seed')->default(20260401);
            $t->string('version', 30)->nullable();
            $t->timestamps();
        });
        DB::table('demo_instances')->insert(['id' => 1, 'seed' => 20260401]);
    }

    public function down(): void
    {
        throw new RuntimeException('Keep the demo registry and its tenant together.');
    }
};
