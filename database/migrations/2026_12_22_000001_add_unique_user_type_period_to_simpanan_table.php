<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('simpanan')
            ->select('user_id', 'period')
            ->where('type', 'wajib')
            ->whereNotNull('period')
            ->groupBy('user_id', 'period')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();

        if ($duplicates) {
            throw new RuntimeException(
                'Unique index simpanan wajib tidak dapat dibuat karena ada periode wajib duplikat untuk anggota. Tidak ada data yang dihapus; audit duplikasi tersebut lalu jalankan migrasi kembali.'
            );
        }

        Schema::table('simpanan', function ($table) {
            $table->date('wajib_period_key')->nullable()->storedAs("CASE WHEN type = 'wajib' THEN period ELSE NULL END");
            $table->unique(['user_id', 'wajib_period_key'], 'simpanan_user_wajib_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('simpanan', function ($table) {
            $table->dropUnique('simpanan_user_wajib_period_unique');
            $table->dropColumn('wajib_period_key');
        });
    }
};
