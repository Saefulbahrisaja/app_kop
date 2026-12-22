<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('pendapatan', 'status')) {
            Schema::table('pendapatan', function (Blueprint $table) {
                $table->string('status', 16)->default('APPROVED');
            });
        }
        if (! Schema::hasColumn('pendapatan', 'approved_at')) {
            Schema::table('pendapatan', function (Blueprint $table) {
                $table->timestamp('approved_at')->nullable();
            });
        }

        // Keep historical entries in the same recognized state they had before
        // approval tracking was introduced.
        DB::table('pendapatan')->whereNull('approved_at')->update([
            'approved_at' => DB::raw('created_at'),
        ]);

        DB::table('pendapatan')->whereNull('status')->update(['status' => 'APPROVED']);
    }

    public function down(): void
    {
        Schema::table('pendapatan', function (Blueprint $table) {
            $table->dropColumn(['status', 'approved_at']);
        });
    }
};
