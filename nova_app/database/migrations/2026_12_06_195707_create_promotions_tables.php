<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('message')->nullable();
            $table->string('code', 64)->unique();
            $table->string('discount_type');
            $table->decimal('discount_value', 12, 2);
            $table->boolean('all_applications')->default(false);
            $table->string('audience');
            $table->json('audience_rules')->nullable();
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->index(['is_active', 'starts_at', 'ends_at'], 'promotions_validity_idx');
            $table->index(['created_by', 'created_at'], 'promotions_creator_idx');
        });

        Schema::create('promotion_applications', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->primary(['promotion_id', 'application_id']);
            $table->index('application_id', 'promotion_applications_application_idx');
        });

        Schema::create('promotion_users', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestampTz('assigned_at')->useCurrent();
            $table->primary(['promotion_id', 'user_id']);
            $table->index(['user_id', 'assigned_at'], 'promotion_users_user_idx');
        });

        Schema::table('downloads', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('discount_amount', 12, 2)->default(0);
        });

        Schema::create('promotion_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('promotion_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('download_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('discount_amount', 12, 2);
            $table->timestampTz('redeemed_at')->useCurrent();
            $table->index(['promotion_id', 'user_id', 'redeemed_at'], 'promotion_redemptions_usage_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE promotions ADD CONSTRAINT promotions_code_uppercase CHECK (code = upper(code))');
            DB::statement('ALTER TABLE promotions ADD CONSTRAINT promotions_valid_period CHECK (starts_at < ends_at)');
            DB::statement('ALTER TABLE promotions ADD CONSTRAINT promotions_max_redemptions_positive CHECK (max_redemptions IS NULL OR max_redemptions > 0)');
            DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotions_discount_type_check CHECK (discount_type IN ('percentage', 'fixed'))");
            DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotions_discount_value_range CHECK ((discount_type = 'percentage' AND discount_value > 0 AND discount_value <= 100) OR (discount_type = 'fixed' AND discount_value > 0))");
            DB::statement("ALTER TABLE promotions ADD CONSTRAINT promotions_audience_check CHECK (audience IN ('random', 'selected', 'segment'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_discount_non_negative CHECK (discount_amount >= 0)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_promotion_discount CHECK ((promotion_id IS NULL AND discount_amount = 0) OR (promotion_id IS NOT NULL AND discount_amount > 0))');
            DB::statement('ALTER TABLE promotion_redemptions ADD CONSTRAINT promotion_redemptions_discount_positive CHECK (discount_amount > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_redemptions');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_discount_non_negative');
            DB::statement('ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_promotion_discount');
        }

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn('discount_amount');
        });

        Schema::table('downloads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('promotion_id');
        });

        Schema::dropIfExists('promotion_users');
        Schema::dropIfExists('promotion_applications');
        Schema::dropIfExists('promotions');
    }
};
