<?php
use App\Planning;
use Illuminate\Support\Facades\{DB, Route};
Route::post("/planning/{site}", function (int $site) {
    abort_unless(
        accessSites()->contains("id", $site) &&
            in_array(auth()->user()->role, ["Admin", "Manager"]),
        403,
    );
    $mode = request()->validate([
        "mode" => "required|in:week,exception,reset,book,clear",
    ])["mode"];
    $order = ["order" => "required|integer", "version" => "required|integer"];
    $date = "required|date_format:Y-m-d|after:1999-12-31|before:2100-01-01";
    $range = ["from" => $date, "to" => $date . "|after_or_equal:from"];
    $start = "required|integer|between:0,1439";
    $end = "required|integer|between:0,1440";
    $rules = match ($mode) {
        "clear" => $order,
        "book" => $order + [
            "day" => $date,
            "start" => $start,
            "minutes" => "required|integer|between:1,1440",
        ],
        "week" => [
            "week" => "required|array|list|size:7",
            "week.*.start" => $start,
            "week.*.end" => $end,
            "week.*.off" => "required|boolean",
        ],
        "exception" => $range + [
            "reason" => "required|in:Leave,Training,Unavailable,Shift",
            "start" => $start,
            "end" => $end,
        ],
        "reset" => $range,
    };
    if ($mode !== "clear") {
        $rules["worker"] = "required|integer";
    }
    $data = request()->validate($rules) + ["mode" => $mode];
    DB::transaction(function () use ($site, $mode, $data) {
        // Serialize planner writes across sites. An engineer can work at several sites.
        DB::select("select pg_advisory_xact_lock(505,1)");
        if (in_array($mode, ["book", "clear"])) {
            Planning::book($site, $data);
        } else {
            Planning::shifts($site, $data);
        }
    });
    return back()->with("flash", "Planner updated");
})->whereNumber("site");
