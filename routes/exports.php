<?php
// Loaded inside the authenticated group in routes/web.php.
use App\Workload;
use Illuminate\Support\Facades\{DB, Route};

Route::get("/download/{site}/{table}", function (int $site, string $table) {
    abort_unless(accessSites()->contains("id", $site), 403);
    $u = auth()->user();
    $exports = [
        "assets" => implode(" ", App\AssetImport::COLUMNS),
        "parts" => "id name sku bin quantity minimum unit notes",
        "readings" => "id name asset_id reading unit created_at",
        "movements" => "id part_id job_id amount notes created_at",
        "downtime" =>
            "id name asset_id classification cause started ended notes",
        "inspections" => "id name asset_id status notes created_at",
        "certificates" => "id name asset_id due notes",
    ];
    if (isset($exports[$table])) {
        abort_if($u->role === "Requester", 403);
        $q = App\Register::scope(
            DB::table($table)->where("site_id", $site),
            $table,
            $site,
        );
        if ($table === "certificates") {
            $q->orderByRaw("due nulls last");
        }
        $fields = explode(" ", $exports[$table]);
        if (
            $u->role !== "Engineer" &&
            in_array($table, ["movements", "parts"])
        ) {
            $fields[] = "price";
        }
        if ($table === "assets" && $u->role === "Engineer") {
            $fields = array_diff($fields, [
                "purchase_cost",
                "replacement_cost",
            ]);
        }
    } else {
        $q = Workload::filtered(Workload::$table($site, $u), $table, $u);
        if ($table === "orders" && request("view") === "orders") {
            Workload::sort($q->reorder());
        }
        $fields =
            $table === "orders"
                ? [
                    "id",
                    "name",
                    "asset_id",
                    "priority",
                    "status",
                    "assignee",
                    "due",
                ]
                : [
                    "id",
                    "name",
                    "asset_id",
                    "priority",
                    "status",
                    "created_at",
                ];
        if ($table === "orders" && request("view") === "reports") {
            $d = request()->validate([
                "from" => "required|date_format:Y-m-d",
                "to" =>
                    "required|date_format:Y-m-d|after_or_equal:from|before_or_equal:" .
                    App\Prevention::today(),
            ]);
            $q = Workload::completedBetween($q, $d["from"], $d["to"]);
            $fields = ["id", "name", "completed_at", "hours"];
        }
    }
    $zone = DB::table("organisation")->value("timezone");
    $name = fn($from, $key, $as) => DB::raw(
        "(select name from $from where $from.id=$table.$key) as $as",
    );
    $columns = [];
    foreach ($fields as $k) {
        // Times carry their zone in the heading and match the times on screen.
        $local = in_array($k, [
            "created_at",
            "completed_at",
            "started",
            "ended",
        ]);
        $columns[$local ? "$k ($zone)" : $k] = $local
            ? DB::raw(
                "to_char($table.$k at time zone (select timezone from organisation limit 1),'YYYY-MM-DD HH24:MI') as $k",
            )
            : match ($k) {
                "part_id" => $name("parts", $k, "part"),
                "asset_id" => $name("assets", $k, "asset"),
                "assignee" => $name("users", $k, "assigned_to"),
                "location" => $name("locations", "location_id", $k),
                "reference" => DB::raw("'AST-'||$table.id as reference"),
                "parent_reference" => DB::raw(
                    "'AST-'||$table.parent_id as parent_reference",
                ),
                default => "$table.$k",
            };
    }
    $headers = array_map(
        fn($k) => match ($k) {
            "part_id" => "part",
            "asset_id" => "asset",
            "assignee" => "assigned_to",
            default => $k,
        },
        array_keys($columns),
    );
    $q->orderByDesc("$table.id");
    return response()->streamDownload(
        function () use ($q, $headers, $columns, $table) {
            $file = fopen("php://output", "w");
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $headers, ",", '"', "");
            $q->select(array_values($columns));
            foreach (Workload::stream($q) as $record) {
                $values = array_values((array) $record);
                foreach ($values as $i => $s) {
                    if (
                        is_string($s) &&
                        !is_numeric($s) &&
                        preg_match("/^\s*[=+@-]/u", $s)
                    ) {
                        $values[$i] = "'" . $s;
                    }
                }
                fputcsv($file, $values, ",", '"', "");
            }
            fclose($file);
        },
        "$table.csv",
        ["Content-Type" => "text/csv"],
    );
})
    ->whereNumber("site")
    ->whereIn("table", [
        "orders",
        "requests",
        "assets",
        "parts",
        "readings",
        "movements",
        "inspections",
        "downtime",
        "certificates",
    ]);
