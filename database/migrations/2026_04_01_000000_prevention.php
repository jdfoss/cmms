<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            CREATE TABLE procedures(id bigserial primary key,site_id bigint not null references sites,name text not null,steps text not null,notes text,estimate numeric(10,2),revision int default 1);
            ALTER TABLE plans ADD procedure_id bigint references procedures, ADD cadence text default 'Fixed', ADD interval_unit text default 'Days', ADD anchor_day integer;
            CREATE TABLE triggers(id bigserial primary key,site_id bigint not null references sites,name text not null,asset_id bigint not null references assets,meter text not null,unit text not null,threshold numeric not null,step numeric,assignee bigint references users,status text not null,procedure_id bigint references procedures,notes text);
            ALTER TABLE orders ADD procedure_revision int, ADD trigger_id bigint references triggers, ADD reading_id bigint references readings,ADD UNIQUE(trigger_id,reading_id);
            CREATE INDEX trigger_meter ON triggers(asset_id,meter,unit) WHERE status='Active';
            SQL
            ,
        );
    }
};
