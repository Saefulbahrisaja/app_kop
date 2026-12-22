<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('simpanan')
            ->select('user_id', 'type', 'period')
            ->whereNotNull('period')
            ->groupBy('user_id', 'type', 'period')
            ->havingRaw('COUNT(*) > 1')
            ->limit(1)
            ->exists();

        if ($duplicates) {
            throw new RuntimeException(
                'Unique index simpanan tidak dapat dibuat karena ada baris dengan user_id, type, dan period yang duplikat. Tidak ada data yang dihapus; audit duplikasi tersebut lalu jalankan migrasi kembali.'
            );
        }

        Schema::table('simpanan', function ($table) {
            $table->unique(['user_id', 'type', 'period'], 'simpanan_user_type_period_unique');
        });
    }

    public function down(): void
    {
        Schema::table('simpanan', function ($table) {
            $table->dropUnique('simpanan_user_type_period_unique');
        });
    }
};
