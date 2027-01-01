<?php
namespace App;
use Illuminate\Support\Facades\DB;

final class Corrections
{
    // All changes run in the caller's transaction under a row lock.
    static function cancel($job, $actor, $reason)
    {
        Catalog::check(
            in_array($job->status, ["Open", "In progress", "On hold"]),
            "Only unfinished jobs can be cancelled.",
        );
        Execution::stopAll($job->id);
        DB::table("reservations")->where("job_id", $job->id)->delete();
        DB::table("permits")
            ->where("order_id", $job->id)
            ->whereIn("status", ["Issued", "Pending"])
            ->update(["status" => "Suspended"]);
        DB::table("orders")
            ->where("id", $job->id)
            ->update(self::cancelled($actor, $reason));
        if ($job->request_id) {
            DB::table("requests")
                ->where(["site_id" => $job->site_id, "id" => $job->request_id])
                ->update(self::decision("Cancelled", $actor, $reason));
            Catalog::log(
                $job->site_id,
                "requests",
                $job->request_id,
                "Linked work cancelled",
            );
        }
        Catalog::log($job->site_id, "orders", $job->id, "Cancelled");
    }

    private static function cancelled($actor, $reason)
    {
        return [
            "status" => "Cancelled",
            "cancelled_at" => now(),
            "cancelled_by" => $actor,
            "cancellation_reason" => $reason,
            "planned_day" => null,
            "start_minute" => null,
            "duration" => null,
            "booking_version" => DB::raw("booking_version+1"),
        ];
    }

    // Recheck after acquiring order locks. A concurrent stock issue or
    // new note may have committed while the preview query waited.
    static function batch($plan, $ids, $actor, $reason)
    {
        $eligible = self::unused($plan)->whereIn("id", $ids);
        Catalog::check(
            $eligible->count() === count($ids),
            "Work was recorded. Review the preview again.",
        );
        DB::table("orders")
            ->whereIn("id", $ids)
            ->update(self::cancelled($actor, $reason));
        DB::table("events")->insert(
            array_map(
                fn($id) => [
                    "site_id" => $plan->site_id,
                    "entity" => "orders",
                    "record" => $id,
                    "action" => "Cancelled",
                    "actor" => $actor,
                ],
                $ids,
            ),
        );
    }

    static function decision($status, $actor, $reason)
    {
        return [
            "status" => $status,
            "decided_at" => now(),
            "decided_by" => $actor,
            "decision_reason" => $reason,
        ];
    }

    static function unused($plan)
    {
        $q = DB::table("orders")
            ->where([
                "plan_id" => $plan->id,
                "site_id" => $plan->site_id,
                "status" => "Open",
            ])
            ->whereNull("started_at")
            ->whereNull("completed_at")
            ->whereNull("planned_day")
            ->whereNull("request_id");
        foreach (
            [
                "charges",
                "order_time",
                "order_files",
                "order_notes",
                "permits",
                "movements",
                "reservations",
            ]
            as $t
        ) {
            $key = in_array($t, ["movements", "reservations"])
                ? "job_id"
                : "order_id";
            $q->whereNotExists(
                DB::table($t)
                    ->selectRaw("1")
                    ->whereColumn("$t.$key", "orders.id"),
            );
        }
        return $q->whereNotExists(
            DB::table("order_tasks")
                ->selectRaw("1")
                ->whereColumn("order_tasks.order_id", "orders.id")
                ->whereNotNull("done_at"),
        );
    }
}
