<?php
namespace App;
use Illuminate\Support\Facades\DB;

final class Workload
{
    const RANK = "case priority when 'Emergency' then 0 when 'High' then 1 when 'Normal' then 2 else 3 end";

    static function orders($site, $user)
    {
        abort_if($user->role === "Requester", 403);
        $q = DB::table("orders")->where("site_id", $site);
        return $user->role === "Engineer"
            ? Execution::assigned($q, $user->id)
            : $q;
    }

    static function requests($site, $user)
    {
        return DB::table("requests")
            ->where("site_id", $site)
            ->when(
                $user->role === "Requester",
                fn($q) => $q->where("reporter", $user->id),
            );
    }

    static function active($q)
    {
        return $q
            ->whereNull("completed_at")
            ->where("status", "!=", "Cancelled");
    }

    static function disabledAssignments($q)
    {
        $inactive = DB::table("users")->where("active", false)->select("id");
        return $q->where(
            fn($jobs) => $jobs
                ->whereIn("assignee", $inactive)
                ->orWhereIn(
                    "id",
                    DB::table("order_team")
                        ->select("order_id")
                        ->whereIn("user_id", $inactive),
                ),
        );
    }

    static function filtered($q, $t, $user)
    {
        $order = $t === "orders";
        $view = request("view");
        $asset = request()->integer("equipment");
        if ($asset) {
            $q->where("asset_id", $asset);
        }
        if ($order && request()->integer("job")) {
            return $q->where("id", request()->integer("job"));
        }
        if (
            $order &&
            (request()->boolean("pick") ||
                in_array($view, ["mine", "planner", "board", "assigned"]))
        ) {
            self::active($q);
            if (
                in_array($view, ["mine", "assigned"]) &&
                $user->role !== "Engineer"
            ) {
                Execution::assigned($q, $user->id);
            }
        }
        if ($order && ($view === "dashboard" || !$view) && !$asset) {
            return $q
                ->orderByRaw(
                    "case when completed_at is null and status!='Cancelled' then 0 else 1 end",
                )
                ->orderBy("due")
                ->orderBy("id");
        }
        if (
            ($order && $view !== "requests") ||
            (!$order && $view === "requests")
        ) {
            $filter =
                $order && request()->boolean("pick")
                    ? ""
                    : request()->string("state")->limit(40)->toString();
            if ($order && $filter === "Reassign") {
                self::disabledAssignments(self::active($q));
            } elseif (!$order && $filter === "Updates") {
                $q->where(["unread" => true, "reporter" => $user->id]);
            } elseif ($order && in_array($filter, ["Active", "Overdue"])) {
                self::active($q);
                if ($filter === "Overdue") {
                    $q->where(
                        "due",
                        "<",
                        Prevention::localDay()->toDateString(),
                    );
                }
            } elseif (!$order && $filter === "Emergency") {
                $q->where(["status" => "Submitted", "priority" => "Emergency"]);
            } elseif ($filter !== "") {
                $q->where("status", $filter);
            }
            $term = trim(
                mb_substr((string) request()->string("search"), 0, 150),
            );
            if ($term !== "") {
                $like = "%" . addcslashes($term, "\\%_") . "%";
                // Keep the text expression identical to the GIN index. The
                // subquery retains both the site and assignment restrictions.
                $expression = "name || ' ' || coalesce(notes,'')";
                if ($order) {
                    $expression .=
                        " || ' ' || coalesce(resolution,'') || ' ' || coalesce(failure_mode,'') || ' ' || coalesce(root_cause,'')";
                }
                $matches = (clone $q)
                    ->select("id")
                    ->whereRaw("($expression) ilike ?", [$like]);
                $q->where(function ($f) use ($order, $term, $like, $matches) {
                    $f->whereIn("id", $matches);
                    if (
                        preg_match('/^(?:WO-|SR-)?0*(\d{1,15})$/i', $term, $m)
                    ) {
                        $f->orWhere("id", (int) $m[1]);
                    }
                    $columns = $order
                        ? ["priority", "status", "kind", "due"]
                        : ["priority", "status"];
                    foreach ($columns as $col) {
                        $f->orWhereRaw("$col::text ilike ?", [$like]);
                    }
                    $f->orWhereIn(
                        "asset_id",
                        DB::table("assets")
                            ->select("id")
                            ->where("name", "ilike", $like),
                    );
                    if ($order) {
                        $f->orWhereIn(
                            "assignee",
                            DB::table("users")
                                ->select("id")
                                ->where("name", "ilike", $like),
                        );
                    }
                });
            }
        }
        return $q;
    }

