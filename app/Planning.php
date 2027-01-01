<?php
namespace App;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;

class Planning
{
    static function roster($site)
    {
        return DB::table("memberships")
            ->join("users", "users.id", "=", "user_id")
            ->where("site_id", $site)
            ->where("active", true)
            ->whereIn("role", ["Engineer", "Manager", "Admin"])
            ->orderBy("name")
            ->get(["id", "name", "role"]);
    }
    static function overview($site, $visible = null)
    {
        $people = self::roster($site);
        $workers = $people->pluck("id");
        return [
            "people" => $people,
            "shifts" => DB::table("shifts")
                ->where("site_id", $site)
                ->whereIn("worker", $workers)
                ->get(),
            "external" => DB::table("worker_bookings")
                ->when(
                    $visible !== null,
                    fn($q) => $q->whereBetween("planned_day", Workload::week()),
                )
                ->when(
                    $visible === null,
                    fn($q) => $q->where("site_id", "!=", $site),
                    fn($q) => $q->whereNotIn("order_id", $visible),
                )
                ->whereIn("worker", $workers)
                ->get(["worker", "planned_day", "start_minute", "duration"]),
        ];
    }
    static function window($site, $worker, $day)
    {
        $weekday = CarbonImmutable::parse($day)->dayOfWeekIso;
        $shift = DB::table("shifts")
            ->where(["site_id" => $site, "worker" => $worker])
            ->whereIn("slot", [$day, "w" . $weekday])
            ->orderByRaw("case when slot=? then 0 else 1 end", [$day])
            ->first();
        return $shift
            ? [$shift->start_minute, $shift->end_minute]
            : ($weekday > 5
                ? [0, 0]
                : [480, 960]);
    }
    static function checkShift($site, $worker, $date, $start, $end)
    {
        [$from, $to] = self::window($site, $worker, $date);
        Catalog::check(
            $start >= $from && $end <= $to,
            "This booking falls outside a team member’s shift on " .
                $date .
                ".",
        );
    }
    static function shifts($site, $input)
    {
        $worker = $input["worker"];
        $key = ["site_id" => $site, "worker" => $worker];
        Catalog::check(
            self::roster($site)->contains("id", $worker),
            "Choose an active site member.",
        );
        $days = [];
        if ($input["mode"] === "week") {
            foreach ($input["week"] as $i => $range) {
                $days["w" . ($i + 1)] = $range;
            }
        } else {
            $from = CarbonImmutable::parse($input["from"]);
            $to = CarbonImmutable::parse($input["to"]);
            Catalog::check(
                $from->diffInDays($to) <= 365,
                "Select no more than 366 days.",
            );
            for ($day = $from; $day <= $to; $day = $day->addDay()) {
                $days[$day->toDateString()] = $input;
            }
        }
        foreach ($days as $slot => $range) {
            $where = $key + ["slot" => $slot];
            if ($input["mode"] === "reset") {
                DB::table("shifts")->where($where)->delete();
                continue;
            }
            $off =
                in_array($input["reason"] ?? "", [
                    "Leave",
                    "Training",
                    "Unavailable",
                ]) ||
                (($range["off"] ?? false) && $input["mode"] === "week");
            $start = $off ? 0 : $range["start"];
            $end = $off ? 0 : $range["end"];
            Catalog::check(
                $off || $end > $start,
                "Shift end must be later than shift start.",
            );
            DB::table("shifts")->updateOrInsert($where, [
                "start_minute" => $start,
                "end_minute" => $end,
                "reason" =>
                    $input["mode"] === "week"
                        ? ($off
                            ? "Rest day"
                            : "Shift")
                        : $input["reason"],
            ]);
        }
        $booked = DB::table("worker_bookings")->where($key);
        if ($input["mode"] !== "week") {
            $booked->whereBetween("planned_day", [
                $input["from"],
                $input["to"],
            ]);
        }
        foreach ($booked->get() as $b) {
            self::checkShift(
                $site,
                $worker,
                $b->planned_day,
                $b->start_minute,
                $b->start_minute + $b->duration,
            );
        }
        Catalog::log(
            $site,
            "shifts",
            $worker,
            $input["mode"] === "week"
                ? "Weekly pattern updated"
                : $input["mode"] . " " . $input["from"] . " – " . $input["to"],
        );
    }
    static function book($site, $data)
    {
        $q = DB::table("orders")
            ->where("site_id", $site)
            ->where("id", $data["order"]);
        $job = $q->lockForUpdate()->first();
        abort_unless($job, 404);
        Catalog::check(
            !$job->completed_at &&
                $job->status !== "Cancelled" &&
                $job->booking_version == $data["version"],
            "The order changed. Refresh before scheduling.",
        );
        Execution::safeToPause($job->id);
        $changes = [
            "booking_version" => $job->booking_version + 1,
            "planned_day" => null,
            "start_minute" => null,
            "duration" => null,
        ];
        $message = "Unscheduled";
        if ($data["mode"] === "book") {
            $lead = (int) $data["worker"];
            $date = $data["day"];
            $start = $data["start"];
            $end = $start + $data["minutes"];
            $team = DB::table("order_team")
                ->where("order_id", $job->id)
                ->pluck("user_id")
                ->push($lead)
                ->unique();
            $eligible = self::roster($site)->pluck("id");
            foreach ($team as $worker) {
                Catalog::check(
                    $eligible->contains($worker),
                    "All team members must be active at this site.",
                );
                self::checkShift($site, $worker, $date, $start, $end);
            }
            $busy = DB::table("worker_bookings")
                ->whereIn("worker", $team)
                ->where("order_id", "!=", $job->id)
                ->where("planned_day", $date)
                ->where("start_minute", "<", $end)
                ->whereRaw("start_minute+duration>?", [$start])
                ->exists();
            Catalog::check(
                !$busy,
                "A team member is already booked at this time. Choose another slot.",
            );
            $changes["planned_day"] = $date;
            $changes["start_minute"] = $start;
            $changes["duration"] = $data["minutes"];
            $changes["assignee"] = $lead;
            DB::table("order_team")
                ->where(["order_id" => $job->id, "user_id" => $lead])
                ->delete();
            $message = sprintf(
                "Scheduled %s %02d:%02d local · %d min · lead #%d",
                $date,
                intdiv($start, 60),
                $start % 60,
                $data["minutes"],
                $lead,
            );
        }
        $q->update($changes);
        Catalog::log($site, "orders", $job->id, $message);
    }
}
