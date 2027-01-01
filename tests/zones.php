<?php
// Local days, independent sign-off, repeated imports and export order.
// Everything is rolled back.
use App\{AssetImport, Assets, Identity, LoginBudget, Management, Workload};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function checkZone($ok, $message)
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
$allowed = function (callable $run) {
    try {
        $run();
        return true;
    } catch (ValidationException) {
        return false;
    }
};
$zone = fn($name) => DB::table("organisation")->update(["timezone" => $name]);
DB::beginTransaction();
try {
    $site = DB::table("sites")->insertGetId(["name" => "Zone " . uniqid()]);
    $people = DB::table("users")->orderBy("id")->limit(2)->pluck("id");
    $base = ["site_id" => $site, "name" => "Zone check"];
    $order = DB::table("orders")->insertGetId(
        $base + ["due" => "2026-06-01", "status" => "On hold"],
    );
    DB::table("permits")->insert([
        "order_id" => $order,
        "hazards" => "Heat",
        "controls" => "Cool",
        "ppe" => "Gloves",
        "isolation" => "Lock",
        "valid_until" => "2026-06-10",
        "author" => $people[0],
        "issuer" => $people[1],
        "status" => "Issued",
    ]);
    $ready = fn() => $allowed(fn() => Management::ready($order));
    // Auckland is 12 hours ahead and Los Angeles seven behind in June.
    foreach (
        [
            ["Pacific/Auckland", "2026-06-10 11:30", true],
            ["Pacific/Auckland", "2026-06-10 12:30", false],
            ["America/Los_Angeles", "2026-06-11 06:30", true],
            ["America/Los_Angeles", "2026-06-11 07:30", false],
            ["Europe/London", "2026-06-10 22:30", true],
            ["Europe/London", "2026-06-10 23:30", false],
        ]
        as [$name, $moment, $expected]
    ) {
        $zone($name);
        Carbon::setTestNow($moment);
        checkZone($ready() === $expected, "Permit at $moment in $name");
    }
    $zone("Pacific/Auckland");
    Carbon::setTestNow("2026-06-10 12:30");
    $data = ["status" => "Retired"];
    Assets::lifecycle($site, null, $data);
    checkZone($data["retired"] === "2026-06-11", "Retirement day");
    Carbon::setTestNow();

    // 10 December 2025, 11:00 to 21:00 UTC, is 11 December from midnight to 10:00.
    $asset = DB::table("assets")->insertGetId(
        $base + ["commissioned" => "2025-01-01"],
    );
    DB::table("downtime")->insert(
        $base + [
            "asset_id" => $asset,
            "started" => "2025-12-10 11:00+00",
            "ended" => "2025-12-10 21:00+00",
            "classification" => "Unplanned",
        ],
    );
    DB::table("orders")->insert(
        $base + [
            "due" => "2025-12-11",
            "status" => "Completed",
            "hours" => 1,
            "completed_at" => "2025-11-30 11:30+00",
        ],
    );
    $manager = (object) ["id" => $people[0], "role" => "Manager"];
    $period = fn($from, $to) => Workload::period(
        $site,
        $manager,
        $from,
        $to,
        null,
    );
    checkZone(
        (float) $period("2025-12-11", "2025-12-11")["outage"]->hours === 10.0 &&
            (float) $period("2025-12-10", "2025-12-10")["outage"]->hours ===
                0.0,
        "Report day boundary",
    );
    checkZone(
        $period("2025-12-01", "2025-12-31")["months"]->all() === [
            ["2025-12", 1],
        ] && $period("2025-11-01", "2025-11-30")["stats"]->n === 0,
        "Report month boundary",
    );
    DB::table("orders")->insert(
        $base + [
            "due" => "2025-12-11",
            "status" => "Completed",
            "hours" => 1,
            "completed_at" => now(),
        ],
    );
    checkZone(
        Workload::summary($site, $manager)->completed_at->keys()->all() === [
            now("Pacific/Auckland")->toDateString(),
        ],
        "Activity chart day",
    );

    // Independent sign-off needs two people at every site.
    DB::table("users")->update(["active" => false]);
    $person = fn($role) => DB::table("users")->insertGetId([
        "name" => $role,
        "email" => uniqid() . "@example.invalid",
        "password" => "x",
        "role" => $role,
        "active" => true,
    ]);
    $person("Admin");
    $second = $person("Manager");
    DB::table("organisation")->update(["second_signoff" => true]);
    checkZone(Identity::singleCloserSites()->has($site), "Lone closer missed");
    checkZone(
        Workload::alerts($site, $manager)["closers"] === true &&
            str_contains(Identity::closureWarning(), "Only one person"),
        "No sign-off warning",
    );
    DB::table("memberships")->insert([
        "user_id" => $second,
        "site_id" => $site,
    ]);
    checkZone(!Identity::singleCloserSites()->has($site), "Second closer");

    // Repeated imports ask first, then skip or add.
    auth()->onceUsingId($second);
    $import = function ($rows, $mode = null) use ($site) {
        request()->replace([
            "rows" => array_map(
                fn($r) => $r + [
                    "criticality" => "Normal",
                    "status" => "Operational",
                ],
                $rows,
            ),
            "duplicates" => $mode,
        ]);
        AssetImport::run($site);
    };
    $count = fn() => DB::table("assets")->where("site_id", $site)->count();
    $rows = [
        ["name" => "Line", "reference" => "1", "location" => "Hall"],
        ["name" => "Motor", "serial" => "Z-1", "parent_reference" => "1"],
        ["name" => "Lamp", "location" => "Hall"],
        ["name" => "Lamp", "location" => "Hall"],
    ];
    $before = $count();
    $import($rows);
    checkZone($count() === $before + 4, "Identical new rows refused");
    checkZone(!$allowed(fn() => $import($rows)), "Repeated import accepted");
    checkZone(
        !$allowed(fn() => $import($rows, "skip")) && $count() === $before + 4,
        "Nothing left to import",
    );
    $import([...$rows, ["name" => "Fan", "parent_reference" => "1"]], "skip");
    $fan = DB::table("assets")->where(["site_id" => $site, "name" => "Fan"]);
    checkZone(
        $count() === $before + 5 &&
            DB::table("assets")->find($fan->value("parent_id"))->name ===
                "Line",
        "Skipped parent not linked",
    );
    checkZone(!$allowed(fn() => $import($rows, "add")), "Serial reused");
    $import([["name" => "lamp ", "location" => "hall"]], "add");
    checkZone($count() === $before + 6, "Deliberate copy refused");

    // An unlock reaches every address the account was guessed from.
    $email = uniqid() . "@example.invalid";
    foreach (["local", "known", "new"] as $lane) {
        for ($i = 0; $i < 5; $i++) {
            LoginBudget::reserve("192.0.2.77", $email, $lane);
        }
    }
    $try = fn() => $allowed(
        fn() => LoginBudget::reserve("192.0.2.77", $email, "local"),
    );
    checkZone(!$try(), "Shared address limit");
    LoginBudget::clear(strtoupper($email));
    checkZone($try(), "Unlock left a limit behind");

    // Exports keep the chosen order across batches.
    DB::table("orders")->insert([
        ["name" => "b", "due" => "2026-01-02"] + $base,
        ["name" => "a", "due" => "2026-01-03"] + $base,
        ["name" => "c", "due" => "2026-01-01"] + $base,
    ]);
    request()->replace(["sort" => "due", "dir" => "asc"]);
    $sorted = Workload::sort(
        DB::table("orders")
            ->where("site_id", $site)
            ->whereIn("name", ["a", "b", "c"])
            ->select("name"),
    )->orderByDesc("orders.id");
    checkZone(
        array_column(
            iterator_to_array(Workload::stream($sorted, 2), false),
            "name",
        ) === ["c", "b", "a"],
        "Export order",
    );
    checkZone(
        str_contains(Identity::weakness("blue tractor window", []), "words") &&
            !str_contains(
                Identity::weakness("blue tractor window", []),
                "organisation",
            ),
        "Passphrase advice",
    );
    echo "Local days, sign-off, imports, unlock and export order passed\n";
} finally {
    Carbon::setTestNow();
    DB::rollBack();
}
