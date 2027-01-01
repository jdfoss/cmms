<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            CREATE TABLE order_files(id bigserial primary key,order_id bigint not null references orders,user_id bigint not null references users,caption text not null,path text not null,created_at timestamptz default now());
            CREATE INDEX files_lookup ON order_files(order_id);
            ALTER TABLE orders ADD completed_by bigint references users, ADD closed_by bigint references users, ADD closed_at timestamptz;
            SQL
            ,
        );
    }
};
