<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            CREATE TABLE reservations(part_id bigint references parts,job_id bigint references orders, units integer NOT NULL CHECK(units>0), primary key(part_id,job_id));
            ALTER TABLE parts ADD reorder integer default 1 CHECK(reorder>0), ADD unit text default 'Each', ADD supplier_id bigint references suppliers;
            ALTER TABLE purchases ADD received integer NOT NULL DEFAULT 0 CHECK(received between 0 and units), ADD requested_by bigint references users, ADD approved_by bigint references users, ADD unit_cost numeric(14,2), ADD delivered date;
            UPDATE purchases p SET unit_cost=parts.price,received=case when p.status='Received' then units else 0 end from parts where parts.id=p.part_id;
            ALTER TABLE movements ADD purchase_id bigint references purchases;
            SQL
            ,
        );
    }
};
