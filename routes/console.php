<?php
use Illuminate\Support\Facades\{Artisan, DB, Schedule, Hash};
Artisan::command(
    "jdoss:setup {--demo} {--browser} {--second-signoff : Require a different person to close completed work}",
    function () {
        if (DB::table("organisation")->exists()) {
            $this->error("Already installed.");
            return 1;
        }
        if ($this->option("browser")) {
            $this->info(
                "Open /install and enter this one-time code within 30 minutes.",
            );
            $this->line(App\Installation::issue());
            return;
        }
        $org = $this->ask("Organisation");
        $name = $this->ask("Site");
        $email = $this->ask("Administrator email");
        $password = $this->secret("Password (12–72 characters)");
        App\Installation::install(
            compact("org", "name", "email", "password") + [
                "admin" => "Site Admin",
                "timezone" => "UTC",
                "second_signoff" => $this->option("second-signoff"),
            ],
            $this->option("demo"),
        );
        $this->info("JDOSS CMMS ready");
        $this->line(
            $this->option("second-signoff")
                ? "A different manager must close completed work. Add a second manager before completing jobs."
                : "Managers can close their own completed work. Change this in Organisation once there is a second manager.",
        );
    },
);
Artisan::command("jdoss:ppm", function () {
    $this->info("Generated " . App\Catalog::generate() . " work orders.");
});
Schedule::command("jdoss:ppm")->hourly()->withoutOverlapping();
Artisan::command("jdoss:token {email} {--revoke}", function () {
    $u = DB::table("users")
        ->where("email", $this->argument("email"))
        ->where("active", true)
        ->first();
    if (!$u || $u->role == "Requester") {
        return $this->error("No eligible user");
    }
    DB::table("tokens")->where("user_id", $u->id)->delete();
    DB::table("connector_codes")->where("user_id", $u->id)->delete();
    if ($this->option("revoke")) {
        return;
    }
    if ($u->must_change || (!$u->mfa_key && App\Identity::mandatory($u))) {
        return $this->error("Complete sign-in requirements first.");
    }
    $key = bin2hex(random_bytes(32));
    DB::table("tokens")->insert([
        "user_id" => $u->id,
        "hash" => hash("sha256", $key),
        "expires" => now()->addDays(30),
    ]);
    $this->line($key);
});
Artisan::command("jdoss:grant {email} {site}", function () {
    $user = DB::table("users")
        ->where("email", $this->argument("email"))
        ->firstOrFail();
    DB::transaction(function () use ($user) {
        $site = $this->argument("site");
        DB::table("users")->lockForUpdate()->find($user->id);
        if (
            DB::table("memberships")->insertOrIgnore([
                "user_id" => $user->id,
                "site_id" => $site,
            ])
        ) {
            App\Security::invalidate($user->id);
            App\Security::log("Console grant · site " . $site, $user->id);
        }
    });
});
Artisan::command("jdoss:index", function () {
    DB::table("documents")
        ->whereNull("extracted")
        ->orderBy("id")
        ->chunkById(25, function ($docs) {
            foreach ($docs as $doc) {
                $file = \Illuminate\Support\Facades\Storage::path($doc->path);
                if (!is_file($file)) {
                    continue;
                }
                $mime = mime_content_type($file);
                if ($mime === "text/plain") {
                    $text = file_get_contents($file, false, null, 0, 200000);
                } elseif ($mime === "application/pdf") {
                    $process = new Symfony\Component\Process\Process([
                        "pdftotext",
                        "-f",
                        "1",
                        "-l",
                        "40",
                        "-enc",
                        "UTF-8",
                        $file,
                        "-",
                    ]);
                    $process->setTimeout(15);
                    $process->run();
                    if (!$process->isSuccessful()) {
                        continue;
                    }
                    $text = $process->getOutput();
                } else {
                    continue;
                }
                $text = str_replace(
                    chr(0),
                    "",
                    mb_scrub(substr($text, 0, 200000), "UTF-8"),
                );
                DB::table("documents")
                    ->where("id", $doc->id)
                    ->update(["extracted" => $text]);
            }
        });
});

