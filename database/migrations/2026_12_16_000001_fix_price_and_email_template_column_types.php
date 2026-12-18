<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE `email_templates` MODIFY `subject` TEXT NULL, MODIFY `content` LONGTEXT NULL');

        DB::statement('ALTER TABLE `plans` MODIFY `month_price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00, MODIFY `year_price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00, MODIFY `avg_price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00');

        DB::statement('ALTER TABLE `recurring_plan_charges` MODIFY `price` DECIMAL(10, 2) NOT NULL DEFAULT 0.00');

        DB::statement('ALTER TABLE `admin_users` MODIFY `current_charges` DECIMAL(10, 2) NULL DEFAULT 0.00');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE `email_templates` MODIFY `subject` VARCHAR(191) NOT NULL, MODIFY `content` VARCHAR(191) NOT NULL');

        DB::statement('ALTER TABLE `plans` MODIFY `month_price` DOUBLE NOT NULL, MODIFY `year_price` DOUBLE NOT NULL, MODIFY `avg_price` DOUBLE NOT NULL');

        DB::statement('ALTER TABLE `recurring_plan_charges` MODIFY `price` INT(11) NOT NULL');

        DB::statement('ALTER TABLE `admin_users` MODIFY `current_charges` BIGINT(20) NULL DEFAULT 0');
    }
};