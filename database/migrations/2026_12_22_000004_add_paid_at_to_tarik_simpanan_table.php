<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('tarik_simpanan', 'paid_at')) {
            Schema::table('tarik_simpanan', function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable();
            });
        }

        DB::table('tarik_simpanan')->where('status', 'PAID')->whereNull('paid_at')->update([
            'paid_at' => DB::raw('updated_at'),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('tarik_simpanan', 'paid_at')) {
            Schema::table('tarik_simpanan', function (Blueprint $table) {
                $table->dropColumn('paid_at');
            });
        }
    }
};
