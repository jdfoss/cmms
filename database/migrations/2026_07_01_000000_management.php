<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            CREATE TABLE permits(id bigserial primary key,order_id bigint NOT NULL REFERENCES orders, hazards text NOT NULL, controls text NOT NULL, isolation text NOT NULL, ppe text NOT NULL, valid_until date NOT NULL, author bigint NOT NULL REFERENCES users, issuer bigint REFERENCES users, status text NOT NULL DEFAULT 'Pending',created_at timestamptz DEFAULT now());
            CREATE UNIQUE INDEX current_permit ON permits(order_id) WHERE status!='Superseded';
            CREATE TABLE charges(id bigserial primary key,order_id bigint NOT NULL REFERENCES orders,category text NOT NULL,description text NOT NULL, contractor_id bigint references contractors, quantity numeric(10,2) NOT NULL CHECK(quantity>0), rate numeric(12,2) NOT NULL CHECK(rate>=0), total numeric generated always as (round(quantity*rate,2)) stored, actor bigint references users, created_at timestamptz default now());
            CREATE INDEX charge_order ON charges(order_id);
            ALTER TABLE contractors ADD approval text DEFAULT 'Pending', ADD induction date, ADD insurance text;
            CREATE VIEW job_costs AS SELECT o.id,o.site_id,o.asset_id,o.project_id,coalesce(o.cost,0) as other,coalesce(c.amount,0) as charges,coalesce(m.amount,0) as materials,coalesce(o.cost,0)+coalesce(c.amount,0)+coalesce(m.amount,0) AS total
            FROM orders o LEFT JOIN (select order_id,sum(total) amount from charges group by order_id)c on c.order_id=o.id
            LEFT JOIN (select job_id,-sum(price*amount) amount from movements group by job_id)m on m.job_id=o.id;
            SQL
            ,
        );
    }
};
