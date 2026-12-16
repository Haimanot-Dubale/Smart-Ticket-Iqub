<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Logos are small images stored as data URLs (Render's disk is wiped on every deploy).
        DB::unprepared(<<<'SQL'
ALTER TABLE lotteries ADD COLUMN logo_data text;
ALTER TABLE users ADD COLUMN shop_logo text;
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE lotteries DROP COLUMN logo_data; ALTER TABLE users DROP COLUMN shop_logo;');
    }
};
