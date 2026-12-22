<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rat_informasi', function (Blueprint $table) {
            $table->id();
            $table->string('judul', 180);
            $table->date('tanggal_rat');
            $table->string('lokasi')->nullable();
            $table->text('ringkasan_hasil');
            $table->boolean('is_published')->default(true);
            $table->timestamps();
            $table->index(['is_published', 'tanggal_rat']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rat_informasi');
    }
};
