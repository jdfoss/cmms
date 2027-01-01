<?php
use Illuminate\Support\Facades\{DB, Crypt};
use App\{Security, Installation};
use PragmaRX\Google2FA\Google2FA;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
DB::beginTransaction();
try {
    try {
        Installation::issue();
        throw new Exception("Installer reopened");
    } catch (Illuminate\Validation\ValidationException $e) {
    }
    $auth = new Google2FA();
    $seed = $auth->generateSecretKey(32);
    $code = $auth->getCurrentOtp($seed);
    $id = DB::table("users")->insertGetId([
        "email" => uniqid() . "@example.test",
        "name" => "Temporary account",
        "password" => "unused",
        "mfa_key" => Crypt::encryptString($seed),
        "recovery" => json_encode([hash("sha256", "sample-recovery")]),
    ]);
    $get = fn() => DB::table("users")->lockForUpdate()->find($id);
    if (!Security::consume($get(), $code) || Security::consume($get(), $code)) {
        throw new Exception("OTP replay");
    }
    if (
        !Security::consume($get(), "sample-recovery") ||
        Security::consume($get(), "sample-recovery")
    ) {
        throw new Exception("Recovery replay");
    }
    DB::table("tokens")->insert([
        "user_id" => $id,
        "hash" => bin2hex(random_bytes(32)),
        "expires" => now()->addHour(),
    ]);
    Security::invalidate($id);
    if (
        DB::table("tokens")->where("user_id", $id)->exists() ||
        $get()->auth_version !== 1
    ) {
        throw new Exception("Revocation failed");
    }
    echo "Installation lock, OTP replay, recovery and token revocation passed\n";
} finally {
    DB::rollBack();
}