    /** Apply the column and direction chosen in the work order register. */
    static function sort($q)
    {
        $by = request("sort");
        $expression = match ($by) {
            "priority" => self::RANK,
            "assignee"
                => "(select lower(name) from users where id=orders.assignee)",
            "asset_id"
                => "(select lower(name) from assets where id=orders.asset_id)",
            "id", "name", "status", "due" => "orders.$by",
            default => null,
        };
        $direction = request("dir") === "asc" ? "asc" : "desc";
        return $expression
            ? $q->orderByRaw("$expression $direction nulls last")
            : $q;
    }

    /**
     * Read a large ordered result in batches from one database snapshot, so
     * memory stays flat and every page keeps the requested order.
     */
    static function stream($q, int $size = 2000): \Generator
    {
        DB::beginTransaction();
        try {
            DB::statement(
                "declare export_rows no scroll cursor for " . $q->toSql(),
                $q->getBindings(),
            );
            do {
                $rows = DB::select("fetch $size from export_rows");
                yield from $rows;
            } while (count($rows) === $size);
        } finally {
            DB::rollBack();
        }
    }

    /** Work finished between two local calendar days, up to this moment. */
    static function completedBetween($q, string $from, string $to)
    {
        return $q->whereRaw(
            "completed_at >= " .
                Prevention::midnight("?::date") .
                " and completed_at < least(now()," .
                Prevention::midnight("?::date+1") .
                ")",
            [$from, $to],
        );
    }

    static function week()
    {
        $day =
            request()->validate([
                "week" =>
                    "nullable|date_format:Y-m-d|after:1999-12-31|before:2100-01-01",
            ])["week"] ?? Prevention::localDay();
        $start = \Carbon\CarbonImmutable::parse($day)->startOfWeek(1);
        return [$start->toDateString(), $start->addDays(6)->toDateString()];
    }
    static function page($q, $t, $user, &$pages)
    {
        $q = self::filtered($q, $t, $user);
        $rank = self::RANK;
        if ($t === "orders" && request("view") === "certificates") {
            $q->orderByRaw(
                "exists(select from permits where order_id=orders.id and status='Pending') desc",
            );
        }
        $week = null;
        if (
            $t === "orders" &&
            !request()->integer("job") &&
            in_array(request("view"), ["planner", "mine", "board"])
        ) {
            if (request("view") === "planner") {
                $week = (clone $q)
                    ->whereBetween("planned_day", self::week())
                    ->orderBy("start_minute")
                    ->get();
                if (in_array($user->role, ["Manager", "Admin"])) {
                    $q->whereNull("planned_day");
                } else {
                    $q->whereNull("planned_day")->whereBetween(
                        "due",
                        self::week(),
                    );
                }
            }
            if (request("view") === "board") {
                $q->orderByRaw("case when planned_day=? then 0 else 1 end", [
                    Prevention::localDay()->toDateString(),
                ]);
            }
            $q->orderByRaw($rank)->orderBy("due")->orderBy("id");
        }
        if ($t === "orders" && request("view") === "orders") {
            self::sort($q);
        }
        $page = $q
            ->orderByDesc("id")
            ->paginate(
                40,
                ["*"],
                "batch",
                ($t === "requests") === (request("view") === "requests")
                    ? min(10000000, max(1, request()->integer("batch")))
                    : 1,
            );
        $pages[$t] = [
            "number" => $page->currentPage(),
            "last" => $page->lastPage(),
            "count" => $page->total(),
        ];
        if ($week !== null) {
            $pages[$t]["booked"] = $week->count();
            return $week->concat($page->getCollection())->values();
        }
        return $page->getCollection();
    }

