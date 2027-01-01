<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE assets
             ADD category text, ADD model text, ADD condition text,
             ADD specifications jsonb NOT NULL DEFAULT '{}',
             ADD commissioned date, ADD retired date, ADD warranty_until date,
             ADD warranty_provider text, ADD purchase_cost numeric(14,2),
             ADD replacement_cost numeric(14,2), ADD replace_on date;
            CREATE TABLE asset_parts(
             id bigserial primary key, asset_id bigint not null references assets,
             part_id bigint not null references parts, units integer not null check(units>0),
             unique(asset_id,part_id));
            CREATE TABLE asset_photos(
             id bigserial primary key, asset_id bigint not null references assets,
             path text not null, caption text not null, created_at timestamptz default now());
            CREATE TABLE warranty_claims(
             id bigserial primary key, asset_id bigint not null references assets,
             site_id bigint not null references sites, name text not null,
             status text default 'Open', created_at timestamptz default now());
            CREATE INDEX asset_parent ON assets(parent_id);
            CREATE INDEX asset_photos_owner ON asset_photos(asset_id);
            CREATE INDEX asset_audit ON events(entity,record,created_at);
            SQL
            ,
        );
    }
};
