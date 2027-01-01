<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        // Defaults apply to new installations. Existing sites keep their settings.
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE organisation ALTER COLUMN second_signoff SET DEFAULT true, ALTER COLUMN log_days SET DEFAULT 90;
            CREATE TABLE login_windows(bucket text PRIMARY KEY, until_at timestamptz NOT NULL, attempts integer NOT NULL);
            CREATE INDEX login_expiry ON login_windows(until_at);
            CREATE INDEX downtime_site_page ON downtime(site_id,id DESC);
            CREATE INDEX inspections_site_page ON inspections(site_id,id DESC);
            CREATE INDEX certificates_site_due ON certificates(site_id,due);
            ALTER TABLE emergency_mail ADD retry_at timestamptz NOT NULL DEFAULT now();
            CREATE FUNCTION jdoss_order_emergency() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
             IF NEW.priority='Emergency' AND (TG_OP='INSERT' OR OLD.priority IS DISTINCT FROM NEW.priority)
             AND NOT (TG_OP='INSERT' AND EXISTS(SELECT FROM requests WHERE id=NEW.request_id AND priority='Emergency')) THEN
             INSERT INTO emergency_mail(entity,record,site_id) VALUES('orders',NEW.id,NEW.site_id);
             END IF;
             RETURN NEW;
            END $$;
            DROP TRIGGER emergency ON orders;
            CREATE TRIGGER emergency AFTER INSERT OR UPDATE OF priority ON orders FOR EACH ROW EXECUTE FUNCTION jdoss_order_emergency();
            DELETE FROM emergency_mail m USING orders o,requests r WHERE m.entity='orders' AND o.id=m.record AND r.id=o.request_id AND r.priority='Emergency' AND EXISTS(SELECT FROM emergency_mail f WHERE f.entity='requests' AND f.record=r.id);
            SQL
            ,
        );
    }
};
