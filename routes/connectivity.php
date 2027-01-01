<?php
use Illuminate\Support\Facades\{Route, DB};
use App\Execution;
Route::middleware("auth")->group(function () {
    Route::post("/connections/{id}/revoke", function (int $id) {
        DB::table("tokens")
            ->where(["user_id" => auth()->id(), "id" => $id])
            ->delete();
        return back();
    })->whereNumber("id");
    Route::post("/field/{site}/{id}", function (int $site, int $id) {
        $u = auth()->user();
        abort_unless(
            $u->role !== "Requester" && accessSites()->contains("id", $site),
            403,
        );
        $d = request()->validate([
            "owner" => "required|integer",
            "operation" => "required|uuid",
            "action" => "required|in:note,tick,file",
            "revision" => "required_if:action,tick|integer",
            "item" => "required_if:action,tick|integer",
            "done" => "required_if:action,tick|boolean",
            "file" => "required_if:action,file|image|max:2048",
        ]);
        abort_unless($u->id == $d["owner"], 403);
        $key = ["user_id" => $u->id, "operation" => $d["operation"]];
        $file = null;
        if ($d["action"] === "file") {
            $q = DB::table("orders")->where("site_id", $site);
            abort_unless(Execution::assigned($q, $u->id)->find($id), 403);
            if (!DB::table("field_receipts")->where($key)->exists()) {
                $file = Execution::validateFile()["file"];
            }
        }
        $save = fn() => DB::transaction(function () use (
            $d,
            $u,
            $site,
            $id,
            $key,
        ) {
            $o = Execution::assigned(
                DB::table("orders")->where("site_id", $site),
                $u->id,
            )
                ->lockForUpdate()
                ->find($id);
            abort_unless($o, 403);
            if (DB::table("field_receipts")->where($key)->exists()) {
                return response()->noContent();
            }
            abort_if($o->completed_at || $o->status === "Cancelled", 409);
            if ($d["action"] === "tick") {
                abort_unless(
                    DB::table("order_tasks")
                        ->where([
                            "order_id" => $id,
                            "id" => $d["item"],
                            "revision" => $d["revision"],
                        ])
                        ->exists(),
                    409,
                );
                App\Management::ready($id);
            }
            DB::table("field_receipts")->insert($key + ["order_id" => $id]);
            Execution::update($o, $u, $d["action"]);
            return response()->noContent();
        });
        return App\Uploads::during($file, "workorders", $save);
    })
        ->whereNumber(["site", "id"])
        ->middleware("throttle:60,1,field");
});
