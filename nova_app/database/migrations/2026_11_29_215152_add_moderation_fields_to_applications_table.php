<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table): void {
            $table->text('rejection_reason')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->index(['status', 'submitted_at']);
        });

        DB::table('applications')->update(['submitted_at' => DB::raw('created_at')]);
        DB::table('applications')->whereNotNull('published_at')->update(['reviewed_at' => DB::raw('published_at')]);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE applications ADD CONSTRAINT applications_rejection_reason_status CHECK (rejection_reason IS NULL OR status IN ('rejected', 'unpublished'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE applications DROP CONSTRAINT IF EXISTS applications_rejection_reason_status');
        }

        Schema::table('applications', function (Blueprint $table): void {
            $table->dropIndex(['status', 'submitted_at']);
            $table->dropColumn(['rejection_reason', 'submitted_at', 'reviewed_at']);
        });
    }
};
