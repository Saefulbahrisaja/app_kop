<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cloud_dues_settings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('monthly_amount')->default(0);
            $table->timestamps();
        });

        Schema::create('cloud_dues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('user')->cascadeOnDelete();
            $table->date('period');
            $table->unsignedBigInteger('amount');
            $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED'])->default('PENDING');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('note', 500)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'period']);
        });

        DB::table('cloud_dues_settings')->insert([
            'id' => 1, 'monthly_amount' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cloud_dues');
        Schema::dropIfExists('cloud_dues_settings');
    }
};
