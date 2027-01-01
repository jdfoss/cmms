<?php
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use App\{Execution, Management, Corrections, Prevention, Workload};
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function confirmChange($ok, $message)
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
function blocked($operation)
{
    try {
        $operation();
    } catch (ValidationException $e) {
        return;
    }
    throw new RuntimeException("Expected an operation to be blocked");
}
DB::beginTransaction();
try {
    confirmChange(
        DB::selectOne("show timezone")->TimeZone === "UTC",
        "Connection must be UTC",
    );
    $site = DB::table("sites")->insertGetId(["name" => uniqid()]);
    [$a, $b] = DB::table("users")->orderBy("id")->limit(2)->get()->all();
    $a->role = "Admin";
    $b->role = "Engineer";
    $data = ["name" => "Check", "site_id" => $site, "due" => today()];
    $id = DB::table("orders")->insertGetId($data + ["assignee" => $b->id]);
    $order = fn() => DB::table("orders")->find($id);
    $task = DB::table("order_tasks")->insertGetId([
        "name" => "Isolate",
        "order_id" => $id,
    ]);
    request()->merge(["item" => $task, "done" => true]);
    $tick = fn() => Execution::update($order(), $b, "tick");
    blocked($tick);
    Management::apply($site, $id, $a->id, "prepare", [
        "hazards" => "Heat",
        "controls" => "Cool",
        "isolation" => "Lock",
        "ppe" => "Gloves",
        "valid_until" => today(),
    ]);
    $permit = DB::table("permits")->where("order_id", $id);
    $p = ["permit" => (clone $permit)->value("id")];
    DB::table("orders")
        ->where("id", $id)
        ->update(["status" => "In progress"]);
    blocked($tick);
    DB::table("orders")
        ->where("id", $id)
        ->update(["status" => "On hold"]);
    Management::apply($site, $id, $b->id, "issue", $p);
    DB::table("orders")
        ->where("id", $id)
        ->update(["status" => "In progress"]);
    $tick();
    Execution::update($order(), $b, "start");
    Execution::update($order(), $a, "start");
    (clone $permit)->update(["valid_until" => today()->subDay()]);
    blocked($tick);
    blocked(fn() => Management::ready($id));
    Management::apply($site, $id, $a->id, "suspend", $p);
    confirmChange(
        $order()->status === "On hold" &&
            (clone $permit)->value("status") === "Suspended",
        "Suspension",
    );
    confirmChange(
        DB::table("order_time")
            ->where("order_id", $id)
            ->pluck("minutes")
            ->all() === [1, 1],
        "Stop all timers",
    );
    blocked($tick);
    $entry = DB::table("order_time")->where("order_id", $id)->first();
    request()->replace([
        "item" => $entry->id,
        "previous" => 1,
        "minutes" => 120,
        "reason" => "Timer correction",
    ]);
    Execution::update($order(), $a, "correct");
    confirmChange(
        DB::table("order_time")->find($entry->id)->minutes === 120,
        "Correction",
    );
    blocked(fn() => Execution::update($order(), $a, "correct"));
    Corrections::cancel($order(), $a->id, "Duplicate");
    confirmChange(
        !$order()->completed_at && Workload::summary($site, $a)->active === 0,
        "Cancellation is not completion",
    );
    blocked(fn() => Corrections::cancel($order(), $a->id, "Again"));
    $plan = DB::table("plans")->insertGetId([
        "site_id" => $site,
        "name" => "Mistake",
        "cadence" => "Fixed",
        "status" => "Active",
        "due" => "2017-01-01",
        "lead_days" => 0,
        "frequency" => 1,
    ]);
    confirmChange(Prevention::generate($site) === 0, "Large catch-up");
    $plan = DB::table("plans")->find($plan);
    confirmChange($plan->status === "Paused", "Pause incorrect anchor");
    $unused = DB::table("orders")->insertGetId(
        $data + ["plan_id" => $plan->id],
    );
    confirmChange(
        Corrections::unused($plan)->value("id") === $unused,
        "Preview",
    );
    DB::table("order_notes")->insert([
        "order_id" => $unused,
        "user_id" => $a->id,
        "body" => "Keep",
    ]);
    confirmChange(!Corrections::unused($plan)->exists(), "Preserve work");
    confirmChange(
        Workload::orders($site, $b)->count() === 1,
        "Assignment scope",
    );
    blocked(
        fn() => Corrections::batch($plan, [$unused], $a->id, "Stale preview"),
    );
    $batch = DB::table("orders")->insertGetId(
        ["due" => today()->addDay(), "plan_id" => $plan->id] + $data,
    );
    Corrections::batch($plan, [$batch], $a->id, "Duplicate");
    $updated = DB::table("orders")->find($batch);
    confirmChange(
        $updated->status === "Cancelled" &&
            $updated->cancelled_by === $a->id &&
            $updated->cancellation_reason === "Duplicate" &&
            $updated->cancelled_at &&
            !$updated->completed_at,
        "Batch decision metadata",
    );
    confirmChange(
        Workload::alerts($site, $a)["review"] === 1,
        "Missing PPM warning",
    );
    $today = Prevention::localDay();
    $urgent = DB::table("orders")->insertGetId(
        [
            "priority" => "Emergency",
            "assignee" => $b->id,
            "planned_day" => $today->toDateString(),
            "start_minute" => 540,
            "duration" => 60,
            "due" => $today->subDay()->toDateString(),
        ] + $data,
    );
    DB::table("orders")->insert(
        array_fill(0, 63, ["priority" => "Low", "assignee" => $b->id] + $data),
    );
    foreach (["planner", "mine", "board"] as $view) {
        request()->replace(["view" => $view]);
        $pages = [];
        $rows = Workload::page(
            Workload::orders($site, $b),
            "orders",
            $b,
            $pages,
        );
        confirmChange(
            $rows->first()->id === $urgent,
            "Lost emergency on " . $view,
        );
        if ($view === "planner") {
            confirmChange(
                $pages["orders"]["booked"] === 1 &&
                    $pages["orders"]["count"] === 63,
                "Incorrect weekly counts",
            );
            request()->merge(["week" => $today->addWeek()->toDateString()]);
            confirmChange(
                !Workload::page(
                    Workload::orders($site, $b),
                    "orders",
                    $b,
                    $pages,
                )->contains("id", $urgent),
                "Wrong week",
            );
        }
    }
    confirmChange(
        DB::table("emergency_mail")
            ->where([
                "entity" => "orders",
                "record" => $urgent,
                "site_id" => $site,
            ])
            ->exists(),
        "Emergency not queued",
    );
    DB::table("organisation")->update(["timezone" => "America/Los_Angeles"]);
    DB::table("orders")->insert(
        [
            "due" => "2025-07-01",
            "plan_id" => $plan->id,
            "status" => "Completed",
            "completed_at" => "2025-07-02 00:00:00+00",
            "completed_by" => $b->id,
        ] + $data,
    );
    confirmChange(
        Workload::summary($site, $a)->timely === 1,
        "17:00 local PPM was counted late",
    );
    DB::table("assets")->insert(
        array_fill(0, 101, ["site_id" => $site, "name" => "Test meter"]),
    );
    $assets = fn() => DB::table("assets")->where("site_id", $site);
    request()->replace(["register" => 2, "registerSearch" => "Test meter"]);
    $pages = [];
    confirmChange(
        App\Register::page(
            $assets(),
            "assets",
            $site,
            "assets",
            null,
            $pages,
        )->count() === 1 && $pages["assets"]["count"] === 101,
        "Missing asset page",
    );
    confirmChange(
        App\Register::page(
            $assets(),
            "assets",
            $site,
            "dashboard",
            null,
            $pages,
        )->count() === 30,
        "Unbounded dashboard asset list",
    );
    echo "Live permit, UTC timers, cancellation, PPM review and assignment checks passed\n";
} finally {
    DB::rollBack();
}
