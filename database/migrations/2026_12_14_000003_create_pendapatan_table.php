<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabel ini sudah ada pada dump database; jangan membuatnya ulang.
        if (Schema::hasTable('pendapatan')) {
            return;
        }

        Schema::create('pendapatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->float('amount');
            $table->date('periode');
            $table->string('note', 255)->nullable();
            $table->enum('type', ['SHU']);
            $table->timestamps();
            $table->foreignId('loan_id')->nullable();

            $table->foreign('user_id', 'pendapatan_user_id_fk')
                ->references('id')->on('user')->cascadeOnDelete();
            $table->foreign('loan_id', 'pendapatan_loan_fk')
                ->references('id')->on('pinjaman')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pendapatan');
    }
};
