<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\{AssetImport, LoginBudget, Register, Catalog, Security, Workload};
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function checkSafeguard($ok, $msg)
{
    if (!$ok) {
        throw new RuntimeException($msg);
    }
}
DB::beginTransaction();
try {
    $site = DB::table("sites")->insertGetId(["name" => uniqid()]);
    $base = ["site_id" => $site, "name" => "Motor"];
    $parent = DB::table("assets")->insertGetId(
        $base + [
            "category" => "Tank",
            "status" => "Under maintenance",
            "warranty_until" => today(),
        ],
    );
    $child = DB::table("assets")->insertGetId($base + ["parent_id" => $parent]);
    DB::table("assets")->insert(array_fill(0, 105, $base));
    $assets = fn() => DB::table("assets")->where("site_id", $site);
    $pages = [];
    $list = function ($args) use (&$pages, $site, $assets) {
        request()->replace($args);
        return Register::page(
            $assets(),
            "assets",
            $site,
            "assets",
            null,
            $pages,
        );
    };
    checkSafeguard(
        $list([
            "state" => "Under maintenance",
            "category" => "Tank",
            "warranty" => 1,
        ])->sole()->id === $parent && $pages["expiring"] === 1,
        "Asset filters",
    );
    checkSafeguard(
        $list(["registerSearch" => "AST-000" . $parent])->sole()->id ===
            $parent,
        "Tag",
    );
    $list(["tree" => 1, "allBranches" => 1, "register" => 2]);
    checkSafeguard($pages["assets"]["count"] === 107, "Missing component");
    $rows = $list(["tree" => 1, "expand" => (string) $parent, "register" => 2]);
    checkSafeguard($rows->firstWhere("id", $child)->depth === 1, "Tree depth");
    DB::table("organisation")->update(["timezone" => "Europe/London"]);
    $event = $base + [
        "asset_id" => $child,
        "started" => "2025-10-26 00:30:00+00",
        "ended" => "2025-10-26 02:30:00+00",
        "classification" => "Unplanned",
        "cause" => "Other",
    ];
    $id = DB::table("downtime")->insertGetId($event);
    request()->replace(
        ["started" => "2025-10-26T01:30", "ended" => "2025-10-26T02:30"] +
            $event,
    );
    $values = Catalog::validate("downtime", $site, $id);
    checkSafeguard(
        str_starts_with($values["started"], "2025-10-26T00:30"),
        "DST fold changed",
    );
    DB::table("downtime")->insert($event);
    request()->replace(["since" => "2025-10-26", "through" => "2025-10-26"]);
    $loss = Register::loss(
        Register::scope(
            DB::table("downtime")->where("site_id", $site),
            "downtime",
            $site,
        ),
    );
    checkSafeguard(
        $loss["hours"] === 2.0 &&
            $loss["overlap"] === 2.0 &&
            $loss["count"] === 2,
        "Global downtime totals",
    );
    checkSafeguard(
        !str_contains(
            Catalog::diff(
                (object) ["specifications" => '{"a": "b", "c": "d"}'],
                ["specifications" => '{"c":"d","a":"b"}'],
            ),
            "Updated",
        ),
        "False change",
    );
    $fault = DB::table("requests")->insertGetId(
        $base + ["priority" => "Emergency"],
    );
    DB::table("orders")->insert(
        $base + [
            "priority" => "Emergency",
            "request_id" => $fault,
            "due" => today(),
        ],
    );
    checkSafeguard(
        DB::table("emergency_mail")->where("site_id", $site)->count() === 1,
        "Duplicate emergency",
    );
    $failed = DB::table("emergency_mail")->where("site_id", $site)->value("id");
    DB::table("emergency_mail")
        ->where("site_id", "!=", $site)
        ->update(["retry_at" => now()->addDay()]);
    DB::table("orders")->insert(
        $base + [
            "asset_id" => $parent,
            "priority" => "Emergency",
            "due" => today(),
        ],
    );
    $mailer = new class {
        public $messages = [];
        public function raw($body, $send)
        {
            $this->messages[] = $body;
            if (count($this->messages) === 1) {
                throw new RuntimeException("Simulated transport failure");
            }
        }
    };
    Illuminate\Support\Facades\Mail::swap($mailer);
    config([
        "emergency.recipient" => "test@example.invalid",
        "mail.default" => "smtp",
    ]);
    DB::table("emergency_mail")
        ->where("site_id", $site)
        ->update(["retry_at" => now()->subMinute()]);
    Illuminate\Support\Facades\Artisan::call("jdoss:emergencies");
    checkSafeguard(
        count($mailer->messages) === 2 &&
            str_contains($mailer->messages[1], "Asset: Motor") &&
            DB::table("emergency_mail")->where("site_id", $site)->sole()->id ===
                $failed,
        "Mail queue blocked",
    );
    $refused = function ($fn, $message) {
        try {
            $fn();
        } catch (ValidationException) {
            return;
        }
        throw new RuntimeException($message);
    };
    $email = uniqid() . "@example.invalid";
    // Two hostile addresses cannot use up a third person's first sign-in.
    foreach (["a", "b"] as $hostile) {
        for ($i = 0; $i < 5; $i++) {
            LoginBudget::reserve("$hostile-$site", $email, "new");
        }
        $refused(
            fn() => LoginBudget::reserve("$hostile-$site", $email, "new"),
            "Pair budget exceeded",
        );
    }
    LoginBudget::refund(LoginBudget::reserve("victim-$site", $email, "new"));
    // A wide attack still ends at the account limit, except for known devices.
    for ($i = 10; $i < 100; $i++) {
        LoginBudget::reserve("fixture-$site-$i", $email, "new");
    }
    $refused(
        fn() => LoginBudget::reserve("fixture-$site-x", $email, "new"),
        "Account budget exceeded",
    );
    foreach (["known", "local"] as $lane) {
        LoginBudget::refund(
            LoginBudget::reserve("fixture-$site-x", $email, $lane),
        );
    }
    LoginBudget::clear($email);
    LoginBudget::reserve("fixture-$site-x", $email, "new");
    for ($i = 0; $i < 20; $i++) {
        LoginBudget::reserve("shared-$site", $email . $i, "new");
    }
    $refused(
        fn() => LoginBudget::reserve("shared-$site", $email . "x", "new"),
        "Address budget exceeded",
    );
    // One IPv6 network shares an allowance.
    for ($i = 0; $i < 5; $i++) {
        LoginBudget::reserve("2001:db8:1:2::$i", $email, "new");
    }
    $refused(
        fn() => LoginBudget::reserve("2001:db8:1:2:ffff::9", $email, "new"),
        "IPv6 rotation",
    );
    $people = DB::table("users")->orderBy("id")->limit(2)->get();
    checkSafeguard(
        LoginBudget::lane($people[0], "192.0.2.1", null) === "new",
        "New browser",
    );
    $cookie = LoginBudget::remember($people[0], "192.0.2.1", null);
    $cookie = LoginBudget::remember($people[1], "192.0.2.1", $cookie);
    checkSafeguard(
        LoginBudget::lane($people[0], "192.0.2.9", $cookie) === "known" &&
            LoginBudget::lane($people[1], "192.0.2.9", $cookie) === "known" &&
            LoginBudget::lane($people[0], "192.0.2.1", null) === "local",
        "Shared device or address forgotten",
    );
    for ($i = 0; $i < 6; $i++) {
        Security::rejected($people[0]->id);
    }
    checkSafeguard(
        DB::table("security_log")
            ->where(["action" => "Password rejected"])
            ->where("subject", $people[0]->id)
            ->orderByDesc("id")
            ->value("attempts") >= 6,
        "Uncounted password failures",
    );
    $admin = DB::table("users")
        ->where(["role" => "Admin", "active" => true])
        ->first();
    auth()->onceUsingId($admin->id);
    $run = function ($path, $query = []) use ($app, $site) {
        request()->replace(["site" => $site] + $query);
        $req = Illuminate\Http\Request::create($path);
        $req->headers->set("X-Inertia", "true");
        $route = $app["router"]->getRoutes()->match($req);
        $out = $route->run();
        if ($path === "/") {
            return $out->toResponse($req)->getData(true)["props"];
        }
        ob_start();
        $out->sendContent();
        return ob_get_clean();
    };
    DB::statement(
        "insert into parts(site_id,name,sku,quantity,minimum,price) select ?, 'Valve '||g,'stock-'||g,case when g<=12 then 0 else 10 end,2,5 from generate_series(1,115) g",
        [$site],
    );
    $part = DB::table("parts")->where("site_id", $site)->value("id");
    DB::table("readings")->insert(
        array_fill(
            0,
            105,
            $base + ["asset_id" => $parent, "reading" => 1, "unit" => "m"],
        ),
    );
    DB::table("movements")->insert(
        array_fill(0, 105, [
            "site_id" => $site,
            "part_id" => $part,
            "amount" => 1,
            "notes" => "Receipt",
        ]),
    );
    DB::table("inspections")->insert(
        array_fill(0, 105, $base + ["asset_id" => $parent, "status" => "Pass"]),
    );
    DB::table("certificates")->insert(
        array_fill(0, 105, $base + ["asset_id" => $parent, "due" => today()]),
    );
    $stock = $run("/", ["view" => "parts"]);
    checkSafeguard(
        $stock["inventory"]["low"] === 12 &&
            count($stock["tables"]["parts"]) === 100,
        "Low stock query",
    );
    checkSafeguard(
        empty($stock["tables"]["certificates"]),
        "Certificates on inventory",
    );
    foreach (
        [
            "assets" => 107,
            "parts" => 115,
            "readings" => 105,
            "movements" => 105,
            "inspections" => 105,
            "certificates" => 105,
        ]
        as $table => $expected
    ) {
        $props = $run("/", ["view" => $table]);
        checkSafeguard(
            count($props["tables"][$table]) <= 100 &&
                $props["pages"][$table]["count"] === $expected,
            "Paging " . $table,
        );
        $csv = $run("/download/$site/$table");
        checkSafeguard(
            substr_count($csv, "\n") === $expected + 1,
            "CSV total " . $table,
        );
    }
    $stops = $run("/", ["view" => "downtime", "registerSearch" => "zzzz"]);
    checkSafeguard(
        $stops["pages"]["downtime"]["count"] === 0 &&
            $stops["pages"]["loss"]["count"] === 2,
        "Search changed downtime totals",
    );
    checkSafeguard(
        str_contains(
            $run("/download/$site/downtime"),
            '"started (Europe/London)"',
        ) &&
            str_contains(
                $run("/download/$site/downtime"),
                '"2025-10-26 01:30","2025-10-26 02:30"',
            ),
        "CSV local time",
    );
    DB::table("certificates")->insert([
        ["name" => "Soonest", "due" => today()->subYear()] + $base,
        ["name" => "Latest", "due" => today()->addYear()] + $base,
    ]);
    checkSafeguard(
        $run("/", ["view" => "certificates"])["tables"]["certificates"][0][
            "name"
        ] === "Soonest",
        "Certificate order",
    );
    DB::table("locations")->insert([
        "site_id" => $site,
        "name" => "Boiler house",
    ]);
    DB::table("assets")
        ->where("id", $child)
        ->update([
            "location_id" => DB::table("locations")
                ->where("site_id", $site)
                ->value("id"),
            "serial" => "=SUM(1)",
            "purchase_cost" => "12.50",
        ]);
    $lines = array_map(
        fn($l) => str_getcsv($l, ",", '"', ""),
        explode("\n", trim(substr($run("/download/$site/assets"), 3))),
    );
    $keys = array_shift($lines);
    checkSafeguard($keys === AssetImport::COLUMNS, "Import headings");
    $import = array_map(fn($l) => array_combine($keys, $l), $lines);
    foreach ($import as &$line) {
        $line["serial"] = ltrim($line["serial"], "'");
    }
    unset($line);
    $copy = DB::table("sites")->insertGetId(["name" => uniqid()]);
    request()->replace(["rows" => $import]);
    AssetImport::run($copy);
    $copied = DB::table("assets")->where("site_id", $copy);
    $moved = (clone $copied)->where("serial", "=SUM(1)")->sole();
    checkSafeguard(
        (clone $copied)->count() === 107 &&
            $moved->purchase_cost === "12.50" &&
            DB::table("locations")->find($moved->location_id)->name ===
                "Boiler house" &&
            DB::table("assets")->find($moved->parent_id)->site_id === $copy,
        "Export did not import again",
    );
    foreach (
        [
            [["name" => "A", "parent_reference" => "X"]],
            [
                ["name" => "A", "reference" => "1", "parent_reference" => "2"],
                ["name" => "B", "reference" => "2", "parent_reference" => "1"],
            ],
            [
                ["name" => "A", "serial" => "s"],
                ["name" => "B", "serial" => "S"],
            ],
            [["name" => "A", "colour" => "red"]],
        ]
        as $bad
    ) {
        $refused(function () use ($bad, $copy) {
            request()->replace([
                "rows" => array_map(
                    fn($r) => $r + [
                        "criticality" => "Normal",
                        "status" => "Operational",
                    ],
                    $bad,
                ),
            ]);
            AssetImport::run($copy);
        }, "Bad import accepted");
    }
    $detail = $run("/", ["view" => "assets", "equipment" => $child]);
    checkSafeguard(
        in_array($parent, array_column($detail["tables"]["assets"], "id")),
        "Missing parent",
    );
    $post = function ($path, $fields) use ($app) {
        request()->replace($fields);
        $route = $app["router"]
            ->getRoutes()
            ->match(Illuminate\Http\Request::create($path, "POST"));
        return $route->run();
    };
    $plan = $base + [
        "asset_id" => $parent,
        "cadence" => "Fixed",
        "frequency" => 1,
        "interval_unit" => "Days",
        "lead_days" => 0,
        "due" => "2020-01-01",
        "status" => "Paused",
    ];
    $id = DB::table("plans")->insertGetId($plan + ["review_required" => true]);
    $actor = auth()->user();
    checkSafeguard(
        Workload::alerts($site, $actor)["review"] === 1,
        "No warning",
    );
    $engineer = (object) ["id" => $actor->id, "role" => "Engineer"];
    checkSafeguard(
        Workload::alerts($site, $engineer)["review"] === 0,
        "Engineer warning",
    );
    $post(
        "/save/$site/plans/$id",
        $plan + [
            "edit_version" => DB::table("plans")->find($id)->edit_version,
            "acknowledge" => true,
        ],
    );
    checkSafeguard(
        Workload::alerts($site, $actor)["review"] === 0 &&
            DB::table("plans")->find($id)->status === "Paused",
        "Acknowledgement",
    );
    $job = DB::table("orders")->where("request_id", $fault)->value("id");
    DB::table("requests")
        ->where("id", $fault)
        ->update(["reporter" => $actor->id, "unread" => false]);
    $post("/action/$site/orders/$job/Start", []);
    $post("/action/$site/orders/$job/Complete", [
        "resolution" => "Repaired",
        "hours" => "2",
    ]);
    $updated = DB::table("requests")->find($fault);
    checkSafeguard(
        $updated->unread && $updated->status === "Completed",
        "Completion notification",
    );
    checkSafeguard(
        Workload::alerts($site, $actor)["closure"] === 1 &&
            Workload::alerts($site, $engineer)["closure"] === 0,
        "Completed work awaiting closure",
    );
    DB::table("organisation")->update(["second_signoff" => true]);
    $refused(
        fn() => $post("/action/$site/orders/$job/Close", []),
        "Closed own work",
    );
    DB::table("organisation")->update(["second_signoff" => false]);
    $post("/action/$site/orders/$job/Close", []);
    checkSafeguard(
        Workload::alerts($site, $actor)["closure"] === 0,
        "Lone manager could not close work",
    );
    $selection = $run("/", ["view" => "assets"]);
    $post("/assets/$site/bulk", [
        "field" => "category",
        "value" => "Critical motors",
        "snapshot" => $selection["pages"]["snapshot"],
    ]);
    checkSafeguard(
        $assets()->where("category", "Critical motors")->count() === 107,
        "Bulk changed only the current page",
    );
    echo "Register, DST, audit, emergency and login safeguards passed\n";
} finally {
    DB::rollBack();
}
