<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('settings', function (Blueprint $table) {
                $table->json('value')->nullable()->change();
            });

            return;
        }

        // Bungkus value lama jadi JSON string
        DB::statement('
        UPDATE settings
        SET value = JSON_QUOTE(value)
        WHERE value IS NOT NULL
          AND JSON_VALID(value) = 0
    ');

        DB::statement('
        ALTER TABLE settings
        MODIFY value JSON NULL
    ');
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('settings', function (Blueprint $table) {
                $table->text('value')->nullable()->change();
            });

            return;
        }

        DB::statement('
            ALTER TABLE settings
            MODIFY value TEXT NULL
        ');
    }
};
