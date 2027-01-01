<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE users ADD must_change boolean NOT NULL DEFAULT false, ADD disabled_at timestamptz, ADD anonymised_at timestamptz;
            UPDATE users SET disabled_at=now() WHERE NOT active;
            ALTER TABLE organisation ADD mfa_policy text NOT NULL DEFAULT 'optional', ADD log_days integer, ADD personal_days integer, ADD currency text NOT NULL DEFAULT 'GBP', ADD language text NOT NULL DEFAULT 'en';
            CREATE TABLE pending_deletions(id bigserial PRIMARY KEY, path text NOT NULL);
            CREATE OR REPLACE VIEW report_reliability AS SELECT a.id,a.site_id,a.name,coalesce(d.events,0) AS events,round(coalesce((select sum(extract(epoch from upper(span)-lower(span)))/3600 from unnest(d.periods) span),0),2) AS downtime_hours FROM assets a LEFT JOIN (SELECT site_id,asset_id,count(*) events,range_agg(tstzrange(started,least(ended,now()),'[)')) periods FROM downtime WHERE least(ended,now())>started GROUP BY site_id,asset_id) d ON d.asset_id=a.id AND d.site_id=a.site_id;
            ALTER TABLE documents ADD original_name text;
            ALTER TABLE order_files ADD original_name text;
            ALTER TABLE asset_photos ADD original_name text;
            ALTER TABLE purchases ADD group_id bigint references purchases, ADD amount_paid numeric(18,2) NOT NULL DEFAULT 0;
            UPDATE purchases SET amount_paid=received*coalesce(unit_cost,0) WHERE received>0;
            CREATE FUNCTION jdoss_version() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
            IF TG_TABLE_NAME='organisation' AND to_jsonb(NEW)-'scheduler_at'=to_jsonb(OLD)-'scheduler_at' THEN RETURN NEW; END IF;
            NEW.edit_version=OLD.edit_version+1; RETURN NEW; END $$;
            SQL
            ,
        );
        foreach (
            explode(
                " ",
                "orders assets plans triggers procedures projects locations parts suppliers certificates contractors competencies downtime users sites organisation",
            )
            as $t
        ) {
            DB::statement(
                "ALTER TABLE $t ADD edit_version bigint NOT NULL DEFAULT 1",
            );
            DB::statement(
                "CREATE TRIGGER version_change BEFORE UPDATE ON $t FOR EACH ROW EXECUTE FUNCTION jdoss_version()",
            );
        }
    }
};
