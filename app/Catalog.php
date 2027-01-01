<?php
namespace App;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class Catalog
{
    const FIELDS = [
        "orders" =>
            "name asset_id? kind priority assignee? due project_id? estimate? notes?",
        "requests" => "name asset_id? priority notes?",
        "assets" =>
            "name location_id? parent_id? category? serial? manufacturer? model? criticality condition? status commissioned? retired? warranty_provider? warranty_until? purchase_cost? replacement_cost? replace_on? specifications? notes?",
        "locations" => "name notes?",
        "procedures" => "name steps estimate? notes?",
        "triggers" =>
            "name asset_id meter unit threshold step? procedure_id? assignee? status notes?",
        "plans" =>
            "name asset_id procedure_id? cadence frequency interval_unit lead_days due assignee? status notes?",
        "inspections" => "name asset_id status notes?",
        "readings" => "name asset_id reading unit",
        "downtime" =>
            "name asset_id classification cause started ended? notes?",
        "documents" => "name asset_id? file notes?",
        "parts" =>
            "name sku bin? minimum price unit? reorder? supplier_id? notes?",
        "movements" => "part_id amount job_id? notes",
        "suppliers" => "name contact? notes?",
        "purchases" => "name supplier_id part_id units due notes?",
        "projects" => "name due budget status notes?",
        "contractors" =>
            "name contact due approval induction? insurance? notes?",
        "competencies" => "name assignee due notes?",
        "calibrations" => "name asset_id due status notes?",
        "certificates" => "name asset_id? due notes?",
        "sites" => "name",
        "users" => "name email password role",
    ];
    const LINKS = [
        "procedure_id" => "procedures",
        "asset_id" => "assets",
        "parent_id" => "assets",
        "location_id" => "locations",
        "job_id" => "orders",
        "part_id" => "parts",
        "supplier_id" => "suppliers",
        "project_id" => "projects",
        "assignee" => "users",
    ];
    const OPTIONS = [
        "approval" => "Pending,Approved,Suspended",
        "classification" => "Unplanned,Planned,Unclassified",
        "cause" =>
            "Mechanical,Electrical,Controls,Utilities,Materials,Operator,Changeover,Other,Unspecified",
        "cadence" => "Fixed,Floating",
        "interval_unit" => "Days,Months",
        "triggers" => "Active,Paused",
        "kind" => "Reactive,Preventative,Inspection,Installation,Improvement",
        "priority" => "Normal,High,Emergency,Low",
        "criticality" => "Normal,High,Critical,Low",
        "assets" =>
            "Operational,Under maintenance,Out of service,In storage,Awaiting installation,Retired",
        "condition" => "Excellent,Good,Fair,Poor,Failed",
        "calibrations" => "Pass,Fail",
        "inspections" => "Pass,Fail",
        "plans" => "Active,Paused",
        "projects" => "Active,Planned,Completed",
        "role" => "Engineer,Manager,Requester,Admin",
    ];
    static function allowed($role)
    {
        return match ($role) {
            "Admin" => array_keys(self::FIELDS),
            "Manager" => array_diff(array_keys(self::FIELDS), [
                "sites",
                "users",
            ]),
            "Engineer" => [
                "orders",
                "requests",
                "inspections",
                "readings",
                "downtime",
                "documents",
            ],
            default => ["requests"],
        };
    }
    static function validate($t, $site, $id = null)
    {
        $rules = [];
        foreach (explode(" ", self::FIELDS[$t]) as $raw) {
            $key = rtrim($raw, "?");
            if ($id && $key == "file") {
                continue;
            }
            $opts = self::OPTIONS[$key == "status" ? $t : $key] ?? null;
            if (isset(self::LINKS[$key])) {
                $table = self::LINKS[$key];
                $rule =
                    $key == "assignee"
                        ? Rule::exists("memberships", "user_id")->where(
                            "site_id",
                            $site,
                        )
                        : Rule::exists($table, "id")->where("site_id", $site);
                $checks = ["integer", $rule];
            } elseif ($opts) {
                $checks = [Rule::in(explode(",", $opts))];
            } else {
                $checks = explode(
                    "|",
                    match ($key) {
                        "specifications" => "array|max:50",
                        "induction",
                        "commissioned",
                        "retired",
                        "replace_on",
                        "warranty_until"
                            => "date_format:Y-m-d",
                        "due" => "date_format:Y-m-d|before:2100-01-01",
                        "started"
                            => "date_format:Y-m-d\TH:i|before_or_equal:now",
                        "ended"
                            => "date_format:Y-m-d\TH:i|after:started|before_or_equal:now",
                        "file" => "file|mimes:pdf,jpg,png,txt|max:10240",
                        "reorder",
                        "frequency",
                        "units"
                            => "integer|min:1|max:10000",
                        "lead_days", "minimum" => "integer|min:0|max:10000",
                        "purchase_cost",
                        "replacement_cost",
                        "price",
                        "budget"
                            => "decimal:0,2|min:0|max:999999999",
                        "amount" => "integer|min:-1000000|max:1000000|not_in:0",
                        "reading",
                        "threshold"
                            => "numeric|between:-1000000000000,1000000000000",
                        "step" => "numeric|min:0.000001|max:1000000000000",
                        "steps" => "string|max:10000",
                        "estimate" => "decimal:0,2|min:0|max:99999",
                        "password" => "string|min:12|max:72",
                        "email" => "email|unique:users,email",
                        "notes" => "string|max:5000",
                        default => "string|max:200",
                    },
                );
            }
            $rules[$key] = [
                str_ends_with($raw, "?") ? "nullable" : "required",
                ...$checks,
            ];
        }
        if ($t === "assets") {
            $rules["specifications.*"] = "required|string|max:500";
        }
        if ($t === "downtime") {
            $preserve = [];
            $zone = DB::table("organisation")->value("timezone");
            $prior = $id
                ? DB::table("downtime")->where("site_id", $site)->find($id)
                : null;
            foreach (["started", "ended"] as $key) {
                if (!request()->filled($key)) {
                    continue;
                }
                $raw = request($key);
                self::check(
                    is_string($raw) &&
                        preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $raw),
                    "Choose a local date and time.",
                );
                $local = \DateTimeImmutable::createFromFormat(
                    "!Y-m-d\TH:i",
                    $raw,
                    new \DateTimeZone($zone),
                );
                self::check(
                    $local && $local->format("Y-m-d\TH:i") === $raw,
                    "Invalid local time. Check daylight saving changes.",
                );
                if ($prior && $prior->$key) {
                    $old = new \DateTimeImmutable($prior->$key)->setTimezone(
                        new \DateTimeZone($zone),
                    );
                    if ($old->format("Y-m-d\TH:i") === $raw) {
                        $local = $old;
                        $preserve[$key] = $old
                            ->setTimezone(new \DateTimeZone("UTC"))
                            ->format("Y-m-d\TH:i:s.uP");
                    }
                }
                request()->merge([
                    $key => $local
                        ->setTimezone(new \DateTimeZone("UTC"))
                        ->format("Y-m-d\TH:i"),
                ]);
            }
        }
        $data = request()->validate($rules);
        if ($t === "downtime") {
            $data = $preserve + $data;
        }
        if ($t === "procedures") {
            self::check(
                count(preg_split("/\R/u", $data["steps"])) <= 100,
                "Limit procedures to 100 lines.",
            );
        }
        if ($t === "plans") {
            if ($data["interval_unit"] === "Months") {
                self::check(
                    $data["frequency"] <= 120,
                    "Maximum interval is 120 months.",
                );
            }
            if ($data["cadence"] === "Floating") {
                self::check(
                    $data["lead_days"] <
                        ($data["interval_unit"] === "Months" ? 28 : 1) *
                            $data["frequency"],
                    "The lead time must be shorter than the floating interval.",
                );
            }
        }
        if ($t === "assets") {
            foreach ($data["specifications"] ?? [] as $key => $value) {
                self::check(
                    is_string($key) &&
                        mb_strlen($key) <= 80 &&
                        trim($key) !== "",
                    "Enter a short field name.",
                );
            }
            if (array_key_exists("specifications", $data)) {
                $data["specifications"] = json_encode(
                    (object) $data["specifications"],
                    JSON_THROW_ON_ERROR,
                );
            }
        }
        return $data;
    }
    static function check($ok, $message)
    {
        if (!$ok) {
            throw ValidationException::withMessages(["record" => $message]);
        }
    }
    static function diff($old, $fields)
    {
        $changes = [];
        foreach ($fields as $k => $v) {
            if (
                in_array($k, [
                    "site_id",
                    "password",
                    "path",
                    "booking_version",
                    "edit_version",
                    "mfa_key",
                    "recovery",
                ])
            ) {
                continue;
            }
            $before = $old->$k ?? null;
            if (
                $k === "specifications" &&
                json_decode($before ?? "{}") == json_decode($v ?? "{}")
            ) {
                continue;
            }
            if (
                in_array($k, ["started", "ended"]) &&
                $before &&
                $v &&
                strtotime($before) === strtotime($v)
            ) {
                continue;
            }
            if ($before !== $v && (string) $before !== (string) $v) {
                $changes[] =
                    $k .
                    " " .
                    json_encode($before, JSON_UNESCAPED_UNICODE) .
                    " → " .
                    json_encode($v, JSON_UNESCAPED_UNICODE);
            }
        }
        return $changes
            ? "Updated · " . implode(" · ", $changes)
            : "Saved without field changes";
    }
    static function log($site, $entity, $record, $action)
    {
        DB::table("events")->insert(
            compact("entity", "record", "action") + [
                "site_id" => $site,
                "actor" => auth()->id(),
            ],
        );
    }
    static function eligible($site, $id)
    {
        return DB::table("users")
            ->join("memberships", "user_id", "=", "users.id")
            ->where(["user_id" => $id, "site_id" => $site, "active" => true])
            ->where("role", "!=", "Requester")
            ->lockForUpdate()
            ->first() !== null;
    }
    static function move($data)
    {
        if (isset($data["job_id"])) {
            $job = DB::table("orders")
                ->where("site_id", $data["site_id"])
                ->lockForUpdate()
                ->find($data["job_id"]);
            self::check(
                $job &&
                    !$job->completed_at &&
                    in_array($job->status, ["Open", "On hold", "In progress"]),
                "Choose an unfinished order.",
            );
        }
        $part = DB::table("parts")->lockForUpdate()->find($data["part_id"]);
        self::check(
            $part && $part->site_id == $data["site_id"],
            "Invalid part.",
        );
        if ($data["amount"] < 0) {
            $holds = DB::table("reservations")->where("part_id", $part->id);
            if (isset($data["job_id"])) {
                $own = (clone $holds)->where("job_id", $data["job_id"]);
                $remaining = (int) $own->value("units") + $data["amount"];
                if ($remaining > 0) {
                    $own->update(["units" => $remaining]);
                } else {
                    $own->delete();
                }
            }
            self::check(
                $part->quantity + $data["amount"] >= $holds->sum("units"),
                "Insufficient stock available. Check reservations.",
            );
        }
        DB::table("parts")
            ->where("id", $part->id)
            ->increment("quantity", $data["amount"]);
        return DB::table("movements")->insertGetId(
            $data + ["price" => $part->price],
        );
    }
    static function generate()
    {
        return Prevention::generate();
    }
}
