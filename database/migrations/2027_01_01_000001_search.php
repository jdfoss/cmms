<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE EXTENSION IF NOT EXISTS pg_trgm;
            CREATE INDEX orders_text_search ON orders USING gin ((
                name || ' ' || coalesce(notes,'') || ' ' || coalesce(resolution,'') ||
                ' ' || coalesce(failure_mode,'') || ' ' || coalesce(root_cause,'')
            ) gin_trgm_ops);
            CREATE INDEX requests_text_search ON requests USING gin ((
                name || ' ' || coalesce(notes,'')
            ) gin_trgm_ops);
            SQL);
    }
};
