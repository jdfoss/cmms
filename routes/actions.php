<?php
// Loaded inside the authenticated group in routes/web.php.
use App\{Assets, Execution, Prevention};
use App\Catalog as C;
use Illuminate\Support\Facades\{Auth, DB, Route};

Route::post("/action/{site}/{t}/{id}/{action}", function (
    int $site,
    string $t,
    int $id,
    string $action,
) {
    $u = Auth::user();
    abort_unless(
        accessSites()->contains("id", $site) &&
            in_array($t, ["orders", "purchases", "requests", "users"]),
        403,
    );
    $manager = in_array($u->role, ["Admin", "Manager"]);
    $warning = null;
    DB::transaction(function () use (
        $site,
        $t,
        $id,
        $action,
        $u,
        $manager,
        &$warning,
    ) {
        if ($t === "requests") {
            Assets::lock($site);
        }
        $q = DB::table($t)->where("id", $id);
        if ($t != "users") {
            $q->where("site_id", $site);
        }
        $r = $q->lockForUpdate()->first();
        abort_unless($r, 404);
        if ($t == "users") {
            abort_unless(
                $u->role == "Admin" && $id != $u->id && $action == "toggle",
                403,
            );
            C::check(
                $r->edit_version === request()->integer("edit_version"),
                "User changed. Reload and review.",
            );
            if ($r->active) {
                DB::table("order_time")
                    ->where("user_id", $id)
                    ->whereNull("minutes")
                    ->update([
                        "minutes" => DB::raw(
                            "greatest(1,ceil(extract(epoch from (now()-started_at))/60))",
                        ),
                    ]);
            }
            C::check(
                !$r->anonymised_at,
                "An anonymised account cannot be reactivated.",
            );
            $q->update([
                "active" => !$r->active,
                "disabled_at" => $r->active ? now() : null,
            ]);
            App\Security::invalidate($id);
            App\Security::log(
                $r->active ? "Account disabled" : "Account enabled",
                $id,
                $u->id,
            );
            $warning = $r->active ? App\Identity::closureWarning() : null;
        } elseif ($t == "requests") {
            abort_unless(
                $manager && $action == "convert" && $r->status == "Submitted",
                403,
            );
            if ($r->asset_id) {
                C::check(
                    DB::table("assets")
                        ->where("site_id", $site)
                        ->where("status", "!=", "Retired")
                        ->where("id", $r->asset_id)
                        ->exists(),
                    "Asset unavailable",
                );
            }
            $job = DB::table("orders")->insertGetId([
                "name" => $r->name,
                "site_id" => $site,
                "asset_id" => $r->asset_id,
                "kind" => "Reactive",
                "priority" => $r->priority,
                "notes" => $r->notes,
                "due" => Prevention::localDay(),
                "request_id" => $id,
            ]);
            $q->update(["status" => "Accepted"]);
            C::log($site, "orders", $job, "From request " . $id);
        } elseif ($t == "purchases") {
            abort_unless(
                $manager && $action == "receive" && $r->status == "Ordered",
                403,
            );
            \App\Stores::receive($r, $r->units - $r->received);
        } else {
            Execution::authorise($r, $u);
            if (in_array($action, ["Complete", "Pause"])) {
                Execution::safeToPause($id);
            }
            if ($action === "Reopen") {
                abort_unless($manager && $r->status === "Completed", 403);
                $why = request()->validate([
                    "reason" => "required|string|max:500",
                ])["reason"];
                if ($r->request_id) {
                    DB::table("requests")
                        ->where("id", $r->request_id)
                        ->update(["status" => "Accepted"]);
                }
                $q->update([
                    "status" => "On hold",
                    "reopened" => true,
                    "completed_at" => null,
                    "completed_by" => null,
                    "hours" => null,
                    "resolution" => null,
                ]);
                C::log(
                    $site,
                    "orders",
                    $id,
                    "Reopened · " .
                        $why .
                        " · previous completion " .
                        json_encode(
                            array_intersect_key(
                                (array) $r,
                                array_flip([
                                    "completed_at",
                                    "completed_by",
                                    "resolution",
                                    "hours",
                                    "cost",
                                ]),
                            ),
                        ),
                );
                return;
            }
            $next = [
                "Open" => ["Start" => "In progress"],
                "In progress" => [
                    "Pause" => "On hold",
                    "Complete" => "Completed",
                ],
                "On hold" => ["Resume" => "In progress"],
                "Completed" => ["Close" => "Closed"],
            ];
            $state = $next[$r->status][$action] ?? null;
            C::check($state, "Refresh to see the latest status.");
            $data = ["status" => $state];
            if (in_array($action, ["Start", "Resume", "Complete"])) {
                \App\Management::ready($id);
            }
            if ($action == "Start") {
                $data["started_at"] = now();
            }
            if ($action == "Complete") {
                DB::table("reservations")->where("job_id", $id)->delete();
                C::check(
                    !DB::table("order_tasks")
                        ->where("order_id", $id)
                        ->whereNull("done_at")
                        ->exists(),
                    "Complete every checklist item before finishing.",
                );
                $minutes = DB::table("order_time")
                    ->where("order_id", $id)
                    ->sum("minutes");
                C::check(
                    (float) request("hours") >= round($minutes / 60, 2),
                    "Hours cannot be below logged labour.",
                );
                $data += request()->validate([
                    "resolution" => "required|string|max:5000",
                    "failure_mode" => "nullable|string|max:200",
                    "root_cause" => "nullable|string|max:500",
                    "hours" => "required|decimal:0,2|min:0|max:99999",
                ]);
                if ($manager) {
                    $data += request()->validate([
                        "cost" => "nullable|decimal:0,2|min:0|max:999999999",
                    ]);
                }
                if ($r->request_id) {
                    DB::table("requests")
                        ->where("id", $r->request_id)
                        ->update(["status" => "Completed"]);
                }
                $data["completed_at"] = now();
                $data["completed_by"] = $u->id;
                if ($r->plan_id && !$r->reopened) {
                    Prevention::finish($r->plan_id);
                }
            }
            if ($action == "Close") {
                C::check(
                    !DB::table("organisation")->value("second_signoff") ||
                        $u->id != $r->completed_by,
                    "A different manager must sign off this work. If nobody else can, an administrator can add one or turn this rule off in Organisation.",
                );
                $data["closed_at"] = now();
                $data["closed_by"] = $u->id;
                abort_unless($manager, 403);
                if ($r->request_id) {
                    DB::table("requests")
                        ->where("id", $r->request_id)
                        ->update(["status" => "Resolved"]);
                }
            }
            $q->update($data);
        }
        C::log($site, $t, $id, $action);
    });
    return back()->with("flash", $warning ?? "Record updated");
})->whereNumber(["site", "id"]);
