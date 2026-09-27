<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_channels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->string('name', 120);
            $t->string('status', 20)->default('active');
            $t->timestamps();
            $t->unique(['id', 'company_id']);
            $t->unique(['company_id', 'name']);
        });
        Schema::create('marketing_campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('channel_id');
            $t->foreign(['channel_id', 'company_id'])->references(['id', 'company_id'])->on('marketing_channels')->restrictOnDelete();
            $t->string('name', 160);
            $t->date('start_date');
            $t->date('end_date')->nullable();
            $t->string('status', 20)->default('active');
            foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $field) {
                $t->string($field, 160)->nullable();
            }
            $t->string('promo_code', 80)->nullable();
            $t->timestamps();
            $t->unique(['id', 'company_id']);
            $t->unique(['company_id', 'promo_code']);
            $t->unique(['company_id', 'utm_campaign']);
            $t->index(['company_id', 'status', 'start_date']);
        });
        Schema::create('marketing_spends', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('channel_id');
            $t->unsignedBigInteger('campaign_id')->nullable();
            $t->unsignedBigInteger('created_by');
            foreach (['channel_id' => 'marketing_channels', 'campaign_id' => 'marketing_campaigns', 'created_by' => 'users'] as $field => $table) {
                $t->foreign([$field, 'company_id'])->references(['id', 'company_id'])->on($table)->restrictOnDelete();
            }
            $t->date('spent_on');
            $t->unsignedBigInteger('amount');
            $t->string('note', 500)->nullable();
            $t->uuid('request_key');
            $t->timestamps();
            $t->unique(['company_id', 'request_key']);
            $t->index(['company_id', 'spent_on']);
            $t->index(['company_id', 'campaign_id', 'spent_on']);
        });
        Schema::create('sale_attributions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('sale_id');
            $t->unsignedBigInteger('channel_id')->nullable();
            $t->unsignedBigInteger('campaign_id')->nullable();
            $t->unsignedBigInteger('created_by');
            foreach (['sale_id' => 'sales', 'channel_id' => 'marketing_channels', 'campaign_id' => 'marketing_campaigns', 'created_by' => 'users'] as $field => $table) {
                $t->foreign([$field, 'company_id'])->references(['id', 'company_id'])->on($table)->restrictOnDelete();
            }
            $t->string('method', 30);
            $t->string('channel_name', 120)->nullable();
            $t->string('campaign_name', 160)->nullable();
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $field) {
                $t->string($field, 160)->nullable();
            }
            $t->timestamp('created_at');
            $t->unique(['company_id', 'sale_id']);
            $t->index(['company_id', 'campaign_id']);
        });
        Schema::create('marketing_touches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->restrictOnDelete();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('sale_id');
            foreach (['customer_id' => 'customers', 'sale_id' => 'sales'] as $field => $table) {
                $t->foreign([$field, 'company_id'])->references(['id', 'company_id'])->on($table)->restrictOnDelete();
            }
            foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'] as $field) {
                $t->string($field, 160)->nullable();
            }
            $t->timestamp('touched_at');
            $t->unique(['company_id', 'sale_id']);
            $t->index(['company_id', 'customer_id', 'touched_at']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Marketing history must be retained. Restore a verified backup instead.');
    }
};
