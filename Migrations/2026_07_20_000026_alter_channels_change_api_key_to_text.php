<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MODIFY 语法仅 MySQL 支持，sqlite 等驱动跳过
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        DB::statement("ALTER TABLE `app_cmspro_aiproxy_channels` MODIFY `api_key` TEXT COMMENT 'API密钥加密存储'");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        DB::statement("ALTER TABLE `app_cmspro_aiproxy_channels` MODIFY `api_key` VARCHAR(500) COMMENT 'API密钥加密存储'");
    }
};
