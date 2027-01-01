<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE organisation ALTER COLUMN mfa_policy SET DEFAULT 'admins', ADD second_signoff boolean NOT NULL DEFAULT false;
            DELETE FROM password_reset_tokens;
            ALTER TABLE plans ADD review_required boolean NOT NULL DEFAULT false;
            UPDATE plans p SET review_required=true WHERE status='Paused' AND EXISTS(SELECT FROM events e WHERE e.entity='plans' AND e.record=p.id AND e.action LIKE 'Paused for review%');
            ALTER TABLE downtime ADD reported_by bigint REFERENCES users;
            UPDATE downtime d SET reported_by=(SELECT actor FROM events WHERE entity='downtime' AND record=d.id AND action='Created' ORDER BY id LIMIT 1);
            ALTER TABLE requests ADD unread boolean NOT NULL DEFAULT false, ADD path text, ADD original_name text;
            ALTER TABLE orders ADD reopened boolean NOT NULL DEFAULT false;
            CREATE INDEX order_calendar ON orders(site_id,planned_day) WHERE completed_at IS NULL;
            CREATE INDEX readings_page ON readings(site_id,id DESC);
            CREATE INDEX movements_page ON movements(site_id,id DESC);
            CREATE TABLE emergency_mail(id bigserial PRIMARY KEY, entity text NOT NULL, record bigint NOT NULL,site_id bigint NOT NULL,created_at timestamptz DEFAULT now());
            CREATE FUNCTION jdoss_emergency() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
             IF NEW.priority='Emergency' AND (TG_OP='INSERT' OR OLD.priority IS DISTINCT FROM NEW.priority) THEN
             INSERT INTO emergency_mail(entity,record,site_id) VALUES(TG_TABLE_NAME,NEW.id,NEW.site_id);
             END IF;
             RETURN NEW;
            END $$;
            CREATE TRIGGER emergency AFTER INSERT OR UPDATE OF priority ON orders FOR EACH ROW EXECUTE FUNCTION jdoss_emergency();
            CREATE TRIGGER emergency AFTER INSERT OR UPDATE OF priority ON requests FOR EACH ROW EXECUTE FUNCTION jdoss_emergency();
            CREATE FUNCTION jdoss_request_update() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN NEW.unread=true; RETURN NEW; END $$;
            CREATE TRIGGER request_update BEFORE UPDATE OF status ON requests FOR EACH ROW WHEN (NEW.status IS DISTINCT FROM OLD.status) EXECUTE FUNCTION jdoss_request_update();
            SQL
            ,
        );
    }
};