    static function alerts($site, $user)
    {
        if ($user->role === "Requester") {
            return [
                "version" => WebVersion::build(),
                "updates" => self::requests($site, $user)
                    ->where("unread", true)
                    ->count(),
            ];
        }
        $q = self::active(self::orders($site, $user));
        $requests = self::requests($site, $user)->where("status", "Submitted");

        $manager = in_array($user->role, ["Admin", "Manager"]);
        return [
            "review" => !$manager
                ? 0
                : DB::table("plans")
                    ->where(["site_id" => $site, "review_required" => true])
                    ->count(),
            "approvals" => $manager
                ? DB::table("permits")
                    ->where("status", "Pending")
                    ->whereIn("order_id", (clone $q)->select("id"))
                    ->count()
                : 0,
            "closure" => $manager
                ? DB::table("orders")
                    ->where(["site_id" => $site, "status" => "Completed"])
                    ->count()
                : 0,
            "buy" => $manager
                ? DB::table("purchases")
                    ->where(["site_id" => $site, "status" => "Requested"])
                    ->where("requested_by", "!=", $user->id)
                    ->count()
                : 0,
            // Independent sign-off is on, but only one person here can close.
            "closers" =>
                $manager &&
                DB::table("organisation")->value("second_signoff") &&
                Identity::singleCloserSites()->has($site),
            "reassign" => $manager
                ? self::disabledAssignments(clone $q)->count()
                : 0,
            "updates" => DB::table("requests")
                ->where([
                    "site_id" => $site,
                    "reporter" => $user->id,
                    "unread" => true,
                ])
                ->count(),
            "version" => WebVersion::build(),
            "suspended" => Execution::assigned(clone $q, $user->id)
                ->whereIn(
                    "id",
                    DB::table("permits")
                        ->select("order_id")
                        ->where("status", "Suspended"),
                )
                ->count(),
            "submitted" => (clone $requests)->count(),
            "emergency" => $requests->where("priority", "Emergency")->count(),
            "assigned" => Execution::assigned(clone $q, $user->id)->count(),
            "overdue" => $q
                ->where("due", "<", Prevention::localDay()->toDateString())
                ->count(),
        ];
    }

    static function summary($site, $user)
    {
        $q = self::orders($site, $user)->where("status", "!=", "Cancelled");
        $result = (clone $q)
            ->selectRaw(
                "count(*) filter(where completed_at is null) as active,
            count(*) filter(where completed_at is null and due<?::date) as late,
            count(completed_at) as finished,coalesce(sum(hours) filter(where completed_at is not null),0) as hours,
            count(*) filter(where plan_id is not null and due<=?::date) as ppm,
            count(*) filter(where plan_id is not null and due<=?::date and (completed_at at time zone (select timezone from organisation limit 1))::date<=due) as timely",
                array_fill(0, 3, Prevention::localDay()->toDateString()),
            )
            ->first();
        $result->states = self::active(clone $q)
            ->groupBy("status")
            ->selectRaw("status,count(*) as n")
            ->pluck("n", "status");
        foreach (["created_at", "completed_at"] as $column) {
            $day = "($column at time zone " . Prevention::ZONE . ")::date";
            $result->$column = (clone $q)
                ->whereRaw(
                    "$column >= " . Prevention::midnight("?::date - 13"),
                    [Prevention::today()],
                )
                ->selectRaw("$day as day,count(*) as n")
                ->groupBy("day")
                ->pluck("n", "day");
        }
        if ($user->role !== "Engineer") {
            $result->cost = DB::table("job_costs")
                ->whereIn(
                    "id",
                    (clone $q)->select("id")->whereNotNull("completed_at"),
                )
                ->sum("total");
        }
        return $result;
    }

