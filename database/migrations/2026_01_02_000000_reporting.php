<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            alter table documents add extracted text;
            create index orders_open_due on orders(site_id,due) where completed_at is null;
            create index orders_by_engineer on orders(site_id,assignee,id);
            create index asset_history on orders(asset_id,id);
            create index events_by_site on events(site_id,id);
            create index movements_by_part on movements(part_id,id);
            create index ppm_due on plans(due) where status='Active';
            create index memberships_by_user on memberships(user_id,site_id);
            create index stock_site on parts(site_id,id);
            create index asset_site on assets(site_id,id);
            create table contractors(id bigserial primary key,site_id bigint references sites not null,name text,contact text,due date,notes text);
            create table competencies(id bigserial primary key,site_id bigint references sites not null,name text,assignee bigint references users,due date,notes text);
            create table calibrations(id bigserial primary key,site_id bigint references sites not null,name text,asset_id bigint references assets,due date,status text,notes text);
            SQL
            ,
        );
    }
};
