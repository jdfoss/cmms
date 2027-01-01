<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE orders ADD estimate numeric(10,2), ADD failure_mode text, ADD root_cause text, ADD follow_up_of bigint references orders;
            CREATE TABLE order_team(id bigserial primary key,order_id bigint not null references orders,user_id bigint not null references users,unique(order_id,user_id));
            CREATE TABLE order_tasks(id bigserial primary key,order_id bigint not null references orders,name text not null,done_by bigint references users,done_at timestamptz);
            CREATE TABLE order_notes(id bigserial primary key,order_id bigint not null references orders,user_id bigint not null references users,body text not null,created_at timestamptz default now());
            CREATE TABLE order_time(id bigserial primary key,order_id bigint not null references orders,user_id bigint not null references users,started_at timestamptz,minutes integer check(minutes>=0),created_at timestamptz default now(),check(started_at is not null or minutes is not null));
            CREATE UNIQUE INDEX one_running_timer on order_time(user_id) where minutes is null;
            CREATE INDEX team_lookup on order_team(user_id,order_id);
            CREATE INDEX task_lookup on order_tasks(order_id);
            CREATE INDEX notes_lookup on order_notes(order_id);
            CREATE INDEX time_lookup on order_time(order_id);
            SQL
            ,
        );
    }
};