Schedule::call(
    fn() => DB::table("organisation")
        ->where("id", 1)
        ->update(["scheduler_at" => now()]),
)
    ->everyFiveMinutes()
    ->name("jdoss:heartbeat");
Artisan::command("jdoss:health", function () {
    $checks = App\Installation::checks();
    $this->table(
        ["Check", "Value", "Result"],
        array_map(
            fn($c) => [
                $c[0],
                $c[1],
                $c[2] === true ? "ok" : ($c[2] === false ? "failed" : $c[2]),
            ],
            $checks,
        ),
    );
    return in_array(false, array_column($checks, 2), true) ? 1 : 0;
});
Artisan::command("jdoss:recover {email} {--reset-mfa}", function () {
    $user = DB::table("users")
        ->where("email", $this->argument("email"))
        ->where("active", true)
        ->first();
    if (!$user) {
        $this->error("No active account.");
        return 1;
    }
    if (
        $this->option("reset-mfa") &&
        !$this->confirm(
            "Remove this user’s authenticator and all recovery codes?",
        )
    ) {
        return 1;
    }
    $password = $this->secret("New password (12–72 bytes)");
    $again = $this->secret("Repeat password");
    $problem =
        $password !== $again
            ? "The passwords do not match."
            : App\Identity::weakness($password);
    if ($problem) {
        $this->error($problem);
        return 1;
    }
    DB::transaction(function () use ($user, $password) {
        $data = ["password" => Hash::make($password), "must_change" => true];
        App\Identity::unlock($user->id);
        if ($this->option("reset-mfa")) {
            $data += ["mfa_key" => null, "mfa_step" => 0, "recovery" => null];
        }
        DB::table("users")->where("id", $user->id)->update($data);
        App\Security::invalidate($user->id);
        App\Security::log(
            $this->option("reset-mfa")
                ? "Console password and MFA reset"
                : "Console password reset",
            $user->id,
        );
    });
    $this->info("Credentials changed. Sessions and tokens revoked.");
});

Artisan::command(
    "jdoss:verify {--revoke-restored-access : Invalidate all restored sessions and access tokens after successful checks}",
    function () {
        $migrator = app("migrator");
        if (
            !$migrator->repositoryExists() ||
            array_diff(
                array_keys(
                    $migrator->getMigrationFiles(database_path("migrations")),
                ),
                $migrator->getRepository()->getRan(),
            )
        ) {
            $this->error("Run migrations before verifying the installation.");
            return 1;
        }
        $failed = false;
        foreach (App\Integrity::problems() as $problem) {
            $this->error($problem);
            $failed = true;
        }
        if ($failed) {
            return 1;
        }
        $this->info(
            "Organisation, administrator, MFA decryption, file references and stock checks passed.",
        );
        if ($this->option("revoke-restored-access")) {
            App\Integrity::revokeRestoredAccess();
            $this->info("Restored sessions and access tokens revoked.");
        }
        return 0;
    },
)->purpose(
    "Check a stopped installation or isolated restore before opening it to users",
);

