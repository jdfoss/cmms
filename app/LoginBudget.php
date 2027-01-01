<?php
namespace App;
use Illuminate\Support\Facades\DB;

/**
 * Sign-in limits. Attempts fall into separate lanes so someone guessing from
 * elsewhere cannot use up the allowance of a browser or address that has
 * already signed in to the account.
 */
final class LoginBudget
{
    const REMEMBER_DAYS = 30;

    /** known: recognised browser, local: recognised address, new: neither. */
    public static function lane($user, string $address, ?string $cookie): string
    {
        if (!$user) {
            return "new";
        }
        foreach (explode(".", (string) $cookie) as $marker) {
            if (hash_equals(self::marker($user), $marker)) {
                return "known";
            }
        }
        return DB::table("login_addresses")
            ->where("bucket", self::addressKey($user->id, $address))
            ->where("until_at", ">", now())
            ->exists()
            ? "local"
            : "new";
    }

    // Reserve before bcrypt so parallel attempts cannot all pass a check-then-hit gate.
    public static function reserve(
        string $address,
        string $email,
        string $lane,
    ): array {
        $address = self::network($address);
        $limits = [
            "ip" => ["$lane:ip:$address", $lane === "new" ? 20 : 60, 60],
            "user" => match ($lane) {
                "new" => ["new:user", 100, 3600],
                "local" => ["local:user:$address", 10, 600],
                default => ["known:user", 10, 600],
            },
            "pair" => ["$lane:pair:$address", 5, 60],
        ];
        if ($lane === "new") {
            $limits["hour"] = ["new:hour:$address", 15, 3600];
        }
        return DB::transaction(function () use ($limits, $email) {
            $tickets = [];
            foreach ($limits as $scope => [$key, $limit, $seconds]) {
                $bucket =
                    ($scope === "ip" ? "" : self::accountPrefix($email)) .
                    hash("sha256", $key);
                $row = DB::selectOne(
                    <<<'SQL'
                    INSERT INTO login_windows AS w VALUES (?,now()+?::int*interval '1 second',1)
                    ON CONFLICT (bucket) DO UPDATE SET
                    attempts=CASE WHEN w.until_at<=now() THEN 1 ELSE w.attempts+1 END,
                    until_at=CASE WHEN w.until_at<=now() THEN excluded.until_at ELSE w.until_at END
                    WHERE w.until_at<=now() OR w.attempts<?
                    RETURNING until_at,attempts
                    SQL
                    ,
                    [$bucket, $seconds, $limit],
                );
                Catalog::check(
                    $row,
                    "Too many sign-in attempts. Wait ten minutes, use a browser you have signed in with before, or ask an administrator to unlock your account.",
                );
                $row->bucket = $bucket;
                $tickets[$scope] = $row;
            }
            return $tickets;
        });
    }

    // Transaction-scoped slots bound simultaneous password work. Colleagues who
    // share an address wait briefly for their turn. The address allowance
    // limits how many requests can be waiting.
    public static function check(
        string $address,
        string $lane,
        callable $verify,
        float $patience = 4,
    ): bool {
        return DB::transaction(function () use (
            $address,
            $lane,
            $verify,
            $patience,
        ) {
            $group = "$lane:" . self::network($address);
            $deadline = microtime(true) + $patience;
            do {
                for ($slot = 0; $slot < 2; $slot++) {
                    if (
                        DB::selectOne(
                            "select pg_try_advisory_xact_lock(hashtext(?),?::int) acquired",
                            [$group, $slot],
                        )->acquired
                    ) {
                        return $verify();
                    }
                }
                usleep(50000);
            } while (microtime(true) < $deadline);
            Catalog::check(
                false,
                "Sign-in is busy at this address. Your password was not checked. Please retry shortly.",
            );
            return false;
        });
    }

    public static function refund(array $tickets): void
    {
        foreach ($tickets as $row) {
            DB::table("login_windows")
                ->where([
                    "bucket" => $row->bucket,
                    "until_at" => $row->until_at,
                ])
                ->decrement("attempts");
        }
    }

    // A recovered or unlocked account starts again with a full allowance from
    // every address, including the office it was guessed from.
    public static function clear(string $email): void
    {
        DB::table("login_windows")
            ->where(
                "bucket",
                "like",
                self::accountPrefix(self::email($email)) . "%",
            )
            ->delete();
    }

    /** Recognise this browser and address after a complete sign-in. */
    public static function remember($user, string $address, ?string $cookie)
    {
        $until = now()->addDays(self::REMEMBER_DAYS);
        DB::table("login_addresses")->upsert(
            [
                [
                    "bucket" => self::addressKey($user->id, $address),
                    "until_at" => $until,
                ],
            ],
            ["bucket"],
            ["until_at"],
        );
        // Shared devices keep a marker for each of the last ten people.
        $markers = array_filter(
            explode(".", (string) $cookie),
            fn($m) => preg_match('/^[a-f0-9]{64}$/D', $m) &&
                $m !== self::marker($user),
        );
        return implode(
            ".",
            array_slice([self::marker($user), ...$markers], 0, 10),
        );
    }

    public static function marker($user): string
    {
        return hash_hmac(
            "sha256",
            $user->id . ":" . $user->auth_version,
            config("app.key"),
        );
    }

    public static function email(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    // Groups every limit of one account so they can be cleared together.
    private static function accountPrefix(string $email): string
    {
        return hash("sha256", "account:$email") . ":";
    }

    // The migration seeds this table with the same digest.
    private static function addressKey($id, string $address): string
    {
        return hash("sha256", $id . ":" . self::network($address));
    }

    // One IPv6 subscriber controls a whole /64, so treat it as one address.
    private static function network(string $address): string
    {
        $bytes = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
            ? inet_pton($address)
            : null;
        return $bytes
            ? inet_ntop(substr($bytes, 0, 8) . str_repeat("\0", 8))
            : $address;
    }
}
