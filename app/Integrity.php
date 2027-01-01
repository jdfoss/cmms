<?php
namespace App;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\{Crypt, DB, Storage};

final class Integrity
{
    /** Run against a quiescent database and the matching private filesystem. */
    public static function problems(): iterable
    {
        if (
            DB::table("organisation")->count() !== 1 ||
            !DB::table("users")
                ->where(["role" => "Admin", "active" => true])
                ->exists()
        ) {
            yield "Missing organisation or active administrator.";
        }
        foreach (
            DB::table("users")
                ->whereNotNull("mfa_key")
                ->select("id", "mfa_key")
                ->lazyById()
            as $user
        ) {
            try {
                Crypt::decryptString($user->mfa_key);
            } catch (DecryptException) {
                yield "Cannot decrypt MFA for user #{$user->id}. Check APP_KEY.";
            }
        }
        foreach (
            ["documents", "asset_photos", "order_files", "requests"]
            as $table
        ) {
            foreach (
                DB::table($table)
                    ->when(
                        $table === "requests",
                        fn($q) => $q->whereNotNull("path"),
                    )
                    ->select("id", "path")
                    ->lazyById()
                as $file
            ) {
                if (
                    !$file->path ||
                    !Storage::exists($file->path) ||
                    !is_readable(Storage::path($file->path))
                ) {
                    yield "Missing or unreadable file for {$table} #{$file->id}.";
                }
            }
        }
        $parts = DB::select(
            <<<'SQL'
            SELECT p.id FROM parts p
            LEFT JOIN (SELECT part_id, sum(amount) AS balance FROM movements GROUP BY part_id) m ON m.part_id=p.id
            LEFT JOIN (SELECT part_id, sum(units) AS held FROM reservations GROUP BY part_id) r ON r.part_id=p.id
            WHERE p.quantity <> coalesce(balance,0) OR p.quantity < coalesce(held,0)
            SQL
            ,
        );
        foreach ($parts as $part) {
            yield "Check stock ledger and reservations for part #{$part->id}.";
        }
        foreach (
            DB::table("reservations as r")
                ->join("orders as o", "o.id", "=", "r.job_id")
                ->join("parts as p", "p.id", "=", "r.part_id")
                ->whereNotNull("o.completed_at")
                ->orWhereColumn("o.site_id", "<>", "p.site_id")
                ->pluck("r.job_id")
            as $id
        ) {
            yield "Invalid reservation on order #{$id}.";
        }
    }

    public static function revokeRestoredAccess(): void
    {
        DB::transaction(function () {
            foreach (
                [
                    "sessions",
                    "tokens",
                    "connector_codes",
                    "installation",
                    "password_reset_tokens",
                ]
                as $table
            ) {
                DB::table($table)->delete();
            }
            DB::table("users")->increment("auth_version");
            DB::table("organisation")->update(["scheduler_at" => null]);
            Security::log(
                "Console revoked restored sessions, tokens and pending authorisations",
            );
        });
    }
}
