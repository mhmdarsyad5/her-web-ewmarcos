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
                $table->string('type')->default('text')->change();
            });

            return;
        }

        DB::statement("
            ALTER TABLE settings
            MODIFY COLUMN type ENUM('text', 'image', 'video', 'color')
            NOT NULL
            DEFAULT 'text'
        ");
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("
            ALTER TABLE settings
            MODIFY COLUMN type ENUM('text', 'image', 'video')
            NOT NULL
            DEFAULT 'text'
        ");
    }
};
