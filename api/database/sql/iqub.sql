-- Smart Ticket Iqub schema (PostgreSQL 13+). Expects Laravel's "users" table to exist.
ALTER TABLE users ALTER COLUMN email DROP NOT NULL;
ALTER TABLE users
  ADD COLUMN username varchar(50),
  ADD COLUMN phone varchar(13),
  ADD COLUMN role varchar(20) NOT NULL DEFAULT 'agent' CHECK (role IN ('super_admin','admin','agent')),
  ADD COLUMN is_active boolean NOT NULL DEFAULT true,
  ADD COLUMN must_change_password boolean NOT NULL DEFAULT true,
  ADD COLUMN created_by bigint REFERENCES users(id);
CREATE UNIQUE INDEX users_username_unique ON users (lower(username));

CREATE TABLE lotteries (
  id           bigserial PRIMARY KEY,
  agent_id     bigint NOT NULL REFERENCES users(id),
  created_by   bigint NOT NULL REFERENCES users(id),
  name         varchar(100) NOT NULL,
  round_no     integer NOT NULL CHECK (round_no > 0),
  ticket_count integer NOT NULL CHECK (ticket_count BETWEEN 1 AND 100000),
  ticket_price numeric(12,2) NOT NULL CHECK (ticket_price > 0),
  hold_hours   integer NOT NULL DEFAULT 24 CHECK (hold_hours BETWEEN 1 AND 720),
  draw_date    date,
  public_code  varchar(12) NOT NULL UNIQUE,
  status       varchar(10) NOT NULL DEFAULT 'active' CHECK (status IN ('active','drawn')),
  drawn_at     timestamptz,
  created_at   timestamptz,
  updated_at   timestamptz,
  CHECK ((status = 'drawn') = (drawn_at IS NOT NULL))
);
CREATE UNIQUE INDEX lotteries_round_unique ON lotteries (agent_id, lower(name), round_no);

CREATE TABLE lottery_prizes (
  id          bigserial PRIMARY KEY,
  lottery_id  bigint NOT NULL REFERENCES lotteries(id) ON DELETE CASCADE,
  rank        smallint NOT NULL CHECK (rank BETWEEN 1 AND 5),
  description varchar(150) NOT NULL,
  amount      numeric(14,2) CHECK (amount >= 0),
  UNIQUE (lottery_id, rank)
);

CREATE TABLE tickets (
  id          bigserial PRIMARY KEY,
  lottery_id  bigint NOT NULL REFERENCES lotteries(id) ON DELETE CASCADE,
  number      integer NOT NULL CHECK (number > 0),
  status      varchar(10) NOT NULL DEFAULT 'available' CHECK (status IN ('available','reserved','paid')),
  buyer_name  varchar(100),
  buyer_phone varchar(13) CHECK (buyer_phone ~ '^\+251[79][0-9]{8}$'),
  reserved_at timestamptz,
  paid_at     timestamptz,
  version     integer NOT NULL DEFAULT 0,
  updated_at  timestamptz,
  UNIQUE (lottery_id, number),
  UNIQUE (lottery_id, id),
  CHECK ((status = 'available' AND buyer_name IS NULL AND buyer_phone IS NULL)
      OR (status <> 'available' AND buyer_name IS NOT NULL AND buyer_phone IS NOT NULL))
);
CREATE INDEX tickets_phone_index ON tickets (buyer_phone);

CREATE TABLE winners (
  id          bigserial PRIMARY KEY,
  lottery_id  bigint NOT NULL REFERENCES lotteries(id),
  ticket_id   bigint NOT NULL,
  rank        smallint NOT NULL CHECK (rank BETWEEN 1 AND 5),
  UNIQUE (lottery_id, rank),
  UNIQUE (lottery_id, ticket_id),
  FOREIGN KEY (lottery_id, ticket_id) REFERENCES tickets (lottery_id, id)
);

CREATE TABLE sms_messages (
  id         bigserial PRIMARY KEY,
  agent_id   bigint NOT NULL REFERENCES users(id),
  lottery_id bigint REFERENCES lotteries(id) ON DELETE CASCADE,
  ticket_id  bigint REFERENCES tickets(id) ON DELETE SET NULL,
  type       varchar(20) NOT NULL,
  phone      varchar(13) NOT NULL,
  body       text NOT NULL,
  status     varchar(10) NOT NULL DEFAULT 'queued' CHECK (status IN ('queued','sent','failed')),
  attempts   integer NOT NULL DEFAULT 0,
  error      text,
  sent_at    timestamptz,
  created_at timestamptz,
  updated_at timestamptz
);
CREATE INDEX sms_agent_status_index ON sms_messages (agent_id, status);

CREATE TABLE audit_logs (
  id            bigserial PRIMARY KEY,
  user_id       bigint,
  agent_id      bigint,
  lottery_id    bigint,
  ticket_number integer,
  action        varchar(40) NOT NULL,
  changes       jsonb,
  ip            varchar(45),
  created_at    timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX audit_lottery_index ON audit_logs (lottery_id, ticket_number);

-- A drawn lottery and everything under it is frozen, even against direct SQL.
CREATE FUNCTION iqub_guard_lottery() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF OLD.status = 'drawn' THEN
    RAISE EXCEPTION 'lottery % is drawn and locked', OLD.id;
  END IF;
  IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
  IF NEW.agent_id <> OLD.agent_id THEN
    RAISE EXCEPTION 'a lottery cannot move between agents';
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER lotteries_guard BEFORE UPDATE OR DELETE ON lotteries
  FOR EACH ROW EXECUTE FUNCTION iqub_guard_lottery();

CREATE FUNCTION iqub_guard_child() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE parent bigint; state text;
BEGIN
  IF TG_OP = 'DELETE' THEN parent := OLD.lottery_id; ELSE parent := NEW.lottery_id; END IF;
  IF TG_OP = 'UPDATE' AND NEW.lottery_id <> OLD.lottery_id THEN
    RAISE EXCEPTION 'rows cannot move between lotteries';
  END IF;
  SELECT status INTO state FROM lotteries WHERE id = parent FOR SHARE;
  IF state = 'drawn' THEN
    RAISE EXCEPTION 'lottery % is drawn and locked', parent;
  END IF;
  IF TG_OP = 'DELETE' THEN RETURN OLD; END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER tickets_guard BEFORE INSERT OR UPDATE OR DELETE ON tickets
  FOR EACH ROW EXECUTE FUNCTION iqub_guard_child();
CREATE TRIGGER prizes_guard BEFORE INSERT OR UPDATE OR DELETE ON lottery_prizes
  FOR EACH ROW EXECUTE FUNCTION iqub_guard_child();
CREATE TRIGGER winners_guard BEFORE INSERT OR UPDATE OR DELETE ON winners
  FOR EACH ROW EXECUTE FUNCTION iqub_guard_child();

CREATE FUNCTION iqub_winner_must_be_paid() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM tickets WHERE id = NEW.ticket_id AND status = 'paid') THEN
    RAISE EXCEPTION 'only a paid ticket can win';
  END IF;
  RETURN NEW;
END $$;
CREATE TRIGGER winners_paid BEFORE INSERT ON winners
  FOR EACH ROW EXECUTE FUNCTION iqub_winner_must_be_paid();

CREATE FUNCTION iqub_append_only() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN RAISE EXCEPTION 'audit log is append-only'; END $$;
CREATE TRIGGER audit_append_only BEFORE UPDATE OR DELETE ON audit_logs
  FOR EACH ROW EXECUTE FUNCTION iqub_append_only();
