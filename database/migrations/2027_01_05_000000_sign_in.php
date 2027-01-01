<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE organisation ALTER COLUMN second_signoff SET DEFAULT false;
            -- 1.0.4 enabled independent closure everywhere, which leaves a lone manager unable to close work.
            UPDATE organisation SET second_signoff=false
            WHERE (SELECT count(*) FROM users WHERE active AND role IN ('Admin','Manager'))<2;
            UPDATE organisation SET language='en' WHERE language<>'en';
            ALTER TABLE security_log ADD attempts integer, ADD address text;
            CREATE TABLE login_addresses(bucket text PRIMARY KEY, until_at timestamptz NOT NULL);
            -- Recognise addresses with a current session so upgrades do not treat everyone as new.
            INSERT INTO login_addresses
            SELECT DISTINCT encode(sha256(convert_to(user_id::text||':'||
            CASE WHEN family(ip)=6 THEN host(network(set_masklen(ip,64))) ELSE host(ip) END,'UTF8')),'hex'),now()+interval '30 days'
            FROM (SELECT user_id,ip_address::inet AS ip FROM sessions WHERE user_id IS NOT NULL AND ip_address IS NOT NULL) s;
            CREATE INDEX orders_awaiting_closure ON orders(site_id) WHERE status='Completed';
            SQL
            ,
        );
    }
};
