<?php
// Use only on an isolated test database. Sequences advance despite rollback.
use Illuminate\Support\Facades\DB;
use App\Catalog;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
DB::beginTransaction();
try {
    $site = DB::table("sites")->insertGetId([
        "name" => "Test " . bin2hex(random_bytes(5)),
    ]);
    $plan = DB::table("plans")->insertGetId([
        "site_id" => $site,
        "name" => "Weekly",
        "status" => "Active",
        "frequency" => 7,
        "lead_days" => 1,
        "due" => today()->subDays(7),
    ]);
    Catalog::generate();
    Catalog::generate();
    $jobs = DB::table("orders")->where("plan_id", $plan);
    if (
        $jobs->count() !== 2 ||
        DB::table("plans")->find($plan)->due !==
            today()->addDays(7)->toDateString()
    ) {
        throw new Exception("PPM cadence or duplicate generation");
    }
    $part = DB::table("parts")->insertGetId([
        "site_id" => $site,
        "name" => "Seal",
        "sku" => "TEST",
        "price" => 1.99,
    ]);
    $move = ["part_id" => $part, "site_id" => $site];
    Catalog::move($move + ["amount" => 3]);
    try {
        Catalog::move($move + ["amount" => -4]);
        throw new Exception("Negative balance permitted");
    } catch (Illuminate\Validation\ValidationException $e) {
    }
    if (DB::table("parts")->find($part)->quantity !== 3) {
        throw new Exception("Stock failed");
    }
    echo "PPM catch-up, duplicate prevention and stock checks passed\n";
} finally {
    DB::rollBack();
}
