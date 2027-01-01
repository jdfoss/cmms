<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    function up(): void
    {
        DB::statement(
            "CREATE TABLE report_filters(id bigserial primary key,user_id bigint NOT NULL references users,site_id bigint NOT NULL references sites,name text NOT NULL, date_from date NOT NULL,date_to date NOT NULL,asset_id bigint references assets,unique(user_id,site_id,name),check(date_from<=date_to))",
        );
    }
};
