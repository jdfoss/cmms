<?php
namespace App;
use Illuminate\Support\Facades\DB;
class Assets
{
    static function lock(int $site): void
    {
        DB::select("select pg_advisory_xact_lock(?)", [$site]);
    }
    static function lifecycle($site, $id, &$data)
    {
        $old = $id
            ? DB::table("assets")
                ->where("site_id", $site)
                ->lockForUpdate()
                ->find($id)
            : null;
        abort_if($id && !$old, 404);
        $notes = [];
        if ($old) {
            foreach (
                [
                    "status",
                    "condition",
                    "location_id",
                    "parent_id",
                    "criticality",
                ]
                as $field
            ) {
                if (
                    array_key_exists($field, $data) &&
                    $old->$field != $data[$field]
                ) {
                    $notes[] =
                        str_replace("_id", "", $field) .
                        " " .
                        ($old->$field ?? "none") .
                        " → " .
                        ($data[$field] ?? "none");
                }
            }
        }
        if (($data["status"] ?? null) === "Retired") {
            $data["retired"] ??= $old?->retired ?? Prevention::today();
            Catalog::check(
                $data["retired"] <= Prevention::today() &&
                    $data["retired"] >=
                        ($data["commissioned"] ?? ($old?->commissioned ?? "")),
                "Check commissioning and retirement dates.",
            );
            if ($old) {
                DB::table("plans")
                    ->where("asset_id", $id)
                    ->orderBy("id")
                    ->lockForUpdate()
                    ->get(["id"]);
                Catalog::check(
                    !DB::table("orders")
                        ->where("asset_id", $id)
                        ->whereNull("completed_at")
                        ->where("status", "!=", "Cancelled")
                        ->exists(),
                    "Complete outstanding work before retiring this asset.",
                );
                DB::table("plans")
                    ->where("asset_id", $id)
                    ->update(["status" => "Paused"]);
                DB::table("triggers")
                    ->where("asset_id", $id)
                    ->update(["status" => "Paused"]);
            }
        } elseif (isset($data["status"])) {
            $data["retired"] = null;
        }
        return implode(", ", $notes);
    }
    static function related($site, $ids, $manager, $allowed)
    {
        $out = [];
        $out["previous"] = [];
        if ($allowed->count() > 1) {
            foreach (
                [
                    "orders",
                    "requests",
                    "readings",
                    "downtime",
                    "inspections",
                    "calibrations",
                ]
                as $t
            ) {
                $q = DB::table($t)
                    ->whereIn("site_id", $allowed)
                    ->where("site_id", "!=", $site)
                    ->whereIn("asset_id", $ids);
                if (!$manager && $t === "orders") {
                    $q->where("assignee", auth()->id());
                }
                foreach ($q->get() as $row) {
                    unset($row->cost);
                    $row->source = $t;
                    $out["previous"][] = $row;
                }
            }
        }
        $out["photos"] = DB::table("asset_photos")
            ->whereIn("asset_id", $ids)
            ->get(["id", "asset_id", "caption", "created_at"]);
        $out["bom"] = DB::table("asset_parts")
            ->whereIn("asset_id", $ids)
            ->get();
        if ($manager) {
            $out["claims"] = DB::table("warranty_claims")
                ->whereIn("site_id", $allowed)
                ->whereIn("asset_id", $ids)
                ->latest("id")
                ->get();
            $out["audit"] = DB::table("events")
                ->whereIn("site_id", $allowed)
                ->where("entity", "assets")
                ->whereIn("record", $ids)
                ->latest("id")
                ->get();
        }
        return $out;
    }
}
