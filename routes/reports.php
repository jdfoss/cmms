<?php
use Illuminate\Support\Facades\{DB, Route};
use Illuminate\Validation\Rule;
Route::post("/reports/{site}", function (int $site) {
    abort_unless(
        accessSites()->contains("id", $site) &&
            auth()->user()->role !== "Requester",
        403,
    );
    $key = ["user_id" => auth()->id(), "site_id" => $site];
    if (request()->filled("remove")) {
        $d = request()->validate(["remove" => "required|integer"]);
        DB::table("report_filters")
            ->where($key)
            ->where("id", $d["remove"])
            ->delete();
    } else {
        $d = request()->validate([
            "name" => "required|string|max:80",
            "date_from" => "required|date_format:Y-m-d",
            "date_to" =>
                "required|date_format:Y-m-d|after_or_equal:date_from|before_or_equal:" .
                App\Prevention::today(),
            "asset_id" => [
                "nullable",
                "integer",
                Rule::exists("assets", "id")->where("site_id", $site),
            ],
        ]);
        DB::table("report_filters")->upsert(
            [$key + $d],
            ["user_id", "site_id", "name"],
            ["date_from", "date_to", "asset_id"],
        );
    }
    return back();
})->whereNumber("site");
