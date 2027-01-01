<?php
use Illuminate\Support\Facades\DB;
use App\{Stores, Catalog};
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
DB::beginTransaction();
try {
    $s = DB::table("sites")->insertGetId(["name" => uniqid()]);
    $p = DB::table("parts")->insertGetId([
        "site_id" => $s,
        "name" => "Seal",
        "sku" => "A",
        "price" => 10,
    ]);
    $j = DB::table("orders")->insertGetId([
        "site_id" => $s,
        "name" => "Repair",
        "due" => today(),
    ]);
    $v = DB::table("suppliers")->insertGetId([
        "site_id" => $s,
        "name" => "Parts",
    ]);
    $id = DB::table("purchases")->insertGetId([
        "site_id" => $s,
        "part_id" => $p,
        "supplier_id" => $v,
        "name" => "Buy",
        "units" => 10,
        "due" => today(),
        "unit_cost" => 10,
    ]);
    $po = fn() => DB::table("purchases")->find($id);
    Stores::receive($po(), 6);
    Stores::reserve($s, $j, $p, 5);
    foreach (
        [
            fn() => Catalog::move([
                "site_id" => $s,
                "part_id" => $p,
                "amount" => -2,
            ]),
            fn() => Stores::receive($po(), 5),
            fn() => Stores::reserve($s + 1, $j, $p, 1),
        ]
        as $bad
    ) {
        try {
            DB::transaction($bad);
            throw new Exception("Invalid stock change accepted");
        } catch (Illuminate\Validation\ValidationException $e) {
        }
    }
    Stores::receive($po(), 4);
    Catalog::move([
        "site_id" => $s,
        "part_id" => $p,
        "amount" => -3,
        "job_id" => $j,
    ]);
    if (
        $po()->status !== "Received" ||
        DB::table("parts")->find($p)->quantity !== 7 ||
        DB::table("reservations")->where("job_id", $j)->value("units") != 2
    ) {
        throw new Exception("Incorrect totals");
    }
    echo "Receipts and reservations passed\n";
} finally {
    DB::rollBack();
}
