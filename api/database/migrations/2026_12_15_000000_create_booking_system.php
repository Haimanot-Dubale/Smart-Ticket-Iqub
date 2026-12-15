<?php

use App\Models\SmsTemplate;
use App\Models\User;
use App\Support\SmsPresets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE users
  ADD COLUMN agent_code varchar(12),
  ADD COLUMN telebirr_phone varchar(13) CHECK (telebirr_phone ~ '^\+251[79][0-9]{8}$'),
  ADD COLUMN cbe_account varchar(30),
  ADD COLUMN account_holder varchar(100),
  ADD COLUMN other_bank_name varchar(60),
  ADD COLUMN other_bank_account varchar(30),
  ADD COLUMN shop_enabled boolean NOT NULL DEFAULT true,
  ADD COLUMN shop_message varchar(300),
  ADD COLUMN booking_hold_minutes integer NOT NULL DEFAULT 30 CHECK (booking_hold_minutes BETWEEN 10 AND 1440),
  ADD COLUMN notify_sms boolean NOT NULL DEFAULT false;
CREATE UNIQUE INDEX users_agent_code_unique ON users (upper(agent_code));

CREATE TABLE bookings (
  id               bigserial PRIMARY KEY,
  reference        varchar(10) NOT NULL UNIQUE,
  agent_id         bigint NOT NULL REFERENCES users(id),
  lottery_id       bigint NOT NULL REFERENCES lotteries(id) ON DELETE CASCADE,
  customer_name    varchar(100) NOT NULL,
  customer_phone   varchar(13) NOT NULL CHECK (customer_phone ~ '^\+251[79][0-9]{8}$'),
  ticket_numbers   jsonb NOT NULL,
  ticket_count     smallint NOT NULL CHECK (ticket_count BETWEEN 1 AND 20),
  amount           numeric(14,2) NOT NULL CHECK (amount > 0),
  status           varchar(10) NOT NULL DEFAULT 'pending'
                   CHECK (status IN ('pending','confirmed','rejected','expired','cancelled')),
  payment_method   varchar(10) CHECK (payment_method IN ('telebirr','cbe','other')),
  payment_ref      varchar(60),
  paid_claimed_at  timestamptz,
  expires_at       timestamptz NOT NULL,
  decided_at       timestamptz,
  decided_by       bigint REFERENCES users(id),
  note             varchar(200),
  ip               varchar(45),
  created_at       timestamptz,
  updated_at       timestamptz
);
CREATE INDEX bookings_agent_status_index ON bookings (agent_id, status);
CREATE INDEX bookings_pending_expiry_index ON bookings (expires_at) WHERE status = 'pending';
CREATE INDEX bookings_lottery_index ON bookings (lottery_id);
CREATE INDEX bookings_phone_index ON bookings (customer_phone);
SQL);

        // Every existing agent gets a shop code; the agent or an admin can change it later.
        foreach (User::where('role', 'agent')->whereNull('agent_code')->get() as $agent) {
            $agent->forceFill(['agent_code' => User::newAgentCode()])->save();
        }

        foreach (SmsPresets::templates() as $key => $t) {
            if (in_array($key, ['booked', 'agentnew'], true)) {
                SmsTemplate::firstOrCreate(['key' => $key], ['label' => $t['label'], 'body' => $t['body'], 'enabled' => $t['enabled'] ?? true]);
            }
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS bookings;
DROP INDEX IF EXISTS users_agent_code_unique;
ALTER TABLE users
  DROP COLUMN agent_code, DROP COLUMN telebirr_phone, DROP COLUMN cbe_account, DROP COLUMN account_holder,
  DROP COLUMN other_bank_name, DROP COLUMN other_bank_account, DROP COLUMN shop_enabled,
  DROP COLUMN shop_message, DROP COLUMN booking_hold_minutes, DROP COLUMN notify_sms;
SQL);
        SmsTemplate::whereIn('key', ['booked', 'agentnew'])->delete();
    }
};
