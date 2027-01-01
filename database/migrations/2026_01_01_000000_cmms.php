<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            create table sites(id bigserial primary key,name text unique not null);
            create table organisation(id int primary key check(id=1),name text not null);
            alter table users add role text not null default 'Requester',add active boolean not null default true;
            create table memberships(site_id bigint references sites,user_id bigint references users,primary key(site_id,user_id));
            create table events(id bigserial primary key,site_id bigint references sites,actor bigint references users,entity text,record bigint,action text,created_at timestamptz default now());
            create table tokens(id bigserial primary key,user_id bigint references users,hash text unique,expires timestamptz);
            create table locations(id bigserial primary key,site_id bigint references sites not null,name text not null,notes text,unique(site_id,name));
            create table assets(id bigserial primary key,site_id bigint references sites not null,name text not null,location_id bigint references locations,parent_id bigint references assets,serial text,manufacturer text,criticality text,status text,notes text);
            create table requests(id bigserial primary key,site_id bigint references sites not null,name text not null,asset_id bigint references assets,priority text,notes text,status text default 'Submitted',reporter bigint references users,created_at timestamptz default now());
            create table plans(id bigserial primary key,site_id bigint references sites not null,name text not null,asset_id bigint references assets,frequency int check(frequency>0),due date,lead_days int,assignee bigint references users,notes text,status text);
            create table projects(id bigserial primary key,site_id bigint references sites not null,name text not null,budget numeric(14,2),due date,notes text,status text);
            create table orders(id bigserial primary key,site_id bigint references sites not null,name text not null,asset_id bigint references assets,assignee bigint references users,project_id bigint references projects,request_id bigint unique references requests,plan_id bigint references plans,kind text,priority text,due date not null,status text default 'Open',notes text,resolution text,hours numeric(10,2),cost numeric(14,2),created_at timestamptz default now(),started_at timestamptz,completed_at timestamptz,unique(plan_id,due));
            create table parts(id bigserial primary key,site_id bigint references sites not null,name text not null,sku text not null,bin text,quantity int default 0 check(quantity>=0),minimum int,price numeric(12,2),notes text,unique(site_id,sku));
            create table movements(id bigserial primary key,site_id bigint references sites not null,part_id bigint references parts,job_id bigint references orders,amount int not null,price numeric(12,2),notes text,created_at timestamptz default now());
            create table suppliers(id bigserial primary key,site_id bigint references sites not null,name text,contact text,notes text);
            create table purchases(id bigserial primary key,site_id bigint references sites not null,name text,supplier_id bigint references suppliers,part_id bigint references parts,units int,due date,status text default 'Ordered',notes text);
            create table readings(id bigserial primary key,site_id bigint references sites not null,name text,asset_id bigint references assets,reading numeric,unit text,created_at timestamptz default now());
            create table inspections(id bigserial primary key,site_id bigint references sites not null,name text,asset_id bigint references assets,status text,notes text,created_at timestamptz default now());
            create table downtime(id bigserial primary key,site_id bigint references sites not null,name text,asset_id bigint references assets,started timestamptz,ended timestamptz,notes text,check(ended>started));
            create table certificates(id bigserial primary key,site_id bigint references sites not null,name text,asset_id bigint references assets,due date,notes text);
            create table documents(id bigserial primary key,site_id bigint references sites not null,name text,asset_id bigint references assets,path text,notes text);
            SQL
            ,
        );
    }
};
