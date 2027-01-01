<?php
use App\{Installation, Security, Catalog as C};
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\{Route, DB, Hash, Auth, Crypt};
use Inertia\Inertia;
use PragmaRX\Google2FA\Google2FA;
Route::middleware("guest")->group(function () {
    Route::get("/install", function () {
        abort_if(
            DB::table("organisation")->exists() ||
                !DB::table("installation")
                    ->where("expires", ">", now())
                    ->exists(),
            404,
        );
        $ready = Installation::valid(session("installation"));
        return Inertia::render("Install", [
            "checks" => $ready ? Installation::checks() : null,
            "zones" => $ready ? timezone_identifiers_list() : [],
        ]);
    });
    Route::post("/install/unlock", function () {
        abort_if(DB::table("organisation")->exists(), 404);
        $key = request()->validate(["setup_code" => "required|string|max:100"])[
            "setup_code"
        ];
        // Exchange the terminal code for a session-only proof. Only one browser wins.
        $proof = bin2hex(random_bytes(32));
        $claimed = DB::table("installation")
            ->where("digest", hash("sha256", $key))
            ->where("expires", ">", now())
            ->update(["digest" => $proof]);
        C::check($claimed === 1, "Invalid or expired setup code.");
        session()->regenerate(true);
        session(["installation" => $proof]);
        return redirect("/install");
    })->middleware("throttle:6,1,install");
    Route::post("/install", function () {
        abort_unless(Installation::valid(session("installation")), 403);
        C::check(
            !in_array(false, array_column(Installation::checks(), 2), true),
            "Resolve the failed requirements before continuing.",
        );
        request()->validate(["password" => "required|confirmed"]);
        Installation::install(
            request()->only(
                "org",
                "name",
                "email",
                "admin",
                "password",
                "timezone",
                "second_signoff",
            ),
            false,
            session("installation"),
        );
        session()->invalidate();
        session()->regenerateToken();
        return redirect("/login")->with("installed", true);
    })->middleware("throttle:6,1,setup");
    Route::get(
        "/login",
        fn() => Inertia::render("Login", [
            "challenge" => session("pending_login.until", 0) > time(),
            "installed" => session("installed", false),
            "recovered" => session("reset_done", false),
        ]),
    )->name("login");
    Route::post("/reset", function () {
        $d = request()->validate([
            "email" => "required|email|max:255",
            "reset_code" => "required|string|size:48",
            "password" => "required|string|confirmed|max:72",
        ]);
        recogniseBrowser(App\Identity::reset($d));
        return redirect("/login")->with("reset_done", true);
    })->middleware("throttle:12,1,recover");
    Route::post("/login", function () {
        session()->forget("pending_login");
        $d = request()->validate([
            "email" => "required|email|max:255",
            "password" => "required|string|max:255",
        ]);
        $user = User::where("email", $d["email"])
            ->where("active", true)
            ->first();
        $email = App\LoginBudget::email($d["email"]);
        $lane = App\LoginBudget::lane(
            $user,
            request()->ip(),
            request()->cookie("jdoss_verified"),
        );
        $tickets = App\LoginBudget::reserve(request()->ip(), $email, $lane);
        try {
            $matches = App\LoginBudget::check(
                request()->ip(),
                $lane,
                fn() => Hash::check(
                    $d["password"],
                    $user?->password ??
                        '$2y$12$/addxjYWIPKyBa3I6r1Xs.4cGD8.K7CbSFLfNePEJbIMmaiZe/Sxu',
                ),
            );
        } catch (Illuminate\Validation\ValidationException $busy) {
            // The password was never checked. Keep only the address ticket,
            // which bounds how many requests can wait for a turn.
            App\LoginBudget::refund(Arr::except($tickets, "ip"));
            throw $busy;
        }
        $valid =
            $matches &&
            $user &&
            User::where("auth_version", $user->auth_version)
                ->where("active", true)
                ->whereKey($user->id)
                ->exists();
        if (!$valid) {
            Security::rejected($user?->id);
            C::check(false, "Check your credentials.");
        }
        App\LoginBudget::refund($tickets);
        if ($user->mfa_key) {
            session()->regenerate(true);
            session([
                "pending_login" => [
                    "id" => $user->id,
                    "version" => $user->auth_version,
                    "until" => time() + 300,
                ],
            ]);
            return redirect("/login");
        }
        return finishLogin($user);
    });
    Route::post("/challenge", function () {
        $code = request()->validate(["otp" => "required|string|max:64"])["otp"];
        $p = session("pending_login");
        if (!$p || $p["until"] <= time()) {
            return redirect("/login");
        }
        $key = "challenge:" . hash("sha256", $p["id"] . "|" . request()->ip());
        C::check(
            !RateLimiter::tooManyAttempts($key, 6),
            "Too many failed attempts. Try again in a minute.",
        );
        $valid = App\Identity::attemptMfa(
            $p["id"],
            fn($u) => $u->auth_version === $p["version"] &&
                Security::consume($u, $code),
        );
        $user = $valid
            ? User::where("auth_version", $p["version"])->find($p["id"])
            : null;
        if (!$user) {
            RateLimiter::hit($key, 60);
            Security::log("Second factor rejected", $p["id"]);
            C::check(
                false,
                "Code expired or already used. Five failures lock verification for 24 hours. Contact an administrator to unlock.",
            );
        }
        RateLimiter::clear($key);
        return finishLogin($user);
    });
    Route::post("/challenge/cancel", function () {
        session()->forget("pending_login");
        return redirect("/login");
    });
});
Route::middleware("auth")->group(function () {
    Route::get("/account", function () {
        $u = auth()->user();
        $admin =
            $u->role === "Admin" &&
            !$u->must_change &&
            ($u->mfa_key || !App\Identity::mandatory($u));
        $sessions = DB::table("sessions")
            ->whereNotNull("user_id")
            ->where(
                "last_activity",
                ">",
                time() - 60 * config("session.lifetime"),
            )
            ->when(!$admin, fn($q) => $q->where("user_id", $u->id))
            ->orderByDesc("last_activity")
            ->get([
                "id",
                "user_id",
                "ip_address",
                "user_agent",
                "last_activity",
            ])
            ->map(function ($s) {
                $s->current = $s->id === session()->getId();
                $s->ref = Security::sessionRef($s->id);
                unset($s->id);
                return $s;
            });
        $people = DB::table("users")
            ->when(!$admin, fn($q) => $q->where("id", $u->id))
            ->orderBy("name")
            ->get([
                "id",
                "name",
                "email",
                "role",
                "active",
                "edit_version",
                DB::raw("mfa_key is not null as secured"),
            ]);
        return Inertia::render("Account", [
            "restricted" =>
                $u->must_change ||
                (!$u->mfa_key && App\Identity::mandatory($u)),
            "me" => $u->only("id", "name", "email", "role", "must_change"),
            "sessions" => $sessions,
            "people" => $people,
            "org" => DB::table("organisation")->first([
                "name",
                "timezone",
                "language",
                "currency",
                "mfa_policy",
                "second_signoff",
                "personal_days",
                "log_days",
                "edit_version",
            ]),
            "history" => DB::table("security_log")
                ->when(!$admin, fn($q) => $q->where("subject", $u->id))
                ->orderByDesc("id")
                ->limit(150)
                ->get(),
            "checks" => $admin ? Installation::checks() : [],
            "zones" => $admin ? timezone_identifiers_list() : [],
            "sites" => $admin ? accessSites() : [],
            "members" => $admin ? DB::table("memberships")->get() : [],
            "remaining" => count(json_decode($u->recovery ?? "[]", true)),
        ]);
    });
    Route::post("/account/{action}", function (string $action) {
        $d = request()->validate([
            "current_password" => "required|string|max:255",
            "otp" => "nullable|string|max:64",
        ]);
        $id = auth()->id();
        return DB::transaction(function () use ($action, $id, $d) {
            $u = DB::table("users")->lockForUpdate()->find($id);
            C::check(
                $u->active &&
                    $u->auth_version === session("auth_version") &&
                    Hash::check($d["current_password"], $u->password),
                "Check your current password.",
            );
            $q = DB::table("users")->where("id", $id);
            if ($action === "recovery") {
                return response()->json([
                    "message" =>
                        "Store this one-time reset code privately. Valid for 30 minutes.",
                    "codes" => [App\Identity::issue($u, 30)],
                ]);
            }
            if ($action === "enrol") {
                C::check(
                    !$u->must_change,
                    "Change your temporary password first.",
                );
                C::check(!$u->mfa_key, "Already enabled.");
                $key = new Google2FA()->generateSecretKey(32);
                session([
                    "enrol" => [
                        "id" => $id,
                        "key" => Crypt::encryptString($key),
                        "until" => time() + 600,
                    ],
                ]);
                return response()->json(["secret" => $key]);
            }
            if ($action === "enable") {
                $pending = session("enrol");
                C::check(
                    !$u->mfa_key &&
                        $pending &&
                        $pending["id"] === $id &&
                        $pending["until"] > time(),
                    "Start enrolment again.",
                );
                $step = Security::otp(
                    Crypt::decryptString($pending["key"]),
                    $d["otp"] ?? "",
                );
                C::check($step, "Enter a fresh six-digit code.");
                $codes = array_map(
                    fn() => bin2hex(random_bytes(10)),
                    range(1, 8),
                );
                $q->update([
                    "mfa_key" => $pending["key"],
                    "mfa_step" => $step,
                    "recovery" => json_encode(
                        array_map(fn($c) => hash("sha256", $c), $codes),
                    ),
                ]);
                $message = "Two-factor authentication enabled";
            } elseif ($action === "disable") {
                C::check(!App\Identity::mandatory($u), "MFA is required.");
                C::check(
                    Security::consume($u, $d["otp"] ?? ""),
                    "Enter a fresh code or recovery code.",
                );
                $q->update([
                    "mfa_key" => null,
                    "mfa_step" => 0,
                    "recovery" => null,
                ]);
                $message = "Two-factor authentication disabled";
            } elseif ($action === "password") {
                $password = request()->validate([
                    "password" => "required|string|confirmed|min:12|max:72",
                ])["password"];
                C::check(
                    strlen($password) <= 72 &&
                        !Hash::check($password, $u->password),
                    "Choose a different password up to 72 bytes.",
                );
                App\Identity::password($password);
                $q->update([
                    "password" => Hash::make($password),
                    "must_change" => false,
                ]);
                $message = "Password changed";
            } elseif ($action === "revoke") {
                $ref = request()->validate([
                    "ref" => "required|string|size:64",
                ])["ref"];
                $s = DB::table("sessions")
                    ->whereNotNull("user_id")
                    ->when(
                        $u->role !== "Admin",
                        fn($q) => $q->where("user_id", $id),
                    )
                    ->get(["id", "user_id"])
                    ->first(
                        fn($s) => hash_equals(
                            Security::sessionRef($s->id),
                            $ref,
                        ),
                    );
                C::check(
                    $s && $s->id !== session()->getId(),
                    "Select another active session.",
                );
                DB::table("sessions")->where("id", $s->id)->delete();
                Security::log("Session revoked", $s->user_id, $id);
                return response()->json(["message" => "Session revoked"]);
            } elseif ($action === "disconnect") {
                $message = "Other sessions and connections revoked";
            } else {
                abort_unless($u->role === "Admin", 403);
                if (
                    in_array($action, ["identity", "reset", "unlock", "site"])
                ) {
                    $d = request()->validate([
                        "person" => "required|integer",
                        "version" => "required|integer",
                    ]);
                    $table = $action === "site" ? "sites" : "users";
                    $target = DB::table($table)
                        ->where("id", $d["person"])
                        ->lockForUpdate()
                        ->first();
                    abort_unless($target, 404);
                    C::check(
                        $target->edit_version == $d["version"],
                        "This record changed. Refresh and retry.",
                    );
                    if ($action === "site") {
                        DB::table("sites")->where("id", $target->id)->update(
                            request()->validate([
                                "name" => "required|string|max:160",
                            ]),
                        );
                        Security::log("Renamed site " . $target->id, null, $id);
                        return response()->json(["message" => "Site saved"]);
                    }
                    C::check(!$target->anonymised_at, "Account anonymised.");
                    if ($action === "identity") {
                        $values = request()->validate([
                            "name" => "required|string|max:160",
                            "email" =>
                                "required|email|max:255|unique:users,email," .
                                $target->id,
                        ]);
                        Security::invalidate($target->id, $target->id === $id);
                        DB::table("users")
                            ->where("id", $target->id)
                            ->update($values);
                    } else {
                        abort_if($target->id === $id, 403);
                        App\Identity::unlock($target->id);
                        if ($action === "reset") {
                            C::check(
                                $target->active,
                                "Enable the account first.",
                            );
                            Security::invalidate($target->id);
                            return response()->json([
                                "message" =>
                                    "Deliver privately after identity verification. Expires in 30 minutes.",
                                "codes" => [App\Identity::issue($target, 30)],
                            ]);
                        }
                    }
                    Security::log("Administrator " . $action, $target->id, $id);
                    return response()->json(["message" => "Account updated"]);
                }
                if ($action === "organisation") {
                    $values = request()->validate([
                        "name" => "required|string|max:160",
                        "timezone" => "required|timezone",
                        "currency" => "sometimes|regex:/^[A-Z]{3}$/",
                        "language" => "sometimes|in:en",
                        "second_signoff" => "sometimes|boolean",
                        "mfa_policy" => "sometimes|in:optional,admins,all",
                        "personal_days" => "nullable|integer|min:30|max:3650",
                        "log_days" => "nullable|integer|min:30|max:3650",
                    ]);
                    $org = DB::table("organisation")->lockForUpdate()->first();
                    C::check(
                        $org->edit_version === request()->integer("version"),
                        "Settings changed. Refresh first.",
                    );
                    if (
                        ($values["second_signoff"] ?? false) &&
                        !$org->second_signoff
                    ) {
                        $single = App\Identity::singleCloserSites();
                        C::check(
                            $single->isEmpty(),
                            "Every site needs two people who can close work. Add a manager or administrator for " .
                                App\Identity::listed($single) .
                                " first.",
                        );
                    }
                    DB::table("organisation")->where("id", 1)->update($values);
                    if (
                        isset($values["mfa_policy"]) &&
                        $values["mfa_policy"] !== $org->mfa_policy
                    ) {
                        DB::table("tokens")
                            ->whereIn(
                                "user_id",
                                DB::table("users")
                                    ->select("id")
                                    ->whereNull("mfa_key"),
                            )
                            ->delete();
                        DB::table("connector_codes")->delete();
                    }
                    Security::log("Organisation settings changed", null, $id);
                    return response()->json([
                        "message" => "Organisation saved",
                    ]);
                }
                abort_unless($action === "access", 404);
                $change = request()->validate([
                    "person" => "required|integer",
                    "role" => "required|in:Admin,Manager,Engineer,Requester",
                    "sites" => "required|array|min:1",
                    "sites.*" => "integer|distinct|exists:sites,id",
                ]);
                $target = $change["person"];
                C::check(
                    $id != $target,
                    "You cannot change your own administrator access.",
                );
                $other = DB::table("users")->lockForUpdate()->find($target);
                abort_unless($other, 404);
                C::check(
                    $other->edit_version === request()->integer("version"),
                    "User changed. Refresh first.",
                );
                $old = DB::table("memberships")
                    ->where("user_id", $target)
                    ->pluck("site_id");
                foreach ($old->diff($change["sites"]) as $site) {
                    DB::table("memberships")
                        ->where(["user_id" => $target, "site_id" => $site])
                        ->delete();
                }
                foreach ($change["sites"] as $site) {
                    DB::table("memberships")->insertOrIgnore([
                        "user_id" => $target,
                        "site_id" => $site,
                    ]);
                }
                DB::table("users")
                    ->where("id", $target)
                    ->update(["role" => $change["role"]]);
                Security::invalidate($target);
                Security::log(
                    "Access changed from $other->role [" .
                        $old->join(",") .
                        "] to " .
                        $change["role"] .
                        " [" .
                        implode(",", $change["sites"]) .
                        "]",
                    $target,
                    $id,
                );
                return response()->json([
                    "message" =>
                        "Access saved. Existing sessions and tokens revoked. " .
                        App\Identity::closureWarning(),
                ]);
            }
            Security::invalidate($id, true);
            Security::log($message, $id, $id);
            return response()->json([
                "message" => $message,
                "codes" => $codes ?? [],
            ]);
        });
    })->middleware("throttle:10,1,security");
});
