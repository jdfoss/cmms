<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE tokens ADD client text, ADD tools text;
            CREATE TABLE connector_codes(hash text primary key,client text NOT NULL,callback text NOT NULL,challenge text NOT NULL,tools text NOT NULL,user_id bigint NOT NULL REFERENCES users,expires timestamptz NOT NULL);
            CREATE TABLE field_receipts(user_id bigint REFERENCES users,operation uuid,order_id bigint REFERENCES orders,received_at timestamptz default now(),primary key(user_id,operation));
            ALTER TABLE order_tasks ADD revision integer NOT NULL DEFAULT 0;
            CREATE VIEW report_downtime AS SELECT id,site_id,name,asset_id,classification,cause,started,ended FROM downtime;
            CREATE VIEW report_reliability AS SELECT a.id,a.site_id,a.name,coalesce(d.events,0) AS events,round(coalesce((select sum(extract(epoch from upper(span)-lower(span)))/3600 from unnest(d.periods) span),0),2) AS downtime_hours FROM assets a LEFT JOIN (SELECT site_id,asset_id,count(*) events,range_agg(tstzrange(started,ended,'[)')) periods FROM downtime WHERE ended>started GROUP BY site_id,asset_id) d ON d.asset_id=a.id AND d.site_id=a.site_id;
            SQL
            ,
        );
    }
};
