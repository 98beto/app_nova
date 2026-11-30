<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('purpose');
            $table->string('provider')->default('paypal');
            $table->string('provider_order_id')->nullable()->unique();
            $table->string('provider_capture_id')->nullable()->unique();
            $table->decimal('amount', 12, 2);
            $table->char('currency', 3);
            $table->string('status')->default('created');
            $table->json('provider_response')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['application_id', 'status']);
            $table->index(['purpose', 'status']);
        });

        Schema::table('downloads', function (Blueprint $table): void {
            $table->foreignId('payment_id')->nullable()->unique()->constrained()->restrictOnDelete();
        });

        Schema::create('developer_earnings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('developer_id')->constrained('developer_profiles')->restrictOnDelete();
            $table->foreignId('download_id')->unique()->constrained()->restrictOnDelete();
            $table->decimal('gross_amount', 12, 2);
            $table->decimal('commission_amount', 12, 2);
            $table->decimal('net_amount', 12, 2);
            $table->string('status')->default('pending');
            $table->timestampTz('available_at')->nullable();
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['developer_id', 'status', 'available_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_purpose_check CHECK (purpose IN ('developer_activation', 'application_purchase'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_provider_check CHECK (provider IN ('paypal'))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('created', 'approved', 'completed', 'failed', 'denied', 'refunded'))");
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_non_negative CHECK (amount >= 0)');
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_currency_uppercase CHECK (currency = upper(currency))');
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_completed_at CHECK ((status IN ('completed', 'refunded') AND paid_at IS NOT NULL) OR (status IN ('created', 'approved', 'failed', 'denied') AND paid_at IS NULL))");
            DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_purpose_application CHECK ((purpose = 'application_purchase' AND application_id IS NOT NULL) OR (purpose = 'developer_activation' AND application_id IS NULL))");
            DB::statement('ALTER TABLE downloads ADD CONSTRAINT downloads_paid_requires_payment CHECK ((price_paid = 0) OR (payment_id IS NOT NULL))');
            DB::statement("ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_status_check CHECK (status IN ('pending', 'available', 'paid', 'reversed'))");
            DB::statement('ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_gross_non_negative CHECK (gross_amount >= 0)');
            DB::statement('ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_commission_non_negative CHECK (commission_amount >= 0)');
            DB::statement('ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_net_non_negative CHECK (net_amount >= 0)');
            DB::statement('ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_amount_breakdown CHECK (gross_amount = commission_amount + net_amount)');
            DB::statement("ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_available_at CHECK ((status <> 'available') OR (available_at IS NOT NULL))");
            DB::statement("ALTER TABLE developer_earnings ADD CONSTRAINT developer_earnings_paid_at CHECK ((status <> 'paid') OR (paid_at IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('developer_earnings');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE downloads DROP CONSTRAINT IF EXISTS downloads_paid_requires_payment');
        }

        Schema::table('downloads', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_id');
        });

        Schema::dropIfExists('payments');
    }
};
