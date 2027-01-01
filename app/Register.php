<?php
namespace App;
use Illuminate\Support\Facades\DB;
final class Register
{
    static function filter($q, $table, $site, $term)
    {
        if ($term === "") {
            return $q;
        }
        if (
            $table === "assets" &&
            preg_match('/^AST-0*(\d{1,16})$/i', $term, $m)
        ) {
            return $q->where("id", (int) $m[1]);
        }
        $like = "%" . mb_substr($term, 0, 100) . "%";
        return $q->where(function ($q) use ($table, $site, $term, $like) {
            $q->where("name", "ilike", $like);
            if (ctype_digit($term)) {
                $q->orWhere("id", (int) $term);
            }
            if ($table === "assets") {
                foreach (
                    ["serial", "category", "model", "manufacturer", "status"]
                    as $key
                ) {
                    $q->orWhere($key, "ilike", $like);
                }
                $q->orWhereIn(
                    "location_id",
                    DB::table("locations")
                        ->where("site_id", $site)
                        ->where("name", "ilike", $like)
                        ->select("id"),
                );
            } else {
                $q->orWhere("sku", "ilike", $like)->orWhere(
                    "bin",
                    "ilike",
                    $like,
                );
            }
        });
    }
    static function lookup($site, $type)
    {
        abort_unless(accessSites()->contains("id", $site), 403);
        abort_if(
            $type === "parts" && auth()->user()->role === "Requester",
            403,
        );
        $q = self::filter(
            DB::table($type)->where("site_id", $site),
            $type,
            $site,
            trim((string) request()->string("q")),
        );
        $q->orderByRaw("lower(name)=lower(?) desc", [
            trim((string) request()->string("q")),
        ]);
        $q->select("id", "name");
        if ($type === "parts") {
            $q->selectRaw(
                "sku,quantity,minimum,coalesce((select sum(units) from reservations where part_id=parts.id),0)::int as reserved",
            );
        }
        return $q
            ->orderBy("name")
            ->orderBy("id")
            ->limit(40)
            ->get()
            ->each(function ($row) use ($type) {
                if ($type === "parts") {
                    $row->available = $row->quantity - $row->reserved;
                }
            });
    }
    static function snapshot($q)
    {
        return (clone $q)
            ->selectRaw(
                "md5(string_agg(id::text||':'||edit_version::text,',' order by id)) as stamp",
            )
            ->first()->stamp;
    }
    // Filters shared by the register, its totals and its CSV export.
    static function scope($q, $t, $site, $search = true)
    {
        $term = $search
            ? mb_substr(
                trim((string) request()->string("registerSearch")),
                0,
                100,
            )
            : "";
        if (in_array($t, ["assets", "parts"])) {
            self::filter($q, $t, $site, $term);
            if ($t === "assets") {
                if (request()->filled("category")) {
                    $q->where("category", request("category"));
                }
                if (request()->boolean("warranty")) {
                    $q->where(
                        "warranty_until",
                        "<=",
                        Prevention::localDay()->addDays(30),
                    );
                }
                if (request()->filled("state")) {
                    $q->where("status", request("state"));
                }
            } elseif (request("state") === "Low stock") {
                $q->whereRaw(
                    "quantity-coalesce((select sum(units) from reservations where part_id=parts.id),0)<=minimum",
                );
            }
        } else {
            if ($term !== "") {
                $parts = $t === "movements";
                $q->where(function ($q) use ($term, $parts, $site, $t) {
                    $q->where(
                        $parts ? "notes" : "name",
                        "ilike",
                        "%" . $term . "%",
                    )->orWhereIn(
                        $parts ? "part_id" : "asset_id",
                        DB::table($parts ? "parts" : "assets")
                            ->where("site_id", $site)
                            ->where("name", "ilike", "%" . $term . "%")
                            ->select("id"),
                    );
                    if ($t === "inspections") {
                        $q->orWhere("status", "ilike", "%" . $term . "%");
                    }
                    if (ctype_digit($term)) {
                        $q->orWhere("id", (int) $term);
                    }
                });
            }
            if ($t === "downtime") {
                $d = request()->validate([
                    "since" => "nullable|date_format:Y-m-d",
                    "through" => "nullable|date_format:Y-m-d",
                    "lossAsset" => "nullable|integer",
                    "classification" => "nullable|string",
                    "cause" => "nullable|string",
                ]);
                foreach (["classification", "cause", "lossAsset"] as $k) {
                    if (!empty($d[$k])) {
                        $q->where($k === "lossAsset" ? "asset_id" : $k, $d[$k]);
                    }
                }
                if (!empty($d["since"])) {
                    $q->whereRaw(
                        "least(ended,now())>" . Prevention::midnight("?::date"),
                        [$d["since"]],
                    );
                }
                if (!empty($d["through"])) {
                    $q->whereRaw(
                        "started<" . Prevention::midnight("?::date+1"),
                        [$d["through"]],
                    );
                }
            }
        }
        return $q;
    }
    static function loss($q)
    {
        $rows = DB::query()
            ->fromSub(
                (clone $q)->selectRaw(
                    "asset_id,greatest(started," .
                        Prevention::midnight("?::date") .
                        ") as lo,least(ended,now()," .
                        Prevention::midnight("?::date+1") .
                        ") as hi",
                    [request("since") ?: null, request("through") ?: null],
                ),
                "clipped",
            )
            ->whereColumn("lo", "<", "hi")
            ->groupBy("asset_id")
            ->selectRaw(
                "asset_id,count(*) n,sum(extract(epoch from hi-lo)) raw,range_agg(tstzrange(lo,hi,'[)')) spans",
            );
        $merged = DB::query()
            ->fromSub($rows, "g")
            ->selectRaw(
                "asset_id as id,n,raw,(select count(*) from unnest(spans)) stops,(select sum(extract(epoch from upper(s)-lower(s))) from unnest(spans) s) seconds",
            );
        $top = DB::query()
            ->fromSub($merged, "m")
            ->selectRaw(
                "id,(select name from assets where assets.id=m.id) name,stops,seconds/3600 as hours,sum(seconds) over()/3600 total,sum(raw-seconds) over()/3600 overlap,sum(n) over() events,count(*) over() affected",
            )
            ->orderByDesc("seconds")
            ->limit(5)
            ->get();
        $first = $top->first();
        return [
            "ranked" => $top,
            "count" => (int) ($first->events ?? 0),
            "affected" => (int) ($first->affected ?? 0),
            "hours" => (float) ($first->total ?? 0),
            "overlap" => (float) ($first->overlap ?? 0),
        ];
    }
    static function page($q, $t, $site, $view, $equipment, &$pages)
    {
        $count = (clone $q)->count();
        if ($count <= 100) {
            return $q->orderByDesc("id")->get();
        }
        $pages["large"][$t] = true;
        if ($view !== $t && !($equipment && $t === "assets")) {
            return $q->orderByDesc("id")->limit(30)->get();
        }
        if ($equipment && $t === "assets") {
            return $q
                ->where(
                    fn($q) => $q
                        ->where("id", $equipment)
                        ->orWhere("parent_id", $equipment),
                )
                ->get();
        }
        if ($t === "assets") {
            $pages["categories"] = (clone $q)
                ->whereNotNull("category")
                ->distinct()
                ->orderBy("category")
                ->pluck("category");
            $pages["expiring"] = (clone $q)
                ->where(
                    "warranty_until",
                    "<=",
                    Prevention::localDay()->addDays(30),
                )
                ->count();
        }
        self::scope($q, $t, $site);
        if ($t === "assets") {
            $pages["snapshot"] = self::snapshot($q);
            if (request()->boolean("tree")) {
                $expanded = array_map(
                    "intval",
                    array_slice(
                        explode(",", (string) request()->string("expand")),
                        0,
                        500,
                    ),
                );
                $walk = DB::query()->fromRaw(
                    "(with recursive tree(id,path) as (
            select id,array[-id] from assets where site_id=? and parent_id is null
            union all select a.id,path||(-a.id) from assets a join tree on a.parent_id=tree.id
            where a.site_id=? and (?::int=1 or tree.id=any(?::bigint[])))
            select id as node,path from tree) as hierarchy",
                    [
                        $site,
                        $site,
                        (int) request()->boolean("allBranches"),
                        "{" . implode(",", $expanded) . "}",
                    ],
                );
                $q->joinSub($walk, "h", "h.node", "=", "assets.id")
                    ->select("assets.*")
                    ->selectRaw(
                        "cardinality(h.path)-1 as depth, exists(select from assets child where child.parent_id=assets.id) as branch",
                    )
                    ->orderBy("h.path");
            }
        }
        $page = $q
            ->orderByDesc("id")
            ->paginate(
                100,
                ["*"],
                "register",
                max(1, request()->integer("register")),
            );
        $pages[$t] = [
            "number" => $page->currentPage(),
            "last" => $page->lastPage(),
            "count" => $page->total(),
        ];
        return $page->getCollection();
    }
    static function references(&$tables, $pages, $site, $view, $requester)
    {
        foreach (
            ["assets" => "asset_id", "parts" => "part_id"]
            as $type => $field
        ) {
            if (
                empty($pages["large"][$type]) ||
                $type === $view ||
                ($requester && $type === "parts")
            ) {
                continue;
            }
            $ids = collect();
            if ($type === "assets" && request()->integer("lossAsset")) {
                $ids->push(request()->integer("lossAsset"));
            }
            foreach ($tables as $rows) {
                if ($rows instanceof \Illuminate\Support\Collection) {
                    $ids = $ids->concat($rows->pluck($field)->filter());
                }
            }
            $q = DB::table($type)
                ->where("site_id", $site)
                ->whereIn(
                    "id",
                    $ids->unique()->diff($tables[$type]->pluck("id")),
                );
            $items = $q->get(
                $type === "parts"
                    ? ["id", "name", "sku", "minimum", "quantity"]
                    : ["id", "name"],
            );
            $tables[$type] = $tables[$type]->concat($items);
        }
    }
}
