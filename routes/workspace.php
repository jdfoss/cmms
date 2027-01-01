<?php
// Loaded inside the authenticated group in routes/web.php.
use App\{Assets, Execution, Workload};
use App\Catalog as C;
use Illuminate\Support\Facades\{Auth, DB, Route};
use Inertia\Inertia;

Route::get("/", function () {
    $sites = accessSites();
    $site = (int) request("site", $sites->first()?->id);
    abort_unless($sites->contains("id", $site), 403);
    $u = Auth::user();
    $tables = [];
    $pages = [];
    $view = request("view", "dashboard");
    $equipment = request()->integer("equipment", request()->integer("asset"));
    foreach (C::FIELDS as $t => $fields) {
        if (in_array($t, ["users", "sites"])) {
            continue;
        }
        $q = DB::table($t)->where("site_id", $site);
        if ($u->role == "Requester") {
            if (!in_array($t, ["assets", "requests"])) {
                continue;
            }
            if ($t == "requests") {
                $q->where("reporter", $u->id);
            } else {
                $q->select("id", "name");
            }
        }
        if ($u->role == "Engineer") {
            if (
                in_array($t, [
                    "projects",
                    "purchases",
                    "suppliers",
                    "competencies",
                    "contractors",
                ])
            ) {
                continue;
            }
            if ($t == "orders") {
                Execution::assigned($q, $u->id);
            }
        }
        if (
            $t === "assets" &&
            $view !== "assets" &&
            !$equipment &&
            $u->role !== "Requester"
        ) {
            $q->select(["id", "name", "status"]);
        }
        // History is fetched only for its register, a selected asset or the jobs on this page.
        if (
            in_array($t, ["readings", "inspections", "documents", "downtime"])
        ) {
            if ($equipment) {
                $q->where("asset_id", $equipment);
            } elseif ($view !== $t) {
                $tables[$t] = collect();
                continue;
            }
            if ($t === "documents") {
                $q->select(["id", "site_id", "asset_id", "name", "notes"]);
            }
        }
        if (
            $t === "certificates" &&
            in_array($view, ["certificates", "competencies", "contractors"])
        ) {
            $due = (clone $q)->where(
                "due",
                "<=",
                App\Prevention::localDay()->addDays(30),
            );
            $pages["dueCount"] = $due->count();
            $tables["dueCertificates"] = $due->orderBy("due")->limit(30)->get();
        }
        if ($t === "certificates" && $view !== "certificates") {
            $tables[$t] = collect();
            continue;
        }
        if ($t === "movements" && $view !== "movements") {
            $q->whereIn("job_id", $tables["orders"]->pluck("id"));
        }
        if ($t === "parts" && $view !== "parts") {
            $q->select(["id", "name", "sku", "minimum", "quantity"]);
        }
        if (in_array($t, ["assets", "parts"])) {
            $records = App\Register::page(
                $q,
                $t,
                $site,
                $view,
                $equipment,
                $pages,
            );
        } elseif (
            in_array($t, [
                "readings",
                "movements",
                "downtime",
                "inspections",
                "certificates",
            ]) &&
            $view === $t &&
            !$equipment
        ) {
            if ($t === "downtime") {
                // The table search narrows the list, not the analysis.
                $pages["loss"] = App\Register::loss(
                    App\Register::scope(clone $q, $t, $site, false),
                );
            }
            App\Register::scope($q, $t, $site);
            $paginator = $q
                ->when(
                    $t === "certificates",
                    fn($q) => $q->orderByRaw("due nulls last"),
                )
                ->orderByDesc("id")
                ->paginate(
                    50,
                    ["*"],
                    "register",
                    max(1, request()->integer("register")),
                );
            $pages[$t] = [
                "number" => $paginator->currentPage(),
                "last" => $paginator->lastPage(),
                "count" => $paginator->total(),
            ];
            $records = $paginator->getCollection();
        } else {
            if (
                in_array($t, ["readings", "inspections", "downtime"]) &&
                $equipment
            ) {
                $q->limit(200);
            }
            $records = in_array($t, ["requests", "orders"])
                ? Workload::page($q, $t, $u, $pages)
                : $q->orderByDesc("id")->get();
        }
        $tables[$t] = $records->map(function ($r) use ($u) {
            if (isset($r->path)) {
                $r->attachment = true;
            }
            unset($r->path, $r->extracted);
            if (isset($r->specifications)) {
                $r->specifications = json_decode($r->specifications);
            }

            if ($u->role == "Engineer") {
                unset(
                    $r->price,
                    $r->cost,
                    $r->purchase_cost,
                    $r->replacement_cost,
                );
            }
            return $r;
        });
    }
    if (
        $equipment &&
        !$tables["assets"]->isEmpty() &&
        $u->role !== "Requester"
    ) {
        $parent = $tables["assets"]->firstWhere("id", $equipment)?->parent_id;
        if ($parent && !$tables["assets"]->contains("id", $parent)) {
            $a = DB::table("assets")
                ->where("site_id", $site)
                ->find($parent, ["id", "name"]);
            if ($a) {
                $tables["assets"]->push($a);
            }
        }
    }
    App\Register::references(
        $tables,
        $pages,
        $site,
        $view,
        $u->role === "Requester",
    );
    if ($u->role != "Requester") {
        $tables["reservations"] = DB::table("reservations")
            ->whereIn("job_id", $tables["orders"]->pluck("id"))
            ->get();
        $held = DB::table("reservations")
            ->whereIn("part_id", $tables["parts"]->pluck("id"))
            ->groupBy("part_id")
            ->selectRaw("part_id,sum(units) as total")
            ->pluck("total", "part_id");
        foreach ($tables["parts"] as $part) {
            $part->reserved = (int) ($held[$part->id] ?? 0);
            $part->available = $part->quantity - $part->reserved;
        }
        $tables["connections"] = DB::table("tokens")
            ->where("user_id", $u->id)
            ->where("expires", ">", now())
            ->get(["id", "client", "tools", "expires"]);
        $tables["filters"] = DB::table("report_filters")
            ->where(["site_id" => $site, "user_id" => $u->id])
            ->orderBy("name")
            ->get();
        $tables["permits"] = DB::table("permits")
            ->whereIn("order_id", $tables["orders"]->pluck("id"))
            ->orderByDesc("id")
            ->get();
        $tables["order_files"] = DB::table("order_files")
            ->whereIn("order_id", $tables["orders"]->pluck("id"))
            ->get([
                "id",
                "user_id",
                "caption",
                "created_at",
                "order_id",
                "original_name",
                DB::raw("lower(path) ~ '[.](jpeg|jpg|png|webp)$' as preview"),
            ]);
        foreach (
            ["order_team", "order_tasks", "order_time", "order_notes"]
            as $related
        ) {
            $tables[$related] = DB::table($related)
                ->whereIn("order_id", $tables["orders"]->pluck("id"))
                ->orderBy("id")
                ->get();
        }
        $tables += Assets::related(
            $site,
            $tables["assets"]->where("id", $equipment)->pluck("id"),
            in_array($u->role, ["Admin", "Manager"]),
            $sites->pluck("id"),
        );
        $tables["users"] = DB::table("users")
            ->join("memberships", "users.id", "=", "user_id")
            ->where("site_id", $site)
            ->get(
                $u->role == "Admin"
                    ? ["id", "name", "email", "role", "active", "edit_version"]
                    : ["id", "name", "role", "active"],
            );
        if (in_array($u->role, ["Admin", "Manager"])) {
            $tables["charges"] = DB::table("charges")
                ->whereIn("order_id", $tables["orders"]->pluck("id"))
                ->orderByDesc("id")
                ->get();
            $tables["costs"] = DB::table("job_costs")
                ->whereIn("id", $tables["orders"]->pluck("id"))
                ->get();
            $tables["assetCost"] = $equipment
                ? DB::table("job_costs")
                    ->where(["site_id" => $site, "asset_id" => $equipment])
                    ->sum("total")
                : 0;
            $tables["projectCosts"] =
                $view !== "projects"
                    ? []
                    : DB::table("job_costs")
                        ->where("site_id", $site)
                        ->whereNotNull("project_id")
                        ->groupBy("project_id")
                        ->selectRaw("project_id,sum(total) total")
                        ->get();
            $tables["planned"] =
                $view !== "plans"
                    ? []
                    : DB::table("orders")
                        ->where("site_id", $site)
                        ->whereNotNull("plan_id")
                        ->where("status", "!=", "Cancelled")
                        ->whereNull("completed_at")
                        ->groupByRaw("plan_id, to_char(due,'YYYY-MM')")
                        ->selectRaw(
                            "plan_id, to_char(due,'YYYY-MM') as month,count(*) filter(where due>=?::date) as n,sum(estimate) filter(where due>=?::date) as hours",
                            array_fill(0, 2, App\Prevention::today()),
                        )
                        ->get();
            $tables["planning"] =
                $view === "planner"
                    ? \App\Planning::overview(
                        $site,
                        $tables["orders"]->pluck("id")->all(),
                    )
                    : null;
            $tables["events"] =
                $view !== "events"
                    ? []
                    : DB::table("events")
                        ->where("site_id", $site)
                        ->latest("id")
                        ->limit(500)
                        ->get();
        }
    }
    if ($u->role == "Admin") {
        $tables["sites"] = $sites;
    }
    if ($view === "reports" && $u->role !== "Requester") {
        $tables["lossHours"] = DB::selectOne(
            "select coalesce(sum(extract(epoch from upper(s)-lower(s)))/3600,0) as hours from (select range_agg(tstzrange(started,least(ended,now()),'[)')) spans from downtime where site_id=? and started<least(ended,now()) group by asset_id) t cross join lateral unnest(spans) s",
            [$site],
        )->hours;
    }
    return Inertia::render("Workspace", [
        "tables" => $tables,
        "inventory" =>
            $u->role === "Requester"
                ? null
                : [
                    "operational" => DB::table("assets")
                        ->where([
                            "site_id" => $site,
                            "status" => "Operational",
                        ])
                        ->count(),
                    "low" => DB::table("parts")
                        ->where("site_id", $site)
                        ->whereRaw(
                            "quantity-coalesce((select sum(units) from reservations where part_id=parts.id),0)<=minimum",
                        )
                        ->count(),
                    "value" => in_array($u->role, ["Admin", "Manager"])
                        ? DB::table("parts")
                            ->where("site_id", $site)
                            ->sum(DB::raw("quantity*price"))
                        : null,
                ],
        "pages" => $pages,
        "summary" => fn() => $u->role === "Requester"
            ? null
            : Workload::summary($site, $u),
        "alerts" => fn() => Workload::alerts($site, $u),
        "site" => $site,
        "sites" => $sites,
        "org" => DB::table("organisation")->value("name"),
        "settings" => DB::table("organisation")->first([
            "timezone",
            "currency",
            "language",
            "mfa_policy",
            "second_signoff",
        ]),
        "user" => $u->only("id", "name", "role"),
        "hidesVisitors" =>
            $u->role === "Admin" && App\Installation::hidesVisitors(),
        "fields" => C::FIELDS,
        "options" => C::OPTIONS,
        "links" => C::LINKS,
        "can" => array_values(C::allowed($u->role)),
        "flash" => session("flash"),
        "photoFor" => session("photo_for"),
        "importColumns" => App\AssetImport::COLUMNS,
        "today" => today(
            DB::table("organisation")->value("timezone"),
        )->toDateString(),
    ]);
});
