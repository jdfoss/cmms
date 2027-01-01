<?php
use App\Planning as P;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function rejected($cb)
{
    try {
        DB::transaction($cb);
    } catch (ValidationException $e) {
        return;
    }
    throw new Exception("Expected a scheduling conflict");
}
DB::beginTransaction();
try {
    $workers = DB::table("users")
        ->where("active", true)
        ->where("role", "Engineer")
        ->limit(2)
        ->pluck("id");
    [$a, $b] = $workers->all();
    $date = "2030-01-07";
    foreach ([1, 2] as $key) {
        $sites[$key] = $site = DB::table("sites")->insertGetId([
            "name" => uniqid("Schedule"),
        ]);
        foreach ([$a, $b] as $w) {
            DB::table("memberships")->insert([
                "site_id" => $site,
                "user_id" => $w,
            ]);
        }
        $orders[$key] = DB::table("orders")->insertGetId([
            "site_id" => $site,
            "name" => "Test",
            "due" => "2030-01-10",
            "assignee" => $a,
        ]);
    }
    DB::table("order_team")->insert([
        "order_id" => $orders[1],
        "user_id" => $b,
    ]);
    $first = [
        "mode" => "book",
        "order" => $orders[1],
        "version" => 0,
        "worker" => $a,
        "start" => 480,
        "minutes" => 60,
        "day" => $date,
    ];
    $other = array_replace($first, ["order" => $orders[2], "worker" => $b]);
    P::book($sites[1], $first);
    rejected(fn() => P::book($sites[1], $first));
    rejected(fn() => P::book($sites[2], $other));
    rejected(
        fn() => P::book($sites[2], array_replace($other, ["start" => 470])),
    );
    P::book($sites[2], array_replace($other, ["start" => 540]));
    $record = DB::table("orders")->find($orders[1]);
    if ($record->due !== "2030-01-10" || $record->planned_day !== $date) {
        throw new Exception("Due date changed");
    }
    $leave = [
        "mode" => "exception",
        "worker" => $b,
        "from" => $date,
        "to" => $date,
        "reason" => "Leave",
    ];
    rejected(fn() => P::shifts($sites[1], $leave));
    P::book($sites[1], [
        "mode" => "clear",
        "order" => $orders[1],
        "version" => 1,
    ]);
    P::shifts($sites[1], $leave);
    rejected(
        fn() => P::book($sites[1], array_replace($first, ["version" => 2])),
    );
    P::shifts($sites[1], ["mode" => "reset"] + $leave);
    P::shifts($sites[1], [
        "mode" => "week",
        "worker" => $a,
        "week" => array_fill(0, 7, [
            "off" => false,
            "start" => 600,
            "end" => 1020,
        ]),
    ]);
    if (P::window($sites[1], $a, $date) !== [600, 1020]) {
        throw new Exception("Shift pattern failed");
    }
    echo "Booking, crew, cross-site, stale write, shift and absence checks passed\n";
} finally {
    DB::rollBack();
}
