<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // A lottery may now have up to 100,000 tickets (was 5,000).
        DB::unprepared(<<<'SQL'
DO $$
DECLARE c text;
BEGIN
  FOR c IN SELECT conname FROM pg_constraint
           WHERE conrelid = 'lotteries'::regclass AND contype = 'c'
             AND pg_get_constraintdef(oid) LIKE '%ticket_count%' AND pg_get_constraintdef(oid) LIKE '%5000%'
  LOOP
    EXECUTE format('ALTER TABLE lotteries DROP CONSTRAINT %I', c);
  END LOOP;
END $$;
ALTER TABLE lotteries DROP CONSTRAINT IF EXISTS lotteries_ticket_count_range;
ALTER TABLE lotteries ADD CONSTRAINT lotteries_ticket_count_range CHECK (ticket_count BETWEEN 1 AND 100000);
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE lotteries DROP CONSTRAINT IF EXISTS lotteries_ticket_count_range; ALTER TABLE lotteries ADD CHECK (ticket_count BETWEEN 1 AND 5000);');
    }
};
