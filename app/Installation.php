<?php
namespace App;
use Illuminate\Support\Facades\{DB, Hash};
class Installation
{
    static function lock()
    {
        DB::select("select pg_advisory_xact_lock(1010,1)");
        Catalog::check(
            !DB::table("organisation")->exists() &&
                !DB::table("users")->exists(),
            "This installation is already configured.",
        );
    }
    static function issue()
    {
        return DB::transaction(function () {
            self::lock();
            $key = bin2hex(random_bytes(24));
            DB::table("installation")->updateOrInsert(
                ["id" => 1],
                [
                    "digest" => hash("sha256", $key),
                    "expires" => now()->addMinutes(30),
                ],
            );
            return $key;
        });
    }
    static function valid($proof)
    {
        return is_string($proof) &&
            DB::table("installation")
                ->where("digest", $proof)
                ->where("expires", ">", now())
                ->exists() &&
            !DB::table("organisation")->exists();
    }
    static function install(array $d, bool $demo = false, ?string $proof = null)
    {
        validator($d, [
            "org" => "required|string|max:160",
            "name" => "required|string|max:160",
            "admin" => "required|string|max:120",
            "email" => "required|email|max:200",
            "password" => "required|string|min:12|max:72",
            "timezone" => "required|timezone",
            "second_signoff" => "sometimes|boolean",
        ])->validate();
        Catalog::check(
            strlen($d["password"]) <= 72,
            "Use at most 72 bytes for the password.",
        );
        Identity::password($d["password"], [$d["org"], $d["name"]]);
        DB::transaction(function () use ($d, $demo, $proof) {
            self::lock();
            if ($proof !== null) {
                abort_unless(self::valid($proof), 403);
            }
            DB::table("organisation")->insert([
                "id" => 1,
                "name" => $d["org"],
                "timezone" => $d["timezone"],
                "second_signoff" => (bool) ($d["second_signoff"] ?? false),
            ]);
            $site = DB::table("sites")->insertGetId(["name" => $d["name"]]);
            $admin = DB::table("users")->insertGetId([
                "name" => $d["admin"],
                "role" => "Admin",
                "email" => $d["email"],
                "password" => Hash::make($d["password"]),
            ]);
            DB::table("memberships")->insert([
                "user_id" => $admin,
                "site_id" => $site,
            ]);
            DB::table("installation")->delete();
            Security::log("Installation completed", $admin);
            if ($demo) {
                new \Database\Seeders\DatabaseSeeder()->run();
            }
        });
    }
    /** Whether a proxy this application does not trust hides who is visiting. */
    static function hidesVisitors(): bool
    {
        $peer = (string) request()->server("REMOTE_ADDR");
        $proxies = config("trustedproxy.proxies");
        $trusted =
            $proxies &&
            \Symfony\Component\HttpFoundation\IpUtils::checkIp($peer, $proxies);
        // A forwarding proxy or container gateway hides every visitor behind one address.
        return !app()->runningInConsole() &&
            !$trusted &&
            (request()->headers->has("X-Forwarded-For") ||
                (is_file("/.dockerenv") &&
                    !filter_var(
                        $peer,
                        FILTER_VALIDATE_IP,
                        FILTER_FLAG_NO_PRIV_RANGE,
                    )));
    }
    static function checks()
    {
        $db = DB::selectOne(
            "select current_setting('server_version') as version",
        );
        $disk = disk_free_space(storage_path());
        $missing = array_diff(
            [
                "pdo_pgsql",
                "gd",
                "mbstring",
                "openssl",
                "xml",
                "zip",
                "fileinfo",
                "ctype",
                "curl",
                "zlib",
            ],
            get_loaded_extensions(),
        );
        $last = DB::table("organisation")->value("scheduler_at");
        $memory = ini_get("memory_limit");
        $writable =
            is_writable(storage_path()) &&
            is_writable(storage_path("framework/views")) &&
            is_writable(base_path("bootstrap/cache"));
        $web = !app()->runningInConsole();
        $secure =
            $web &&
            request()->isSecure() &&
            config("session.secure") &&
            str_starts_with(config("app.url"), "https://");
        $hidden = self::hidesVisitors();
        return [
            ["PHP", PHP_VERSION, version_compare(PHP_VERSION, "8.4.1", ">=")],
            [
                "PHP extensions",
                $missing ? "Missing " . implode(", ", $missing) : "Loaded",
                !$missing,
            ],
            ["PostgreSQL", $db->version, true],
            [
                "Application key",
                config("app.key") ? "Configured" : "Missing",
                (bool) config("app.key"),
            ],
            [
                "Storage and cache",
                $writable ? "Writable" : "Check permissions",
                $writable,
            ],
            [
                "Session storage",
                config("session.driver"),
                config("session.driver") === "database",
            ],
            [
                "Free disk space",
                round($disk / 1073741824, 2) . " GiB",
                $disk > 536870912 ? "ok" : "review",
            ],
            [
                "PHP memory",
                $memory === "-1" ? "Unlimited" : $memory,
                $memory === "-1" || ini_parse_quantity($memory) >= 134217728
                    ? "ok"
                    : "review",
            ],
            [
                "HTTPS and secure cookies",
                $secure ? "Enabled" : "Check before remote use",
                $secure ? "ok" : "review",
            ],
            [
                "Visitor addresses",
                !$web
                    ? "Check in the web panel"
                    : ($hidden
                        ? "Everyone appears as " .
                            $peer .
                            " and shares its sign-in limits. Set TRUSTED_PROXIES"
                        : "Separate"),
                $hidden ? "review" : "ok",
            ],
            [
                "Debug mode",
                config("app.debug") ? "On" : "Off",
                config("app.debug") ? "review" : "ok",
            ],
            [
                "Scheduler",
                $last
                    ? gmdate("d M Y H:i", strtotime($last)) . " UTC"
                    : "Awaiting first heartbeat",
                $last && strtotime($last) > time() - 900 ? "ok" : "review",
            ],
            [
                "Queue configuration",
                config("queue.default") .
                " · " .
                DB::table("failed_jobs")->count() .
                " failed jobs",
                DB::table("failed_jobs")->exists() ? "review" : "ok",
            ],
            ["MCP and REST", config("mcp.enabled") ? "Enabled" : "Off", "ok"],
        ];
    }
}
