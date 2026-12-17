<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('creator_posts', function (Blueprint $table): void {
            $table->string('id', 30)->primary();
            $table->string('tenant_id', 30);
            $table->string('customer_id', 30);
            $table->text('body');
            $table->json('images');
            $table->string('storage_driver')->nullable();
            $table->timestampTz('created_at');
            $table->foreign('tenant_id')->references('id')->on('partner_tenants')->cascadeOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
            $table->index(['tenant_id', 'created_at', 'id']);
            $table->index(['tenant_id', 'customer_id']);
        });

        Schema::create('creator_follows', function (Blueprint $table): void {
            $table->string('tenant_id', 30);
            $table->string('customer_id', 30);
            $table->string('source_name', 120);
            $table->primary(['tenant_id', 'customer_id', 'source_name']);
            $table->foreign('tenant_id')->references('id')->on('partner_tenants')->cascadeOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_follows');
        Schema::dropIfExists('creator_posts');
    }
};
