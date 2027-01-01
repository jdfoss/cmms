<?php
use App\Assets;
use App\Catalog as C;
use Illuminate\Support\Facades\{DB, Route, Storage};
use Illuminate\Validation\Rule;

Route::get("/photo/{id}", function (int $id) {
    $photo = DB::table("asset_photos")
        ->join("assets", "assets.id", "=", "asset_id")
        ->where("asset_photos.id", $id)
        ->first();
    abort_unless(
        $photo &&
            auth()->user()->role !== "Requester" &&
            accessSites()->contains("id", $photo->site_id),
        403,
    );
    return Storage::response($photo->path, null, [
        "Cache-Control" => "private, no-store",
        "X-Content-Type-Options" => "nosniff",
    ]);
})->whereNumber("id");

Route::post("/assets/{site}/{operation}", function (
    int $site,
    string $operation,
) {
    $sites = accessSites();
    abort_unless(
        in_array(auth()->user()->role, ["Admin", "Manager"]) &&
            $sites->contains("id", $site),
        403,
    );
    $file = null;
    if ($operation === "photo") {
        $file = request()->validate([
            "file" => "required|image|mimes:png,jpg,jpeg,webp|max:24576",
        ])["file"];
    }
    $save = fn() => DB::transaction(function () use (
        $site,
        $operation,
        $sites,
    ) {
        Assets::lock($site);
        if ($operation === "import") {
            App\AssetImport::run($site);
            return;
        }
        $all = $operation === "bulk" && request()->filled("snapshot");
        if ($all) {
            $matches = App\Register::scope(
                DB::table("assets")->where("site_id", $site),
                "assets",
                $site,
            );
            $assets = (clone $matches)
                ->orderBy("id")
                ->lockForUpdate()
                ->get([
                    "id",
                    "edit_version",
                    "status",
                    "criticality",
                    "condition",
                    "location_id",
                    "category",
                ]);
            C::check(
                App\Register::snapshot($matches) === request("snapshot"),
                "Selection changed. Reload and review your selection.",
            );
        } else {
            $ids = request()->validate([
                "ids" => "required|array|min:1|max:500",
                "ids.*" => "required|integer|distinct",
            ])["ids"];
            $assets = DB::table("assets")
                ->where("site_id", $site)
                ->whereIn("id", $ids)
                ->lockForUpdate()
                ->get();
            abort_unless($assets->count() === count($ids), 403);
        }
        if ($operation === "bulk") {
            if (!$all) {
                foreach ($assets as $asset) {
                    C::check(
                        $asset->edit_version ===
                            request()->integer("versions." . $asset->id),
                        "Asset changed. Reload and review your selection.",
                    );
                }
            }
            $field = request()->validate([
                "field" =>
                    "required|in:status,criticality,condition,location_id,category",
            ])["field"];
            $rule = match ($field) {
                "category" => ["string", "max:200"],
                "location_id" => Rule::exists("locations", "id")->where(
                    "site_id",
                    $site,
                ),
                default => Rule::in(
                    explode(
                        ",",
                        C::OPTIONS[$field === "status" ? "assets" : $field],
                    ),
                ),
            };
            $v = request()->validate([
                "value" => ["required", ...is_array($rule) ? $rule : [$rule]],
            ])["value"];
            foreach ($assets as $a) {
                $d = [$field => $v];
                $msg = Assets::lifecycle($site, $a->id, $d);
                DB::table("assets")->where("id", $a->id)->update($d);
                C::log(
                    $site,
                    "assets",
                    $a->id,
                    ($msg ? $msg . " · " : "") . C::diff($a, $d),
                );
            }
            return;
        }
        abort_unless(count($ids) === 1, 422);
        $id = $assets->first()->id;
        switch ($operation) {
            case "transfer":
                $d = request()->validate([
                    "destination" => "required|integer",
                    "reason" => "required|string|max:500",
                ]);
                $dest = (int) $d["destination"];
                abort_unless(
                    $sites->contains("id", $dest) && $dest !== $site,
                    403,
                );
                C::check(
                    !DB::table("assets")->where("parent_id", $id)->exists(),
                    "Detach child assets before moving this assembly.",
                );
                DB::table("plans")
                    ->where("asset_id", $id)
                    ->orderBy("id")
                    ->lockForUpdate()
                    ->get(["id"]);
                C::check(
                    !DB::table("orders")
                        ->where("asset_id", $id)
                        ->whereNull("completed_at")
                        ->where("status", "!=", "Cancelled")
                        ->exists() &&
                        !DB::table("requests")
                            ->where("asset_id", $id)
                            ->where("status", "Submitted")
                            ->exists(),
                    "Finish outstanding work and triage pending faults first.",
                );
                DB::table("plans")
                    ->where("asset_id", $id)
                    ->update(["status" => "Paused"]);
                DB::table("triggers")
                    ->where("asset_id", $id)
                    ->update(["status" => "Paused"]);
                DB::table("asset_parts")->where("asset_id", $id)->delete();
                DB::table("assets")
                    ->where("id", $id)
                    ->update([
                        "site_id" => $dest,
                        "location_id" => null,
                        "parent_id" => null,
                    ]);
                $msg = "Transfer $site → $dest · " . $d["reason"];
                C::log($dest, "assets", $id, $msg);
                break;
            case "photo":
                $d = request()->validate([
                    "file" =>
                        "required|image|mimes:png,jpg,jpeg,webp|max:24576",
                    "caption" => "required|string|max:150",
                ]);
                $stored = App\Uploads::store($d["file"], "photos");
                $path = $stored["path"];
                C::check($path, "Unable to save image.");
                DB::table("asset_photos")->insert([
                    "asset_id" => $id,
                    "path" => $path,
                    "original_name" => $stored["original_name"],
                    "caption" => $d["caption"],
                ]);
                $msg = "Photograph added";
                break;
            case "part":
                $d = request()->validate([
                    "part_id" => [
                        "required",
                        "integer",
                        Rule::exists("parts", "id")->where("site_id", $site),
                    ],
                    "units" => "required|integer|min:0|max:100000",
                ]);
                $key = ["asset_id" => $id, "part_id" => $d["part_id"]];
                if ($d["units"] == 0) {
                    DB::table("asset_parts")->where($key)->delete();
                } else {
                    DB::table("asset_parts")->updateOrInsert($key, [
                        "units" => $d["units"],
                    ]);
                }
                $msg = "Part " . $d["part_id"] . " · required " . $d["units"];
                break;
            case "claim":
                $d = request()->validate(["name" => "required|string|max:500"]);
                DB::table("warranty_claims")->insert(
                    $d + ["asset_id" => $id, "site_id" => $site],
                );
                $msg = "Warranty claim opened";
                break;
            case "resolve":
                $d = request()->validate([
                    "claim" => "required|integer",
                    "result" => "required|in:Accepted,Rejected",
                ]);
                abort_unless(
                    DB::table("warranty_claims")
                        ->where([
                            "asset_id" => $id,
                            "status" => "Open",
                            "id" => $d["claim"],
                        ])
                        ->whereIn("site_id", $sites->pluck("id"))
                        ->update(["status" => $d["result"]]),
                    403,
                );
                $msg = "Warranty claim " . $d["result"];
                break;
            default:
                abort(404);
        }
        C::log($site, "assets", $id, $msg);
    });
    App\Uploads::during($file, "photos", $save);
    return back()->with("flash", "Saved");
})->whereNumber("site");

Route::get("/asset/{id}", function (int $id) {
    $a = DB::table("assets")->find($id);
    abort_unless($a && accessSites()->contains("id", $a->site_id), 404);
    return redirect("/?site=" . $a->site_id . "&asset=" . $id);
})->whereNumber("id");
