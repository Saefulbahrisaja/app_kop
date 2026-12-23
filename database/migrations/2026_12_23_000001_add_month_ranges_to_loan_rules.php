<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('loan_rules')) {
            return;
        }

        Schema::table('loan_rules', function (Blueprint $table) {
            if (!Schema::hasColumn('loan_rules', 'min_month')) {
                $table->integer('min_month')->nullable();
            }
            if (!Schema::hasColumn('loan_rules', 'max_month')) {
                $table->integer('max_month')->nullable();
            }
        });

        DB::table('loan_rules')
            ->whereNull('min_month')
            ->update(['min_month' => DB::raw('min_year * 12')]);

        DB::table('loan_rules')
            ->whereNull('max_month')
            ->whereNotNull('max_year')
            ->update(['max_month' => DB::raw('max_year * 12')]);
    }

    public function down(): void
    {
        if (!Schema::hasTable('loan_rules')) {
            return;
        }

        Schema::table('loan_rules', function (Blueprint $table) {
            if (Schema::hasColumn('loan_rules', 'min_month')) {
                $table->dropColumn('min_month');
            }
            if (Schema::hasColumn('loan_rules', 'max_month')) {
                $table->dropColumn('max_month');
            }
        });
    }
};
