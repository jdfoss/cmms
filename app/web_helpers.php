<?php
use App\Security;
use Illuminate\Support\Facades\{Auth, DB};
function accessSites()
{
    $u = Auth::user();
    abort_unless($u->active, 403);
    return DB::table("sites")
        ->when(
            $u->role != "Admin",
            fn($q) => $q->whereIn(
                "id",
                DB::table("memberships")
                    ->select("site_id")
                    ->where("user_id", $u->id),
            ),
        )
        ->orderBy("id")
        ->get();
}
function recogniseBrowser($user)
{
    cookie()->queue(
        cookie(
            "jdoss_verified",
            App\LoginBudget::remember(
                $user,
                request()->ip(),
                request()->cookie("jdoss_verified"),
            ),
            App\LoginBudget::REMEMBER_DAYS * 1440,
            "/",
            null,
            request()->isSecure(),
            true,
            false,
            "lax",
        ),
    );
}
function finishLogin($user)
{
    session()->forget(["pending_login", "installation", "enrol"]);
    Auth::login($user);
    recogniseBrowser($user);
    session()->regenerate();
    session([
        "interactive_at" => time(),
        "auth_version" => $user->auth_version,
    ]);
    Security::log("Signed in", $user->id, $user->id);
    return redirect()->intended("/");
}
