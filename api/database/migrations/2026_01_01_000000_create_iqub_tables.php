<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(file_get_contents(database_path('sql/iqub.sql')));
    }

    public function down(): void
    {
        DB::unprepared('
            DROP TABLE IF EXISTS audit_logs, sms_messages, winners, tickets, lottery_prizes, lotteries;
            DROP FUNCTION IF EXISTS iqub_guard_lottery, iqub_guard_child, iqub_winner_must_be_paid, iqub_append_only;
            ALTER TABLE users DROP COLUMN username, DROP COLUMN phone, DROP COLUMN role,
                DROP COLUMN is_active, DROP COLUMN must_change_password, DROP COLUMN created_by;
        ');
    }
};
