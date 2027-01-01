<?php
use Illuminate\Support\Facades\{DB, Route};
Route::post("/management/{site}/{id}/{mode}", function (
    int $site,
    int $id,
    string $mode,
) {
    abort_unless(
        accessSites()->contains("id", $site) &&
            in_array(auth()->user()->role, ["Manager", "Admin"]),
        403,
    );
    $rules = match ($mode) {
        "charge" => [
            "category" =>
                "required|in:Labour,Overtime,Contractor,Hire,Travel,Consumables,Other",
            "description" => "required|string|max:300",
            "quantity" => "required|decimal:0,2|min:0.01|max:999999",
            "rate" => "required|decimal:0,2|min:0|max:9999999",
            "contractor_id" =>
                "nullable|required_if:category,Contractor|integer",
        ],
        "prepare" => [
            "hazards" => "required|string|max:2000",
            "controls" => "required|string|max:2000",
            "ppe" => "required|string|max:500",
            "isolation" => "required|string|max:2000",
            "valid_until" =>
                "required|date_format:Y-m-d|after_or_equal:" .
                App\Prevention::today(),
        ],
        "issue", "suspend" => ["permit" => "required|integer"],
        default => abort(404),
    };
    $data = request()->validate($rules);
    DB::transaction(
        fn() => App\Management::apply($site, $id, auth()->id(), $mode, $data),
    );
    return back()->with("flash", "Work order updated");
})->whereNumber(["site", "id"]);
