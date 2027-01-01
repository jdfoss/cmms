<?php
use App\{Catalog as C, Stores};
use Illuminate\Support\Facades\{Route, DB};
Route::post("/stores/{site}", function (int $site) {
    abort_unless(
        accessSites()->contains("id", $site) &&
            in_array(auth()->user()->role, ["Manager", "Admin"]),
        403,
    );
    $mode = request()->validate([
        "mode" => "required|in:reserve,count,issue,approve,cancel,receive",
    ])["mode"];
    DB::transaction(function () use ($mode, $site) {
        if (in_array($mode, ["approve", "cancel", "receive"])) {
            $d = request()->validate([
                "po" => "required|integer",
                "units" => "required_if:mode,receive|integer|min:1",
                "expected" => "required|integer",
            ]);
            $q = DB::table("purchases")
                ->where("site_id", $site)
                ->where("id", $d["po"]);
            $r = $q->lockForUpdate()->first();
            abort_unless($r, 404);
            C::check(
                $r->received == $d["expected"],
                "Delivery has changed. Refresh.",
            );
            if ($mode === "approve") {
                C::check(
                    $r->status === "Requested" &&
                        $r->requested_by !== auth()->id(),
                    "A different manager must approve this request.",
                );
                $q->update([
                    "status" => "Ordered",
                    "approved_by" => auth()->id(),
                ]);
            } elseif ($mode === "cancel") {
                C::check(
                    in_array($r->status, ["Requested", "Ordered"]),
                    "Order already closed.",
                );
                $q->update(["status" => "Cancelled"]);
            } else {
                Stores::receive(
                    $r,
                    $d["units"],
                    request()->validate([
                        "paid" => "nullable|decimal:0,2|min:0|max:999999999",
                    ])["paid"] ?? null,
                );
            }
            C::log(
                $site,
                "purchases",
                $r->id,
                $mode .
                    " · received " .
                    ($mode === "receive" ? $d["units"] : 0),
            );
            return;
        }
        $d = request()->validate([
            "part" => "required|integer",
            "job" => "nullable|required_unless:mode,count|integer",
            "units" => "required|integer|between:0,1000000",
            "expected" => "required|integer",
        ]);
        $id = $d["part"];
        $amount = (int) $d["units"];
        if ($mode === "reserve") {
            Stores::reserve($site, $d["job"], $id, $amount);
        } else {
            if ($mode === "issue") {
                $order = DB::table("orders")
                    ->where("site_id", $site)
                    ->lockForUpdate()
                    ->find($d["job"]);
                C::check(
                    $order &&
                        !$order->completed_at &&
                        $order->status !== "Cancelled" &&
                        $amount > 0,
                    "Select an open work order and positive quantity.",
                );
            }
            $p = DB::table("parts")
                ->where("site_id", $site)
                ->lockForUpdate()
                ->find($id);
            abort_unless($p, 404);
            C::check(
                $p->quantity == $d["expected"],
                "Stock has changed. Refresh before saving.",
            );
            $delta = $mode === "count" ? $amount - $p->quantity : -$amount;
            if ($delta) {
                C::move([
                    "part_id" => $id,
                    "amount" => $delta,
                    "site_id" => $site,
                    "job_id" => $mode === "issue" ? $d["job"] : null,
                    "notes" =>
                        $mode === "count" ? "Stocktake" : "Work order issue",
                ]);
            }
        }
        C::log(
            $site,
            "parts",
            $id,
            $mode .
                " " .
                $amount .
                ($mode === "count" ? "" : " WO-" . $d["job"]),
        );
    });
    return back()->with("flash", "Stores updated");
})->whereNumber("site");
