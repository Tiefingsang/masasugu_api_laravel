<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('livreur_id')
                ->nullable()
                ->after('user_id')
                ->constrained('users')
                ->onDelete('set null');
            $table->timestamp('assigned_at')->nullable()->after('livreur_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropForeign(['livreur_id']);
            $table->dropColumn(['livreur_id', 'assigned_at']);
        });
    }
};
