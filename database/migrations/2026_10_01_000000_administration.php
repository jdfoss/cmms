<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        DB::unprepared(
            <<<'SQL'
            ALTER TABLE users ADD mfa_key text, ADD mfa_step bigint NOT NULL DEFAULT 0, ADD recovery text, ADD auth_version integer NOT NULL DEFAULT 0;
            ALTER TABLE organisation ADD timezone text NOT NULL DEFAULT 'UTC', ADD scheduler_at timestamptz;
            CREATE TABLE installation(id integer primary key check(id=1), digest text NOT NULL, expires timestamptz NOT NULL);
            CREATE TABLE security_log(id bigserial primary key,actor bigint references users,subject bigint references users,action text NOT NULL,created_at timestamptz NOT NULL DEFAULT now());
            CREATE INDEX security_subject ON security_log(subject,id);
            SQL
            ,
        );
    }
};
