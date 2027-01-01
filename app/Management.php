<?php
namespace App;
use Illuminate\Support\Facades\DB;
class Management
{
    static function ready($id)
    {
        $p = DB::table("permits")
            ->where("order_id", $id)
            ->where("status", "!=", "Superseded")
            ->first();
        Catalog::check(
            !$p ||
                ($p->status === "Issued" &&
                    $p->valid_until >= Prevention::today()),
            "An issued, current permit is required. Contact a manager.",
        );
    }
    static function apply($site, $id, $actor, $mode, $data)
    {
        $o = DB::table("orders")
            ->where("site_id", $site)
            ->lockForUpdate()
            ->find($id);
        abort_unless($o, 404);
        Catalog::check(
            !$o->completed_at && $o->status !== "Cancelled",
            "Completed work is locked.",
        );
        if ($mode === "charge") {
            if ($data["category"] === "Contractor") {
                $c = DB::table("contractors")
                    ->where("site_id", $site)
                    ->lockForUpdate()
                    ->find($data["contractor_id"]);
                Catalog::check(
                    $c &&
                        $c->approval === "Approved" &&
                        $c->due >= Prevention::today() &&
                        $c->induction &&
                        $c->induction <= Prevention::today() &&
                        $c->insurance,
                    "Confirm contractor approval, insurance, induction and expiry.",
                );
            } else {
                unset($data["contractor_id"]);
            }
            DB::table("charges")->insert(
                $data + ["order_id" => $id, "actor" => $actor],
            );
        } else {
            Catalog::check(
                in_array($o->status, ["Open", "On hold"]) ||
                    ($mode === "suspend" && $o->status === "In progress"),
                "Pause the job before changing a permit.",
            );
            $q = DB::table("permits")
                ->where("order_id", $id)
                ->where("status", "!=", "Superseded");
            if ($mode === "prepare") {
                $q->update(["status" => "Superseded"]);
                DB::table("permits")->insert(
                    $data + ["order_id" => $id, "author" => $actor],
                );
            } else {
                $p = $q->first();
                Catalog::check(
                    $p && $p->id == $data["permit"],
                    "Permit changed. Refresh first.",
                );
                if ($mode === "issue") {
                    Catalog::check(
                        $p->author != $actor &&
                            $p->status === "Pending" &&
                            $p->valid_until >= Prevention::today(),
                        "A second manager must issue a current pending permit.",
                    );
                    $q->update(["issuer" => $actor, "status" => "Issued"]);
                } else {
                    Catalog::check(
                        $mode === "suspend" && $p->status === "Issued",
                        "Only issued permits can be suspended.",
                    );
                    Execution::stopAll($id);
                    if ($o->status === "In progress") {
                        DB::table("orders")
                            ->where("id", $id)
                            ->update(["status" => "On hold"]);
                    }
                    $q->update(["status" => "Suspended"]);
                }
            }
        }
        Catalog::log($site, "orders", $id, "Management · " . $mode);
    }
}
