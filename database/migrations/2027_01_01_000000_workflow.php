<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE orders ADD cancelled_at timestamptz, ADD cancelled_by bigint REFERENCES users, ADD cancellation_reason text;
            ALTER TABLE requests ADD decided_at timestamptz, ADD decided_by bigint REFERENCES users, ADD decision_reason text;
            CREATE INDEX orders_site_page ON orders(site_id,id DESC);
            CREATE INDEX orders_site_assignment ON orders(site_id,assignee,due) WHERE completed_at IS NULL;
            CREATE INDEX requests_site_status ON requests(site_id,status,id DESC);
            SQL
            ,
        );
    }
};
