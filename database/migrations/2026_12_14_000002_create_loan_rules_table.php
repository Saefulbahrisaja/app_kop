<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabel ini sudah ada pada dump database; jangan membuatnya ulang.
        if (Schema::hasTable('loan_rules')) {
            return;
        }

        Schema::create('loan_rules', function (Blueprint $table) {
            $table->id();
            $table->integer('min_year');
            $table->integer('max_year')->nullable();
            $table->bigInteger('max_nominal');
            $table->integer('max_tenor');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_rules');
    }
};
