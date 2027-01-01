<?php
use Illuminate\Support\Facades\DB;
use App\Management as M;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
DB::beginTransaction();
try {
    [$a, $b] = DB::table("users")->limit(2)->pluck("id")->all();
    $s = DB::table("sites")->insertGetId(["name" => uniqid()]);
    $j = DB::table("orders")->insertGetId([
        "site_id" => $s,
        "name" => "Repair",
        "due" => today(),
    ]);
    M::apply($s, $j, $a, "prepare", [
        "valid_until" => today(),
        "hazards" => "Heat",
        "controls" => "Cool",
        "isolation" => "Disconnect",
        "ppe" => "Gloves",
    ]);
    $d = ["permit" => DB::table("permits")->where("order_id", $j)->value("id")];
    foreach (
        [fn() => M::ready($j), fn() => M::apply($s, $j, $a, "issue", $d)]
        as $bad
    ) {
        try {
            $bad();
            throw new Exception("Permit gate failed");
        } catch (Illuminate\Validation\ValidationException $e) {
        }
    }
    M::apply($s, $j, $b, "issue", $d);
    M::ready($j);
    M::apply($s, $j, $a, "charge", [
        "category" => "Labour",
        "rate" => 25,
        "quantity" => 1.5,
        "description" => "Repair",
    ]);
    if (DB::table("job_costs")->find($j)->total != 37.5) {
        throw new Exception("Incorrect costs");
    }
    echo "Permit gates and costing passed\n";
} finally {
    DB::rollBack();
}
