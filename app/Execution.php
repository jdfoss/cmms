<?php
namespace App;
use Illuminate\Support\Facades\DB;
class Execution
{
    static function assigned($q, $user)
    {
        return $q->where(
            fn($q) => $q
                ->where("assignee", $user)
                ->orWhereIn(
                    "id",
                    DB::table("order_team")
                        ->select("order_id")
                        ->where("user_id", $user),
                ),
        );
    }
    static function authorise($order, $user)
    {
        abort_unless(
            in_array($user->role, ["Admin", "Manager"]) ||
                ($user->role === "Engineer" &&
                    ($order->assignee === $user->id ||
                        DB::table("order_team")
                            ->where([
                                "order_id" => $order->id,
                                "user_id" => $user->id,
                            ])
                            ->exists())),
            403,
        );
    }
    // Caller holds the work order lock for the whole transition.
    static function stopAll($id)
    {
        DB::table("order_time")
            ->where("order_id", $id)
            ->whereNull("minutes")
            ->update([
                "minutes" => DB::raw(
                    "greatest(1,ceil(extract(epoch from (clock_timestamp()-started_at))/60))",
                ),
            ]);
    }
    static function safeToPause($id)
    {
        Catalog::check(
            !DB::table("order_time")
                ->where("order_id", $id)
                ->whereNull("minutes")
                ->exists(),
            "Stop running labour timers first.",
        );
    }
    static function validateFile()
    {
        return request()->validate([
            "file" => "required|file|mimes:pdf,jpg,jpeg,png,webp,txt|max:24576",
            "caption" => "required|string|max:150",
        ]);
    }
    static function update($order, $user, $action)
    {
        $id = $order->id;
        self::authorise($order, $user);
        Catalog::check(
            !$order->completed_at && $order->status !== "Cancelled",
            "Completed work is locked.",
        );
        $key = ["order_id" => $id];
        $actor = $key + ["user_id" => $user->id];
        $manager = in_array($user->role, ["Admin", "Manager"]);
        switch ($action) {
            case "correct":
                abort_unless($manager, 403);
                $d = request()->validate([
                    "item" => "required|integer",
                    "previous" => "required|integer",
                    "minutes" => "required|integer|between:0,1000000",
                    "reason" => "required|string|max:500",
                ]);
                $q = DB::table("order_time")->where([
                    "order_id" => $id,
                    "id" => $d["item"],
                ]);
                $entry = $q->lockForUpdate()->first();
                Catalog::check(
                    $entry &&
                        $entry->minutes !== null &&
                        $entry->minutes == $d["previous"],
                    "Refresh the labour entry first.",
                );
                $q->update(["minutes" => $d["minutes"]]);
                Catalog::log(
                    $order->site_id,
                    "orders",
                    $id,
                    "Time #" .
                        $entry->id .
                        " · " .
                        $entry->minutes .
                        " → " .
                        $d["minutes"] .
                        " min · " .
                        $d["reason"],
                );
                return;
            case "task":
                abort_unless($manager, 403);
                DB::table("order_tasks")->insert(
                    $key +
                        request()->validate([
                            "name" => "required|string|max:400",
                        ]),
                );
                break;
            case "tick":
                Catalog::check(
                    $order->status === "In progress",
                    "Start or resume the job first.",
                );
                Management::ready($id);
                $item = request()->validate([
                    "item" => "required|integer",
                    "done" => "required|boolean",
                ]);
                $q = DB::table("order_tasks")
                    ->where($key)
                    ->where("id", $item["item"]);
                abort_unless($q->exists(), 404);
                $q->update([
                    "done_by" => $item["done"] ? $user->id : null,
                    "done_at" => $item["done"] ? now() : null,
                    "revision" => DB::raw("revision+1"),
                ]);
                break;
            case "note":
                DB::table("order_notes")->insert(
                    $actor +
                        request()->validate([
                            "body" => "required|string|max:3000",
                        ]),
                );
                break;
            case "add":
            case "remove":
                Catalog::check(
                    !$order->planned_day,
                    "Unschedule this order before changing the team.",
                );
                abort_unless($manager, 403);
                $member = request()->validate(["member" => "required|integer"])[
                    "member"
                ];
                $team = $key + ["user_id" => $member];
                if ($action === "remove") {
                    self::safeToPause($id);
                    DB::table("order_team")->where($team)->delete();
                } else {
                    Catalog::check(
                        $order->assignee != $member &&
                            DB::table("users")
                                ->join(
                                    "memberships",
                                    "user_id",
                                    "=",
                                    "users.id",
                                )
                                ->where([
                                    "user_id" => $member,
                                    "site_id" => $order->site_id,
                                    "active" => true,
                                ])
                                ->where("role", "!=", "Requester")
                                ->exists(),
                        "Choose another eligible team member.",
                    );
                    DB::table("order_team")->insertOrIgnore($team);
                }
                DB::table("orders")
                    ->where("id", $order->id)
                    ->increment("booking_version");
                break;
            case "file":
                $file = self::validateFile();
                $stored = Uploads::store($file["file"], "workorders");
                $path = $stored["path"];
                Catalog::check($path, "File storage failed.");
                DB::table("order_files")->insert(
                    $actor + $stored + ["caption" => $file["caption"]],
                );
                break;
            case "manual":
                DB::table("order_time")->insert(
                    $actor +
                        request()->validate([
                            "minutes" => "required|integer|min:1|max:1440",
                        ]),
                );
                break;
            case "start":
                Management::ready($id);
                Catalog::check(
                    $order->status === "In progress",
                    "Start the work order first.",
                );
                abort_unless(
                    DB::table("users")
                        ->where("id", $user->id)
                        ->lockForUpdate()
                        ->first()->active,
                    403,
                );
                $running = DB::table("order_time")
                    ->where("user_id", $user->id)
                    ->whereNull("minutes")
                    ->value("order_id");
                Catalog::check(
                    !$running,
                    "Stop your timer on WO-" .
                        $running .
                        " before starting another.",
                );
                DB::table("order_time")->insert(
                    $actor + ["started_at" => DB::raw("clock_timestamp()")],
                );
                break;
            case "stop":
                $q = DB::table("order_time")
                    ->where($actor)
                    ->whereNull("minutes");
                Catalog::check($q->exists(), "Timer already stopped.");
                $q->update([
                    "minutes" => DB::raw(
                        "greatest(1,ceil(extract(epoch from (now()-started_at))/60))",
                    ),
                ]);
                break;
            case "issue":
                $d = request()->validate([
                    "part" => "required|integer",
                    "units" => "required|integer|min:1|max:100000",
                ]);
                abort_unless(
                    DB::table("parts")
                        ->where("site_id", $order->site_id)
                        ->where("id", $d["part"])
                        ->exists(),
                    403,
                );
                Catalog::move([
                    "part_id" => $d["part"],
                    "site_id" => $order->site_id,
                    "amount" => -$d["units"],
                    "notes" => "Issued by user " . $user->id,
                    "job_id" => $id,
                ]);
                break;
            default:
                abort(404);
        }
        Catalog::log($order->site_id, "orders", $id, "Execution · " . $action);
    }
}
