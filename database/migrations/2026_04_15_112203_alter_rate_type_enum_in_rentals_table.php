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
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('rentals', function (Blueprint $table) {
                $table->string('rate_type')->default('yearly')->change();
            });

            return;
        }

        DB::statement("ALTER TABLE rentals MODIFY COLUMN rate_type ENUM('daily', 'weekly', 'monthly', 'yearly') DEFAULT 'yearly'");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            return;
        }

        DB::statement("ALTER TABLE rentals MODIFY COLUMN rate_type ENUM('daily', 'weekly', 'monthly') DEFAULT 'daily'");
    }
};
