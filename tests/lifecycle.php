<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\Assets;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
DB::beginTransaction();
try {
    $site = DB::table("sites")->insertGetId([
        "name" => "Lifecycle " . bin2hex(random_bytes(6)),
    ]);
    $id = DB::table("assets")->insertGetId([
        "name" => "Pump",
        "site_id" => $site,
        "status" => "Operational",
    ]);
    $key = [
        "asset_id" => $id,
        "site_id" => $site,
        "name" => "Inspect",
        "due" => today(),
    ];
    $plan = DB::table("plans")->insertGetId(
        $key + ["frequency" => 30, "status" => "Active"],
    );
    $job = DB::table("orders")->insertGetId($key);
    $changes = ["status" => "Retired"];
    try {
        Assets::lifecycle($site, $id, $changes);
        throw new Exception("Retirement allowed while work remains");
    } catch (ValidationException $expected) {
    }
    DB::table("orders")
        ->where("id", $job)
        ->update(["completed_at" => now()]);
    Assets::lifecycle($site, $id, $changes);
    if (
        DB::table("plans")->find($plan)->status !== "Paused" ||
        $changes["retired"] !== today()->toDateString()
    ) {
        throw new Exception("Retirement failed");
    }
    $dest = DB::table("sites")->insertGetId([
        "name" => "Destination " . bin2hex(random_bytes(6)),
    ]);
    DB::table("assets")
        ->where("id", $id)
        ->update(["site_id" => $dest]);
    foreach ([[$dest], [$site, $dest]] as $allowed) {
        $data = Assets::related($dest, [$id], true, collect($allowed));
        if (count($data["previous"]) !== count($allowed) - 1) {
            throw new Exception("Previous-site access failed");
        }
    }
    echo "Lifecycle and transfer visibility checks passed\n";
} finally {
    DB::rollBack();
}
