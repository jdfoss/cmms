<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE orders ADD planned_day date, ADD start_minute integer, ADD duration integer,
             ADD booking_version integer NOT NULL DEFAULT 0,
             ADD CHECK ((planned_day IS NULL AND start_minute IS NULL AND duration IS NULL)
             OR (planned_day IS NOT NULL AND start_minute IS NOT NULL AND duration IS NOT NULL AND assignee IS NOT NULL
             AND start_minute>=0 AND duration>0 AND start_minute+duration<=1440));
            CREATE INDEX live_schedule ON orders(planned_day,assignee) WHERE planned_day IS NOT NULL AND completed_at IS NULL;
            CREATE VIEW worker_bookings AS
             SELECT o.id AS order_id,o.site_id,o.planned_day,o.start_minute,o.duration,u.worker
             FROM orders o CROSS JOIN LATERAL (
             SELECT o.assignee AS worker UNION SELECT user_id FROM order_team WHERE order_id=o.id
             ) u WHERE o.planned_day IS NOT NULL AND o.completed_at IS NULL;
            CREATE TABLE shifts (
             site_id bigint NOT NULL REFERENCES sites, worker bigint NOT NULL REFERENCES users,
             slot text NOT NULL, start_minute int NOT NULL, end_minute int NOT NULL, reason text NOT NULL,
             PRIMARY KEY(site_id,worker,slot), CHECK(start_minute>=0 AND end_minute<=1440 AND end_minute>=start_minute));
            ALTER TABLE downtime ADD classification text NOT NULL DEFAULT 'Unclassified',ADD cause text NOT NULL DEFAULT 'Unspecified';
            CREATE INDEX downtime_site_start ON downtime(site_id,started);
            SQL
            ,
        );
    }
};
