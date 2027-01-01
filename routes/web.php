<?php
use App\Catalog as C;
use App\Execution;
use App\Workload;
use App\Prevention;
use Illuminate\Support\Facades\{Auth, DB, Route, Storage};

require __DIR__ . "/mcp.php";
require __DIR__ . "/connectivity.php";
require __DIR__ . "/oauth.php";
require __DIR__ . "/security.php";
Route::post("/logout", function () {
    if (auth()->check()) {
        App\Security::log("Signed out", auth()->id(), auth()->id());
    }
    Auth::logout();
    request()->session()->invalidate();
    request()->session()->regenerateToken();
    return redirect("/login");
});
Route::middleware("auth")->group(function () {
    require __DIR__ . "/assets.php";
    require __DIR__ . "/planning.php";
    require __DIR__ . "/stores.php";
    require __DIR__ . "/management.php";
    require __DIR__ . "/reports.php";
    require __DIR__ . "/exports.php";
    require __DIR__ . "/workspace.php";
    require __DIR__ . "/records.php";
    require __DIR__ . "/actions.php";
    Route::post("/correct/{site}/{type}/{id}", function (
        int $site,
        string $type,
        int $id,
    ) {
        abort_unless(
            accessSites()->contains("id", $site) &&
                in_array(auth()->user()->role, ["Admin", "Manager"]),
            403,
        );
        $reason = request()->validate(["reason" => "required|string|max:500"])[
            "reason"
        ];
        DB::transaction(function () use ($site, $type, $id, $reason) {
            $q = DB::table($type)->where(["site_id" => $site, "id" => $id]);
            $row = $q->lockForUpdate()->first();
            abort_unless($row, 404);
            if ($type === "orders") {
                App\Corrections::cancel($row, auth()->id(), $reason);
            } elseif ($type === "requests") {
                C::check(
                    $row->status === "Submitted",
                    "Only submitted requests can be rejected.",
                );
                $q->update(
                    App\Corrections::decision(
                        "Rejected",
                        auth()->id(),
                        $reason,
                    ),
                );
                C::log($site, $type, $id, "Rejected");
            } else {
                C::check($row->status === "Paused", "Pause this plan first.");
                $jobs = App\Corrections::unused($row)
                    ->orderBy("id")
                    ->limit(1000)
                    ->lockForUpdate()
                    ->get(["id"]);
                C::check(
                    $jobs->isNotEmpty() &&
                        $jobs->pluck("id")->all() === request("ids"),
                    "The jobs changed. Review the list again.",
                );
                App\Corrections::batch(
                    $row,
                    $jobs->pluck("id")->all(),
                    auth()->id(),
                    $reason,
                );
            }
        }, 3);
        return back()->with("flash", "Correction recorded");
    })
        ->whereNumber(["site", "id"])
        ->whereIn("type", ["orders", "requests", "plans"]);
    Route::get("/unused/{site}/{id}", function (int $site, int $id) {
        abort_unless(
            accessSites()->contains("id", $site) &&
                in_array(auth()->user()->role, ["Admin", "Manager"]),
            403,
        );
        $plan = DB::table("plans")
            ->where(["site_id" => $site, "status" => "Paused"])
            ->find($id);
        abort_unless($plan, 404);
        return App\Corrections::unused($plan)
            ->orderBy("id")
            ->limit(1000)
            ->get(["id", "due"]);
    })->whereNumber(["site", "id"]);
    Route::post("/generate/{site}", function (int $site) {
        abort_unless(
            accessSites()->contains("id", $site) &&
                in_array(Auth::user()->role, ["Admin", "Manager"]),
            403,
        );
        $count = Prevention::generate($site);
        return back()->with("flash", "Generated $count work orders");
    })->whereNumber("site");
    Route::delete("/upload/{table}/{id}", function (string $table, int $id) {
        DB::transaction(fn() => App\Uploads::remove($table, $id));
        return back()->with("flash", "Upload removed");
    })
        ->whereIn("table", [
            "documents",
            "order_files",
            "asset_photos",
            "requests",
        ])
        ->whereNumber("id");
    Route::get("/order-file/{id}", function (int $id) {
        $file = DB::table("order_files")->find($id);
        abort_unless($file, 404);
        $order = DB::table("orders")->find($file->order_id);
        abort_unless(accessSites()->contains("id", $order->site_id), 403);
        Execution::authorise($order, Auth::user());
        return Storage::download(
            $file->path,
            $file->original_name ?:
            "order-" .
                $file->id .
                "." .
                pathinfo($file->path, PATHINFO_EXTENSION),
        );
    })->whereNumber("id");
    Route::post("/execution/{site}/{id}/{action}", function (
        int $site,
        int $id,
        string $action,
    ) {
        abort_unless(accessSites()->contains("id", $site), 403);
        $file = null;
        if ($action === "file") {
            $order = DB::table("orders")->where("site_id", $site)->find($id);
            abort_unless($order, 404);
            Execution::authorise($order, Auth::user());
            $file = Execution::validateFile()["file"];
        }
        App\Uploads::during(
            $file,
            "workorders",
            fn() => DB::transaction(function () use ($site, $id, $action) {
                $order = DB::table("orders")
                    ->where("site_id", $site)
                    ->lockForUpdate()
                    ->find($id);
                abort_unless($order, 404);
                Execution::update($order, Auth::user(), $action);
            }),
        );
        return back();
    })->whereNumber(["site", "id"]);
    // Add a photo to a saved fault, for example when processing failed first time.
    Route::post("/fault-photo/{site}/{id}", function (int $site, int $id) {
        $u = auth()->user();
        abort_unless(accessSites()->contains("id", $site), 403);
        $open = fn() => DB::table("requests")
            ->where(["site_id" => $site, "id" => $id, "status" => "Submitted"])
            ->whereNull("path")
            ->when(
                !in_array($u->role, ["Admin", "Manager"]),
                fn($q) => $q->where("reporter", $u->id),
            );
        abort_unless($open()->exists(), 404);
        $photo = request()->validate([
            "photo" => "required|image|mimes:jpg,jpeg,webp,png|max:24576",
        ])["photo"];
        App\Uploads::during(
            $photo,
            "photos",
            fn() => DB::transaction(function () use (
                $open,
                $photo,
                $site,
                $id,
            ) {
                C::check(
                    $open()->lockForUpdate()->first(),
                    "This fault changed. Refresh and check it.",
                );
                $open()->update(App\Uploads::store($photo, "photos"));
                C::log($site, "requests", $id, "Photo added");
            }),
        );
        return back()->with("flash", "Photo added");
    })->whereNumber(["site", "id"]);
    Route::post("/ack/{site}", function (int $site) {
        abort_unless(accessSites()->contains("id", $site), 403);
        DB::table("requests")
            ->where(["site_id" => $site, "reporter" => auth()->id()])
            ->whereIn(
                "id",
                request()->validate([
                    "ids" => "required|array|max:40",
                    "ids.*" => "integer",
                ])["ids"],
            )
            ->update(["unread" => false]);
        return back();
    });
    Route::get("/image/{kind}/{id}", function (string $kind, int $id) {
        $file = DB::table($kind)->find($id);
        abort_unless($file && $file->path, 404);
        if ($kind === "order_files") {
            $order = DB::table("orders")->find($file->order_id);
            Execution::authorise($order, auth()->user());
            $site = $order->site_id;
        } else {
            abort_if(
                auth()->user()->role === "Requester" &&
                    $file->reporter !== auth()->id(),
                403,
            );
            $site = $file->site_id;
        }
        abort_unless(
            accessSites()->contains("id", $site) &&
                in_array(Storage::mimeType($file->path), [
                    "image/jpeg",
                    "image/png",
                    "image/webp",
                ]),
            403,
        );
        return Storage::response($file->path);
    })
        ->whereIn("kind", ["requests", "order_files"])
        ->whereNumber("id");
    Route::get(
        "/lookup/{site}/{type}",
        fn(int $site, string $type) => App\Register::lookup($site, $type),
    )
        ->whereNumber("site")
        ->whereIn("type", ["assets", "parts"]);
    Route::post("/session/continue", fn() => response()->noContent());
    Route::get("/alerts/{site}", function (int $site) {
        abort_unless(accessSites()->contains("id", $site), 403);
        return response()
            ->json(
                Workload::alerts($site, auth()->user()) + [
                    "remaining" => max(
                        0,
                        session("interactive_at", time()) +
                            config("session.lifetime") * 60 -
                            time(),
                    ),
                ],
            )
            ->header("Cache-Control", "private, no-store");
    })->whereNumber("site");
    Route::get("/performance/{site}", function (int $site) {
        abort_unless(accessSites()->contains("id", $site), 403);
        $data = request()->validate([
            "from" => "required|date_format:Y-m-d",
            "to" =>
                "required|date_format:Y-m-d|after_or_equal:from|before_or_equal:" .
                App\Prevention::today(),
            "asset" => "nullable|integer",
            "batch" => "integer|min:1|max:10000000",
        ]);
        return Workload::period(
            $site,
            auth()->user(),
            $data["from"],
            $data["to"],
            $data["asset"] ?? null,
        );
    })->whereNumber("site");
    Route::get("/document/{id}", function ($id) {
        $d = DB::table("documents")->find($id);
        abort_unless(
            $d &&
                accessSites()->contains("id", $d->site_id) &&
                Auth::user()->role != "Requester",
            403,
        );
        return Storage::download(
            $d->path,
            $d->original_name ?:
            "document-" . $d->id . "." . pathinfo($d->path, PATHINFO_EXTENSION),
        );
    })->whereNumber("id");
});
