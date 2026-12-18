<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('phone_reuse_digest', 64)->nullable();
            $table->timestampTz('personal_data_erased_at')->nullable();
            $table->timestampTz('support_accessed_at')->nullable();
            $table->index(['tenant_id', 'phone_reuse_digest', 'phone_reuse_after'], 'customer_phone_reuse_digest_idx');
        });
        Schema::table('customer_account_deletion_requests', function (Blueprint $table): void {
            // Existing requests keep their existing behavior. No historical
            // customer data is erased or backfilled by this migration.
            $table->unsignedSmallInteger('erasure_policy_version')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('customers')->whereNotNull('personal_data_erased_at')->exists()) {
            throw new RuntimeException('Keep privacy columns when rolling application code back after data erasure.');
        }
        Schema::table('customer_account_deletion_requests', fn (Blueprint $table) => $table->dropColumn('erasure_policy_version'));
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex('customer_phone_reuse_digest_idx');
            $table->dropColumn(['phone_reuse_digest', 'personal_data_erased_at', 'support_accessed_at']);
        });
    }
};
