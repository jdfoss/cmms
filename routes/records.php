<?php
// Loaded inside the authenticated group in routes/web.php.
use App\{Assets, Execution, Prevention};
use App\Catalog as C;
use Illuminate\Support\Facades\{Auth, DB, Hash, Route};

Route::post("/save/{site}/{t}/{id?}", function (
    int $site,
    string $t,
    ?int $id = null,
) {
    $u = Auth::user();
    abort_unless(
        accessSites()->contains("id", $site) &&
            in_array($t, C::allowed($u->role)),
        403,
    );
    abort_if(
        $id &&
            !in_array($t, [
                "orders",
                "assets",
                "plans",
                "triggers",
                "procedures",
                "projects",
                "locations",
                "parts",
                "suppliers",
                "certificates",
                "contractors",
                "competencies",
                "downtime",
            ]),
        403,
    );
    abort_if($t === "movements" && $u->role === "Engineer", 403);
    $data = C::validate($t, $site, $id);
    if ($t === "downtime" && !$id) {
        $data["reported_by"] = $u->id;
    }
    if (
        $t === "plans" &&
        $data["cadence"] !== "Floating" &&
        $data["status"] === "Active"
    ) {
        C::check(
            !Prevention::excessive((object) $data),
            "More than 31 jobs would be generated. Correct the start date or reduce the lead time.",
        );
    }
    $photo =
        $t === "requests" && request()->hasFile("photo")
            ? request()->validate([
                "photo" => "image|mimes:jpg,jpeg,webp,png|max:24576",
            ])["photo"]
            : null;
    $save = function () use ($site, $u, $t, $id, $data) {
        return DB::transaction(function () use ($site, $u, $t, $id, $data) {
            $changes = "";
            if ($t === "orders" && !$id && request()->filled("follow_up_of")) {
                $parent = DB::table("orders")
                    ->where("site_id", $site)
                    ->find(
                        request()->validate([
                            "follow_up_of" => "required|integer",
                        ])["follow_up_of"],
                    );
                abort_unless($parent, 404);
                Execution::authorise($parent, $u);
                $data["follow_up_of"] = $parent->id;
            }
            if (isset($data["asset_id"]) || $t === "assets") {
                Assets::lock($site);
                if (isset($data["asset_id"])) {
                    $asset = DB::table("assets")
                        ->where("site_id", $site)
                        ->find($data["asset_id"]);
                    C::check($asset, "This asset has moved to another site.");
                    C::check(
                        $asset->status !== "Retired" ||
                            !in_array($t, [
                                "orders",
                                "plans",
                                "triggers",
                                "procedures",
                                "requests",
                                "inspections",
                                "calibrations",
                            ]),
                        "Recommission this asset first.",
                    );
                }
                if ($t === "assets") {
                    if (isset($data["parent_id"])) {
                        C::check(
                            DB::table("assets")
                                ->where("site_id", $site)
                                ->where("id", $data["parent_id"])
                                ->exists(),
                            "Invalid parent.",
                        );
                    }
                    $changes = Assets::lifecycle($site, $id, $data);
                }
            }
            if ($t == "users") {
                App\Identity::password($data["password"]);
                $data["must_change"] = true;
                $data["password"] = Hash::make($data["password"]);
            } elseif ($t != "sites") {
                $data["site_id"] = $site;
            }
            if ($t == "orders" && $u->role == "Engineer") {
                abort_if($id, 403);
                $data["assignee"] = $u->id;
            }
            if (isset($data["assignee"])) {
                C::check(
                    C::eligible($site, $data["assignee"]),
                    "Choose an active technician or manager for this site.",
                );
            }
            if ($t === "movements" && isset($data["job_id"])) {
                $linked = DB::table("orders")
                    ->where("site_id", $site)
                    ->lockForUpdate()
                    ->find($data["job_id"]);
                C::check(
                    $linked &&
                        !$linked->completed_at &&
                        !in_array($linked->status, [
                            "Completed",
                            "Closed",
                            "Cancelled",
                        ]),
                    "Stock can only be posted to unfinished orders.",
                );
            }
            if ($t === "purchases") {
                $data["requested_by"] = $u->id;
                $data["status"] =
                    $u->role === "Admin" &&
                    !request()->boolean("request_approval")
                        ? "Ordered"
                        : "Requested";
                $data["unit_cost"] = DB::table("parts")
                    ->where("site_id", $site)
                    ->find($data["part_id"])->price;
            }
            if ($t === "purchases" && request()->filled("unit_cost")) {
                $data["unit_cost"] = request()->validate([
                    "unit_cost" => "required|decimal:0,2|min:0|max:999999999",
                ])["unit_cost"];
            }
            if ($t == "requests") {
                $data["reporter"] = $u->id;
            }
            if ($t == "documents") {
                $data += App\Uploads::store($data["file"], "manuals");
                C::check($data["path"], "File storage failed.");
                unset($data["file"]);
            }
            if ($t == "assets" && $id) {
                DB::select("select pg_advisory_xact_lock(?)", [$site]);
                $parent = $data["parent_id"] ?? null;
                while ($parent) {
                    C::check(
                        $parent != $id,
                        "An asset cannot be its own ancestor.",
                    );
                    $parent = DB::table("assets")
                        ->where("id", $parent)
                        ->value("parent_id");
                }
            }
            if ($id) {
                $q = DB::table($t)->where("site_id", $site)->where("id", $id);
                $row = $q->lockForUpdate()->first();
                abort_unless($row, 404);
                C::check(
                    $row->edit_version === request()->integer("edit_version"),
                    "This record changed. Refresh and review it before saving.",
                );
                if ($t == "orders") {
                    C::check(
                        !$row->completed_at && $row->status !== "Cancelled",
                        "Completed work is locked.",
                    );
                    $data["booking_version"] = $row->booking_version + 1;
                    if ($row->assignee != ($data["assignee"] ?? null)) {
                        C::check(
                            !$row->planned_day,
                            "Move the job in Planner or unschedule it before changing the lead.",
                        );
                        Execution::safeToPause($id);
                        DB::table("order_team")
                            ->where([
                                "order_id" => $id,
                                "user_id" => $data["assignee"] ?? null,
                            ])
                            ->delete();
                    }
                    if ($row->plan_id || $row->trigger_id) {
                        C::check(
                            ($data["asset_id"] ?? null) == $row->asset_id,
                            "Generated orders must stay with their original asset.",
                        );
                        unset($data["due"], $data["kind"]);
                    }
                }
                if ($t === "procedures") {
                    $data["revision"] = $row->revision + 1;
                }
                if ($t === "plans") {
                    if (
                        $data["status"] === "Active" ||
                        request()->boolean("acknowledge")
                    ) {
                        $data["review_required"] = false;
                    }
                    if ($data["due"] !== $row->due) {
                        $data["anchor_day"] = null;
                    }
                    if (
                        $row->cadence === "Floating" ||
                        $data["cadence"] !== $row->cadence
                    ) {
                        C::check(
                            !DB::table("orders")
                                ->where("plan_id", $id)
                                ->whereNull("completed_at")
                                ->where("status", "!=", "Cancelled")
                                ->exists() ||
                                ($data["due"] === $row->due &&
                                    $data["cadence"] === $row->cadence &&
                                    $data["asset_id"] == $row->asset_id),
                            "Finish open orders before changing the schedule anchor or asset.",
                        );
                    }
                }
                if ($t === "downtime" && $u->role === "Engineer") {
                    abort_unless(
                        $row->reported_by === $u->id && !$row->ended,
                        403,
                    );
                    C::check(
                        isset($data["ended"]) &&
                            strtotime($data["ended"]) >
                                strtotime($row->started),
                        "Choose an end after the start.",
                    );
                    $data = ["ended" => $data["ended"]];
                }
                $q->update($data);
                $action = C::diff($row, $data);
                if ($changes) {
                    $changes .= " · " . $action;
                }
            } else {
                $id =
                    $t == "movements"
                        ? C::move($data)
                        : DB::table($t)->insertGetId($data);
                if ($t === "purchases") {
                    $lines =
                        request()->validate([
                            "lines" => "nullable|array|max:49",
                            "lines.*.part_id" => "required|integer|distinct",
                            "lines.*.units" =>
                                "required|integer|between:1,100000",
                            "lines.*.unit_cost" =>
                                "required|numeric|min:0|max:999999999|decimal:0,2",
                        ])["lines"] ?? [];
                    DB::table("purchases")
                        ->where("id", $id)
                        ->update(["group_id" => $id]);
                    foreach ($lines as $line) {
                        C::check(
                            $line["part_id"] != $data["part_id"] &&
                                DB::table("parts")
                                    ->where("site_id", $site)
                                    ->where("id", $line["part_id"])
                                    ->exists(),
                            "Select a different part from this site.",
                        );
                        $other = DB::table("purchases")->insertGetId(
                            array_replace(
                                $data,
                                ["group_id" => $id],
                                array_intersect_key(
                                    $line,
                                    array_flip([
                                        "part_id",
                                        "units",
                                        "unit_cost",
                                    ]),
                                ),
                            ),
                        );
                        C::log($site, "purchases", $other, "Line of PO-" . $id);
                    }
                }
                $action = "Created";
                if ($t === "readings") {
                    Prevention::reading($id, $data);
                }
                if ($t == "users") {
                    App\Security::log(
                        "Created account · " .
                            $data["role"] .
                            " · site " .
                            $site,
                        $id,
                        $u->id,
                    );
                    DB::table("memberships")->insert([
                        "site_id" => $site,
                        "user_id" => $id,
                    ]);
                }
                if (
                    in_array($t, ["inspections", "calibrations"]) &&
                    $data["status"] == "Fail"
                ) {
                    DB::table("orders")->insert([
                        "name" => "Corrective work · " . $data["name"],
                        "asset_id" => $data["asset_id"],
                        "site_id" => $site,
                        "kind" => "Reactive",
                        "priority" => "High",
                        "due" => Prevention::localDay(),
                        "notes" => $data["notes"] ?? null,
                    ]);
                }
            }
            C::log($site, $t, $id, $changes ?: $action);
            return $id;
        });
    };
    try {
        $saved = App\Uploads::during($data["file"] ?? null, "manuals", $save);
    } catch (\Illuminate\Database\QueryException $e) {
        if ($e->getCode() != "23505") {
            throw $e;
        }
        C::check(
            false,
            "This record already exists. Check the unique reference.",
        );
    }
    if ($photo) {
        // The fault is already saved. A photo problem must never lose it.
        try {
            $stored = App\Uploads::store($photo, "photos");
            DB::table("requests")->where("id", $saved)->update($stored);
        } catch (\Throwable $error) {
            $busy =
                $error instanceof
                    \Symfony\Component\HttpKernel\Exception\HttpException &&
                $error->getStatusCode() === 503;
            if ($busy) {
                // The browser still has the photo and adds it in turn.
                return back()->with([
                    "flash" => "Fault saved. Adding its photo…",
                    "photo_for" => $saved,
                ]);
            }
            if (
                !($error instanceof \Illuminate\Validation\ValidationException)
            ) {
                report($error);
            }
            return back()->with(
                "flash",
                "Fault SR-" .
                    str_pad((string) $saved, 4, "0", STR_PAD_LEFT) .
                    " saved without its photo. " .
                    ($error instanceof
                    \Illuminate\Validation\ValidationException
                        ? $error->getMessage()
                        : "The photo could not be stored.") .
                    " Open it in Service requests to add the photo.",
            );
        }
    }
    return back()->with("flash", "Saved successfully");
})->whereNumber(["site", "id"]);
