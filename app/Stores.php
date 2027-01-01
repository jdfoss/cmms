<?php
namespace App;
use Illuminate\Support\Facades\DB;
class Stores
{
    static function receive($po, $units, $price = null)
    {
        Catalog::check(
            $po->status === "Ordered" &&
                $units > 0 &&
                $units <= $po->units - $po->received,
            "Check the outstanding quantity.",
        );
        $price ??= $po->unit_cost;
        Catalog::move([
            "site_id" => $po->site_id,
            "part_id" => $po->part_id,
            "amount" => $units,
            "price" => $price,
            "purchase_id" => $po->id,
            "notes" => "Receipt PO-" . $po->id,
        ]);
        $total = $po->received + $units;
        DB::table("purchases")
            ->where("id", $po->id)
            ->update([
                "received" => $total,
                "amount_paid" => DB::raw(
                    "amount_paid + " .
                        (int) $units .
                        " * " .
                        number_format((float) $price, 2, ".", ""),
                ),
                "status" => $total == $po->units ? "Received" : "Ordered",
                "delivered" =>
                    $total == $po->units ? Prevention::localDay() : null,
            ]);
    }
    static function reserve($site, $job, $part, $units)
    {
        $order = DB::table("orders")
            ->where("site_id", $site)
            ->lockForUpdate()
            ->find($job);
        Catalog::check(
            $order && !$order->completed_at && $order->status !== "Cancelled",
            "Select an open order at this site.",
        );
        $item = DB::table("parts")
            ->where("site_id", $site)
            ->lockForUpdate()
            ->find($part);
        Catalog::check($item && $units >= 0, "Invalid part or quantity.");
        $other = DB::table("reservations")
            ->where("part_id", $part)
            ->where("job_id", "!=", $job)
            ->sum("units");
        Catalog::check(
            $item->quantity >= $other + $units,
            "Insufficient unreserved stock.",
        );
        $key = ["part_id" => $part, "job_id" => $job];
        if ($units) {
            DB::table("reservations")->updateOrInsert($key, [
                "units" => $units,
            ]);
        } else {
            DB::table("reservations")->where($key)->delete();
        }
    }
}