Artisan::command("jdoss:retain", function () {
    App\Uploads::purge();
    foreach (["login_windows", "login_addresses"] as $t) {
        DB::table($t)->where("until_at", "<", now())->delete();
    }
    $org = DB::table("organisation")->first();
    if (!$org) {
        return;
    }
    foreach (["tokens", "connector_codes"] as $t) {
        DB::table($t)->where("expires", "<", now())->delete();
    }
    DB::table("password_reset_tokens")
        ->where("created_at", "<", now())
        ->delete();
    DB::table("sessions")
        ->where("last_activity", "<", time() - 60 * config("session.lifetime"))
        ->delete();
    if ($org->log_days) {
        foreach (["security_log"] as $t) {
            DB::table($t)
                ->where("created_at", "<", now()->subDays($org->log_days))
                ->delete();
        }
    }
    if (!$org->personal_days) {
        return;
    }
    $accounts = DB::table("users")
        ->where("active", false)
        ->whereNull("anonymised_at")
        ->where("disabled_at", "<", now()->subDays($org->personal_days));
    foreach ((clone $accounts)->lazyById() as $user) {
        DB::transaction(function () use ($user, $accounts) {
            $q = (clone $accounts)->where("id", $user->id);
            if (!$q->lockForUpdate()->first()) {
                return;
            }
            App\Security::invalidate($user->id);
            $q->update([
                "name" => "Former employee " . $user->id,
                "email" => bin2hex(random_bytes(16)) . "@example.invalid",
                "password" => Hash::make(bin2hex(random_bytes(30))),
                "mfa_key" => null,
                "recovery" => null,
                "remember_token" => null,
                "anonymised_at" => now(),
            ]);
            App\Security::log("Disabled account anonymised", $user->id);
        });
    }
})->purpose("Apply configured retention periods and clear expired credentials");
Schedule::command("jdoss:retain")->dailyAt("02:15")->withoutOverlapping();

Artisan::command("jdoss:emergencies", function () {
    $to = config("emergency.recipient");
    if (!$to) {
        DB::table("emergency_mail")
            ->where("created_at", "<", now()->subDay())
            ->delete();
        return;
    }
    if (
        !filter_var($to, FILTER_VALIDATE_EMAIL) ||
        in_array(config("mail.default"), ["log", "array"])
    ) {
        throw new RuntimeException(
            "Set a valid EMERGENCY_EMAIL and mail transport",
        );
    }
    foreach (
        DB::table("emergency_mail")
            ->where("retry_at", "<=", now())
            ->orderBy("retry_at")
            ->orderBy("id")
            ->limit(100)
            ->get()
        as $notice
    ) {
        try {
            $entry = DB::table($notice->entity . " as ticket")
                ->join("sites", "sites.id", "ticket.site_id")
                ->leftJoin("assets", "assets.id", "ticket.asset_id")
                ->leftJoin("locations", "locations.id", "assets.location_id")
                ->where("ticket.site_id", $notice->site_id)
                ->where("ticket.id", $notice->record)
                ->first([
                    "ticket.name",
                    "sites.name as site",
                    "assets.name as asset",
                    "locations.name as location",
                ]);
            $link =
                url("/", []) .
                "?site=" .
                $notice->site_id .
                "&view=" .
                $notice->entity .
                ($notice->entity === "orders"
                    ? "&job=" . $notice->record
                    : "&state=Emergency");
            $body =
                "Emergency priority · site " .
                $notice->site_id .
                " · " .
                $notice->entity .
                " #" .
                $notice->record .
                "\n" .
                $link;
            if ($entry) {
                $body =
                    $entry->name .
                    "\nSite: " .
                    $entry->site .
                    "\nAsset: " .
                    ($entry->asset ?? "Unspecified") .
                    "\nLocation: " .
                    ($entry->location ?? "Unspecified") .
                    "\n" .
                    $body;
            }
            Illuminate\Support\Facades\Mail::raw(
                $body,
                fn($m) => $m
                    ->to($to)
                    ->subject("JDOSS emergency · site " . $notice->site_id),
            );
            DB::table("emergency_mail")->where("id", $notice->id)->delete();
        } catch (Throwable $error) {
            DB::table("emergency_mail")
                ->where("id", $notice->id)
                ->update(["retry_at" => now()->addMinutes(5)]);
            logger()->warning("Emergency email failed, retry scheduled", [
                "notice" => $notice->id,
                "error" => $error::class,
            ]);
        }
    }
});
Schedule::command("jdoss:emergencies")->everyMinute()->withoutOverlapping(10);
