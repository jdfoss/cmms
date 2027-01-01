<?php
use App\Prevention as P;
use Illuminate\Support\Facades\DB;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function verifyCase($ok, $name)
{
    if (!$ok) {
        throw new Exception($name);
    }
}
DB::beginTransaction();
try {
    $site = DB::table("sites")->insertGetId([
        "name" => "PM-" . bin2hex(random_bytes(5)),
    ]);
    $base = ["site_id" => $site, "name" => "Test"];
    $asset = DB::table("assets")->insertGetId($base);
    $proc = DB::table("procedures")->insertGetId(
        $base + ["steps" => "Check seals\nCheck pressure", "estimate" => 1.25],
    );
    $common = $base + [
        "asset_id" => $asset,
        "procedure_id" => $proc,
        "status" => "Active",
    ];
    $plan = DB::table("plans")->insertGetId(
        $common + [
            "due" => today()->subDays(70),
            "frequency" => 30,
            "lead_days" => 0,
            "cadence" => "Floating",
        ],
    );
    verifyCase(
        P::generate($site) === 1 && P::generate($site) === 0,
        "Floating duplication",
    );
    $job = DB::table("orders")->where("plan_id", $plan)->first();
    DB::table("procedures")
        ->where("id", $proc)
        ->update(["steps" => "New step", "revision" => 2]);
    verifyCase(
        DB::table("order_tasks")->where("order_id", $job->id)->count() === 2 &&
            $job->procedure_revision === 1,
        "Procedure history",
    );
    P::finish($plan);
    verifyCase(
        DB::table("plans")->find($plan)->due ===
            today()->addDays(30)->toDateString(),
        "Completion anchor",
    );
    $month = (object) [
        "interval_unit" => "Months",
        "frequency" => 1,
        "anchor_day" => 31,
        "cadence" => "Fixed",
    ];
    $feb = P::advance($month, "2028-01-31");
    verifyCase(
        $feb->toDateString() === "2028-02-29" &&
            P::advance($month, $feb)->toDateString() === "2028-03-31",
        "Leap year",
    );
    $t = DB::table("triggers")->insertGetId(
        $common + [
            "meter" => "Hours",
            "unit" => "h",
            "threshold" => 500,
            "step" => 500,
        ],
    );
    $record = [
        "asset_id" => $asset,
        "name" => "Hours",
        "unit" => "h",
        "site_id" => $site,
    ];
    foreach ([400, 500, 501, 1540, 1540] as $v) {
        $d = $record + ["reading" => $v];
        P::reading(DB::table("readings")->insertGetId($d), $d);
    }
    verifyCase(
        DB::table("triggers")->find($t)->threshold == 2000 &&
            DB::table("orders")->where("trigger_id", $t)->count() === 2,
        "Meter increment",
    );
    echo "Floating dates, leap year, procedure snapshot and meter checks passed\n";
} finally {
    DB::rollBack();
}
