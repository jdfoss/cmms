<?php
namespace App;
use Illuminate\Support\Facades\{DB, Crypt};
use PragmaRX\Google2FA\Google2FA;
class Security
{
    static function log($action, $subject = null, $actor = null)
    {
        DB::table("security_log")->insert(
            compact("action", "subject", "actor"),
        );
    }
    // One row per account per ten minutes counts every rejected password, so an
    // attack is visible without letting it fill the log.
    static function rejected($subject)
    {
        DB::transaction(function () use ($subject) {
            DB::select("select pg_advisory_xact_lock(1012,?::int)", [
                $subject ?? 0,
            ]);
            $action = $subject
                ? "Password rejected"
                : "Password rejected for an unknown account";
            $open = DB::table("security_log")
                ->where(["action" => $action, "subject" => $subject])
                ->where("created_at", ">", now()->subMinutes(10))
                ->orderByDesc("id")
                ->first();
            if ($open) {
                DB::table("security_log")
                    ->where("id", $open->id)
                    ->update([
                        "attempts" => DB::raw("attempts+1"),
                        "address" => request()->ip(),
                    ]);
                return;
            }
            DB::table("security_log")->insert([
                "action" => $action,
                "subject" => $subject,
                "attempts" => 1,
                "address" => request()->ip(),
            ]);
        });
    }
    static function otp($secret, $code, $step = 0)
    {
        return preg_match('/^[0-9]{6}$/D', $code)
            ? new Google2FA()->verifyKeyNewer($secret, $code, (int) $step, 1)
            : false;
    }
    // Caller holds the user's row lock. Both OTP steps and recovery codes are single use.
    static function consume($user, $code)
    {
        if (!$user->mfa_key) {
            return false;
        }
        $step = self::otp(
            Crypt::decryptString($user->mfa_key),
            $code,
            $user->mfa_step,
        );
        $q = DB::table("users")->where("id", $user->id);
        if ($step) {
            $q->update(["mfa_step" => $step]);
            return true;
        }
        $codes = json_decode($user->recovery ?? "[]", true);
        $i = array_search(hash("sha256", strtolower($code)), $codes, true);
        if ($i === false) {
            return false;
        }
        unset($codes[$i]);
        $q->update(["recovery" => json_encode(array_values($codes))]);
        self::log("Recovery code used", $user->id, $user->id);
        return true;
    }
    static function invalidate($id, $keep = false)
    {
        DB::table("password_reset_tokens")
            ->where(
                "email",
                DB::table("users")->where("id", $id)->value("email"),
            )
            ->delete();
        DB::table("users")->where("id", $id)->increment("auth_version");
        DB::table("sessions")->where("user_id", $id)->delete();
        foreach (["tokens", "connector_codes"] as $table) {
            DB::table($table)->where("user_id", $id)->delete();
        }
        if ($keep) {
            session()->forget(["pending_login", "enrol"]);
            session()->regenerate(true);
            session([
                "auth_version" => DB::table("users")
                    ->where("id", $id)
                    ->value("auth_version"),
            ]);
        }
    }
    static function sessionRef($id)
    {
        return hash_hmac("sha256", $id, config("app.key"));
    }
    public function handle($request, $next)
    {
        if ($request->isMethod("GET")) {
            foreach ($request->query() as $value) {
                abort_if(is_array($value), 400, "Invalid link or filter.");
            }
        }
        // Larger numbers than a record ID can hold never name a record.
        foreach ($request->route()?->parameters() ?? [] as $value) {
            abort_if(ctype_digit((string) $value) && strlen($value) > 18, 404);
        }
        $u = $request->user();
        $expired =
            time() - session("interactive_at", time()) >=
            config("session.lifetime") * 60;
        if ($u && !$request->is("alerts/*")) {
            session(["interactive_at" => time()]);
        }
        if (
            $u &&
            ($expired ||
                !$u->active ||
                $u->auth_version !== session("auth_version"))
        ) {
            auth()->logout();
            session()->invalidate();
            session()->regenerateToken();
            if ($request->expectsJson()) {
                abort(401);
            }
            return redirect("/login");
        }
        if (
            $u &&
            !$request->is(
                "logout",
                "account",
                "account/password",
                "account/enrol",
                "account/enable",
            ) &&
            ($u->must_change || (!$u->mfa_key && Identity::mandatory($u)))
        ) {
            if ($request->expectsJson()) {
                abort(403, "Complete sign-in requirements first.");
            }
            return redirect("/account");
        }
        $response = $next($request);
        $response->headers->set("Cache-Control", "no-store, private");
        $response->headers->set("X-Content-Type-Options", "nosniff");
        $response->headers->set("X-Frame-Options", "DENY");
        $response->headers->set("Referrer-Policy", "same-origin");
        if (!$response->headers->has("Content-Security-Policy")) {
            $response->headers->set(
                "Content-Security-Policy",
                "default-src 'self'; connect-src 'self' data:; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'",
            );
        }
        if ($request->isSecure()) {
            $response->headers->set(
                "Strict-Transport-Security",
                "max-age=31536000",
            );
        }
        if (!headers_sent()) {
            header_remove("X-Powered-By");
        }
        return $response;
    }
}
