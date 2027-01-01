<?php
namespace App;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class Prevention
{
    static function localDay()
    {
        // Date-only values are compared on a common calendar without offset conversion.
        return Carbon::parse(
            now(DB::table("organisation")->value("timezone"))->toDateString(),
        );
    }
    /** SQL for the organisation's time zone. */
    const ZONE = "(select timezone from organisation limit 1)";
    /** SQL for the instant a calendar day starts in the organisation's time zone. */
    static function midnight(string $day): string
    {
        return "(($day)::timestamp at time zone " . self::ZONE . ")";
    }
    /** Validation rule value for a date compared with the local day. */
    static function today(): string
    {
        return self::localDay()->toDateString();
    }
    static function create($plan, $due, $source)
    {
        $procedure = $plan->procedure_id
            ? DB::table("procedures")
                ->where("site_id", $plan->site_id)
                ->find($plan->procedure_id)
            : null;
        $notes = trim(
            implode("\n", array_filter([$plan->notes, $procedure?->notes])),
        );
        $id = DB::table("orders")->insertGetId(
            $source + [
                "site_id" => $plan->site_id,
                "name" => $plan->name,
                "asset_id" => $plan->asset_id,
                "assignee" =>
                    $plan->assignee &&
                    Catalog::eligible($plan->site_id, $plan->assignee)
                        ? $plan->assignee
                        : null,
                "priority" => "Normal",
                "kind" => "Preventative",
                "due" => $due,
                "notes" => $notes,
                "estimate" => $procedure?->estimate,
                "procedure_revision" => $procedure?->revision,
            ],
        );
        if ($procedure) {
            foreach (preg_split("/\R/u", $procedure->steps) as $step) {
                if (trim($step) !== "") {
                    DB::table("order_tasks")->insert([
                        "order_id" => $id,
                        "name" => trim($step),
                    ]);
                }
            }
        }
        Catalog::log(
            $plan->site_id,
            "orders",
            $id,
            isset($source["plan_id"])
                ? "Generated from PPM " . $plan->id
                : "Meter trigger " . $plan->id,
        );
        return $id;
    }
    static function advance($plan, $from)
    {
        $date = Carbon::parse($from)->startOfDay();
        if ($plan->interval_unit === "Months") {
            $next = $date->copy()->addMonthsNoOverflow($plan->frequency);
            $anchor =
                $plan->cadence === "Floating"
                    ? $date->day
                    : $plan->anchor_day ?? $date->day;
            return $next->day(min($anchor, $next->daysInMonth));
        }
        return $date->addDays($plan->frequency);
    }
    static function finish($id)
    {
        $plan = DB::table("plans")->lockForUpdate()->find($id);
        if ($plan->cadence === "Floating") {
            DB::table("plans")
                ->where("id", $id)
                ->update([
                    "due" => self::advance(
                        $plan,
                        self::localDay(),
                    )->toDateString(),
                ]);
        }
    }
    // Refuse an excessive batch before creating even the first job.
    static function excessive($plan)
    {
        if ($plan->cadence === "Floating") {
            return false;
        }
        $due = Carbon::parse($plan->due)->startOfDay();
        $through = self::localDay()->addDays($plan->lead_days);
        for ($i = 0; $i < 31 && $due <= $through; $i++) {
            $due = self::advance($plan, $due);
        }
        return $due <= $through;
    }

    static function generate($site = null)
    {
        return DB::transaction(function () use ($site) {
            $count = 0;
            $plans = DB::table("plans")
                ->where("status", "Active")
                ->when($site, fn($q) => $q->where("site_id", $site))
                ->whereRaw("due <= ?::date + lead_days", [
                    self::localDay()->toDateString(),
                ])
                ->orderBy("id")
                ->lockForUpdate()
                ->get();
            foreach ($plans as $plan) {
                if (self::excessive($plan)) {
                    DB::table("plans")
                        ->where("id", $plan->id)
                        ->update([
                            "status" => "Paused",
                            "review_required" => true,
                        ]);
                    Catalog::log(
                        $plan->site_id,
                        "plans",
                        $plan->id,
                        "Paused for review · more than 31 occurrences",
                    );
                    continue;
                }
                $floating = $plan->cadence === "Floating";
                $orders = DB::table("orders")->where("plan_id", $plan->id);
                if (
                    $floating &&
                    (clone $orders)
                        ->whereNull("completed_at")
                        ->where("status", "!=", "Cancelled")
                        ->exists()
                ) {
                    continue;
                }
                $due = Carbon::parse($plan->due);
                $plan->anchor_day ??= $due->day;
                $through = self::localDay()->addDays($plan->lead_days);
                for ($i = 0; $i < 31 && $due <= $through; $i++) {
                    if (
                        !(clone $orders)
                            ->where("due", $due->toDateString())
                            ->exists()
                    ) {
                        self::create($plan, $due->toDateString(), [
                            "plan_id" => $plan->id,
                        ]);
                        $count++;
                        if ($floating) {
                            break;
                        }
                    }
                    $due = self::advance($plan, $due);
                }
                DB::table("plans")
                    ->where("id", $plan->id)
                    ->update([
                        "due" => $due->toDateString(),
                        "anchor_day" => $plan->anchor_day,
                    ]);
            }
            return $count;
        });
    }
    static function reading($id, $data)
    {
        $triggers = DB::table("triggers")
            ->where([
                "status" => "Active",
                "asset_id" => $data["asset_id"],
                "site_id" => $data["site_id"],
                "meter" => $data["name"],
                "unit" => $data["unit"],
            ])
            ->where("threshold", "<=", $data["reading"])
            ->orderBy("id")
            ->lockForUpdate()
            ->get();
        foreach ($triggers as $t) {
            self::create($t, self::localDay()->toDateString(), [
                "trigger_id" => $t->id,
                "reading_id" => $id,
            ]);
            $q = DB::table("triggers")->where("id", $t->id);
            if ($t->step === null) {
                $q->update(["status" => "Paused"]);
            } else {
                DB::update(
                    "update triggers set threshold = threshold + (floor((cast(? as numeric)-threshold)/step)+1)*step where id=?",
                    [$data["reading"], $t->id],
                );
            }
        }
    }
}
