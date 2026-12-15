<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The Telegram message that shows a lottery's live ticket board, edited in place on every change.
        DB::unprepared(<<<'SQL'
CREATE TABLE telegram_boards (
  lottery_id  bigint PRIMARY KEY REFERENCES lotteries(id) ON DELETE CASCADE,
  chat_id     varchar(80) NOT NULL,
  message_id  bigint NOT NULL,
  updated_at  timestamptz
);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TABLE IF EXISTS telegram_boards');
    }
};
