<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user', function (Blueprint $table) {
            if (! Schema::hasColumn('user', 'status')) {
                $table->enum('status', ['pending', 'active', 'rejected'])
                    ->default('pending')->after('role');
            }
            if (! Schema::hasColumn('user', 'verified_at')) {
                $table->dateTime('verified_at')->nullable()->after('status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('user', function (Blueprint $table) {
            $table->dropColumn(['status', 'verified_at']);
        });
    }
};
