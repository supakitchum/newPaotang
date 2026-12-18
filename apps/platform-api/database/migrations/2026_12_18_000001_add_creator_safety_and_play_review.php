<?php

use Database\Seeders\DefaultRbacMenuSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_announcements', function (Blueprint $table): void {
            $table->string('play_source', 120)->nullable();
        });
        Schema::table('creator_posts', function (Blueprint $table): void {
            $table->timestampTz('hidden_at')->nullable();
            $table->boolean('requires_review')->default(false);
            $table->timestampTz('play_approved_at')->nullable();
            $table->index(['tenant_id', 'hidden_at', 'play_approved_at']);
        });
        Schema::create('creator_members', function (Blueprint $table): void {
            $this->owner($table);
            $table->string('rules_version', 24)->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('suspended_at')->nullable();
            $table->primary(['tenant_id', 'customer_id']);
        });
        Schema::create('creator_blocks', function (Blueprint $table): void {
            $this->owner($table);
            $this->customer($table, 'blocked_id');
            $table->timestampTz('created_at')->useCurrent();
            $table->primary(['tenant_id', 'customer_id', 'blocked_id']);
        });
        Schema::create('creator_reports', function (Blueprint $table): void {
            $table->id();
            $this->owner($table);
            $this->customer($table, 'author_id');
            $table->string('post_id', 30);
            $table->string('target', 10);
            $table->string('reason', 500);
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('resolved_at')->nullable();
            $table->unique(['tenant_id', 'customer_id', 'post_id', 'target'], 'unique_creator_report');
            $table->index(['tenant_id', 'resolved_at', 'id']);
        });
        Schema::create('creator_decisions', function (Blueprint $table): void {
            $table->id();
            $this->owner($table);
            $table->string('post_id', 30);
            $table->unsignedBigInteger('report_id')->nullable();
            $table->string('admin_id', 64);
            $table->string('action', 24);
            $table->string('reason', 500);
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['tenant_id', 'id']);
        });

        (new DefaultRbacMenuSeeder)->installCommunity();
    }

    private function owner(Blueprint $table): void
    {
        $table->string('tenant_id', 30);
        $table->foreign('tenant_id')->references('id')->on('partner_tenants')->cascadeOnDelete();
        $this->customer($table, 'customer_id');
    }

    private function customer(Blueprint $table, string $column): void
    {
        $table->string($column, 30);
        $table->foreign($column)->references('id')->on('customers')->cascadeOnDelete();
    }

    public function down(): void
    {
        foreach (['creator_decisions', 'creator_reports', 'creator_blocks', 'creator_members'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('creator_posts', function (Blueprint $table): void {
            $table->dropIndex(['tenant_id', 'hidden_at', 'play_approved_at']);
            $table->dropColumn(['hidden_at', 'play_approved_at', 'requires_review']);
        });
        Schema::table('tenant_announcements', fn (Blueprint $table) => $table->dropColumn('play_source'));
    }
};
