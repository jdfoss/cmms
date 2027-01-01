<?php
use App\Integrity;
use Illuminate\Support\Facades\DB;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Disposable demo only. Never commit changes or delete the real private files.
DB::beginTransaction();
try {
    $site = DB::table("sites")->value("id");
    $id = DB::table("parts")->insertGetId([
        "site_id" => $site,
        "name" => "Restore test",
        "sku" => uniqid(),
        "price" => 4,
        "quantity" => 2,
    ]);
    $doc = DB::table("documents")->insertGetId([
        "site_id" => $site,
        "name" => "Restore test",
        "path" => uniqid("absent"),
    ]);
    $issues = implode("\n", iterator_to_array(Integrity::problems()));
    if (
        !str_contains($issues, "part #$id.") ||
        !str_contains($issues, "documents #$doc.")
    ) {
        throw new Exception("Missing restore warnings");
    }
    $uid = DB::table("users")->value("id");
    DB::table("tokens")->insert([
        "user_id" => $uid,
        "hash" => bin2hex(random_bytes(32)),
        "expires" => now()->addHour(),
    ]);
    $before = DB::table("users")->find($uid)->auth_version;
    Integrity::revokeRestoredAccess();
    if (
        DB::table("tokens")->exists() ||
        DB::table("users")->find($uid)->auth_version !== $before + 1
    ) {
        throw new Exception("Access survived recovery");
    }
    echo "Missing document, stock mismatch and recovery revocation checks passed\n";
} finally {
    DB::rollBack();
}