    // Merge overlapping stops per asset before summing equipment-hours.
    static function outages($site, $from, $to, $asset)
    {
        $sql = <<<'SQL'
        WITH bounds AS (
            SELECT ?::date::timestamp AT TIME ZONE zone AS first_day,
                   least(now(),(?::date+1)::timestamp AT TIME ZONE zone) AS last_day,
                   ?::bigint AS site, ?::bigint AS equipment, zone
            FROM (SELECT timezone AS zone FROM organisation LIMIT 1) o
        ), service AS (
            SELECT id, greatest(commissioned::timestamp AT TIME ZONE zone,first_day) AS lo, least(retired::timestamp AT TIME ZONE zone,last_day) AS hi
            FROM assets CROSS JOIN bounds WHERE site_id=site AND (equipment IS NULL OR id=equipment)
        ), spans AS (
            SELECT asset_id, classification, tstzrange(greatest(started,lo),least(ended,hi),'[)') AS span
            FROM downtime JOIN service ON asset_id=service.id
            WHERE site_id=? AND greatest(started,lo)<least(ended,hi)
        ), periods AS (
            SELECT asset_id,range_agg(span) AS loss,range_agg(span) FILTER(WHERE classification='Unplanned') AS failures
            FROM spans GROUP BY asset_id
        ), totals AS (
            SELECT asset_id AS id,(SELECT sum(extract(epoch from upper(s)-lower(s)))/3600 FROM unnest(loss) s) AS hours,
                   (SELECT count(*) FROM unnest(failures)) AS stops FROM periods
        )
        SELECT (SELECT coalesce(sum(extract(epoch from hi-lo))/3600,0) FROM service WHERE hi>lo) AS required,
               coalesce(sum(hours),0) AS hours,coalesce(sum(stops),0) AS failures,
               (SELECT json_agg(r) FROM (SELECT id,hours FROM totals ORDER BY hours DESC,id LIMIT 5) r) AS ranked
        FROM totals
        SQL;
        $r = DB::selectOne($sql, [$from, $to, $site, $asset, $site]);
        $r->ranked = json_decode($r->ranked ?? "[]");
        return $r;
    }

    static function period($site, $user, $from, $to, $asset)
    {
        $q = self::orders($site, $user)
            ->where("status", "!=", "Cancelled")
            ->when($asset, fn($q) => $q->where("asset_id", $asset));
        $done = self::completedBetween(clone $q, $from, $to);
        $stats = (clone $done)
            ->selectRaw(
                "count(*) as n,coalesce(sum(hours),0) as hours,
            sum(hours) filter(where kind='Preventative') as pm,avg(hours) filter(where kind='Reactive') as reactive_labour",
            )
            ->first();
        $ppm = (clone $q)
            ->whereNotNull("plan_id")
            ->whereBetween("due", [$from, $to])
            ->selectRaw(
                "count(*) n,count(*) filter(where (completed_at at time zone (select timezone from organisation limit 1))::date<=due) as good",
            )
            ->first();
        $scheduled = (clone $q)
            ->whereBetween("planned_day", [$from, $to])
            ->selectRaw(
                "count(*) n,count(*) filter(where (completed_at at time zone (select timezone from organisation limit 1))::date=planned_day) as good",
            )
            ->first();
        $open = self::active(clone $q)
            ->selectRaw("count(*) n,coalesce(sum(estimate),0) as hours")
            ->first();
        $months = (clone $done)
            ->selectRaw(
                "to_char(completed_at at time zone " .
                    Prevention::ZONE .
                    ",'YYYY-MM') as month,count(*) as n",
            )
            ->groupBy("month")
            ->orderBy("month")
            ->get()
            ->map(fn($m) => [$m->month, $m->n]);
        $cost =
            $user->role === "Engineer"
                ? null
                : DB::table("job_costs")
                    ->whereIn("id", (clone $done)->select("id"))
                    ->sum("total");
        $list = (clone $done)
            ->orderByDesc("id")
            ->paginate(40, ["id", "name", "completed_at", "hours"], "batch");
        $outage = self::outages($site, $from, $to, $asset);
        return compact(
            "outage",
            "stats",
            "ppm",
            "scheduled",
            "open",
            "months",
            "cost",
            "list",
        );
    }
}
