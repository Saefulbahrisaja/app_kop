<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Terima status dari skema lama maupun skema target sebelum memetakan data.
        Schema::table('tarik_simpanan', function (Blueprint $table) {
            $table->enum('status', [
                'PENDING',
                'APPROVED_BENDAHARA',
                'APPROVED_KETUA',
                'PAID',
                'REJECTED',
                'PENDING_BENDAHARA',
                'PENDING_KETUA',
                'APPROVED',
                'CAIR',
            ])->default('PENDING')->change();

            // ================= APPROVAL =================
            $table->foreignId('bendahara_id')->nullable()->after('status');
            $table->timestamp('bendahara_approved_at')->nullable();
            $table->foreignId('ketua_id')->nullable();
            $table->timestamp('ketua_approved_at')->nullable();

            // ================= PENCAIRAN =================
            $table->foreignId('dicairkan_by')->nullable();
            $table->timestamp('cair_at')->nullable();
            $table->text('note')->nullable();
        });

        // Normalisasi nilai lama tanpa menghapus atau menolak baris yang sudah ada.
        DB::table('tarik_simpanan')->where('status', 'PENDING_BENDAHARA')
            ->update(['status' => 'PENDING']);
        DB::table('tarik_simpanan')->where('status', 'PENDING_KETUA')
            ->update(['status' => 'APPROVED_BENDAHARA']);
        DB::table('tarik_simpanan')->where('status', 'APPROVED')
            ->update(['status' => 'APPROVED_KETUA']);
        DB::table('tarik_simpanan')->where('status', 'CAIR')
            ->update(['status' => 'PAID']);

        Schema::table('tarik_simpanan', function (Blueprint $table) {
            $table->enum('status', [
                'PENDING',
                'APPROVED_BENDAHARA',
                'APPROVED_KETUA',
                'PAID',
                'REJECTED',
            ])->default('PENDING')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tarik_simpanan', function (Blueprint $table) {
            $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED'])
                ->default('PENDING')->change();
        });
    }
};
