<?php
namespace App;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\{Rule, ValidationException};

/**
 * Imports the columns written by the asset export. Reference columns only link
 * rows inside one file. Imported assets always receive new AST numbers.
 */
final class AssetImport
{
    const LIMIT = 5000;
    const COLUMNS = [
        "reference",
        "name",
        "category",
        "manufacturer",
        "model",
        "serial",
        "criticality",
        "condition",
        "status",
        "location",
        "parent_reference",
        "commissioned",
        "warranty_until",
        "purchase_cost",
        "replacement_cost",
        "notes",
    ];

    /** Runs in the caller's transaction while it holds the site asset lock. */
    static function run(int $site): void
    {
        $input = request()->validate([
            "rows" => "required|array|min:1|max:" . self::LIMIT,
            "duplicates" => "nullable|in:skip,add",
        ]);
        $rows = $input["rows"];
        $mode = $input["duplicates"] ?? null;
        $rules = self::rules();
        $references = [];
        $serials = DB::table("assets")
            ->where("site_id", $site)
            ->whereNotNull("serial")
            ->pluck("id", "serial")
            ->mapWithKeys(fn($id, $s) => [mb_strtolower($s) => $id])
            ->all();
        $known = self::registered($site);
        $present = [];
        $clash = null;
        foreach ($rows as $i => $row) {
            $line = "Row " . ((int) $i + 2) . " · ";
            Catalog::check(
                is_array($row) && !array_diff_key($row, $rules),
                $line . "Unknown columns.",
            );
            $row = array_map(fn($v) => $v === "" ? null : $v, $row);
            $row["criticality"] ??= "Normal";
            $row["status"] ??= "Operational";
            $check = validator($row, $rules, self::MESSAGES);
            Catalog::check(!$check->fails(), $line . $check->errors()->first());
            $rows[$i] = $row =
                $check->validated() + array_fill_keys(self::COLUMNS, null);
            if ($row["serial"] !== null) {
                $key = mb_strtolower($row["serial"]);
                $match = $serials[$key] ?? null;
                Catalog::check(
                    $match !== "file",
                    $line .
                        "Serial already used in this file: " .
                        $row["serial"],
                );
                if ($match) {
                    $present[$i] = $match;
                    $clash ??=
                        $line . "Serial already registered: " . $row["serial"];
                }
                $serials[$key] = "file";
            } elseif (isset($known[($key = self::identity($row))])) {
                $present[$i] = $known[$key];
            }
            if ($row["reference"] !== null) {
                $key = self::reference($row["reference"]);
                Catalog::check(
                    !isset($references[$key]),
                    $line . "Repeated reference " . $row["reference"] . ".",
                );
                $references[$key] = $i;
            }
        }
        $parents = self::parents($rows, $references);
        if ($present && ($mode === null || ($mode === "add" && $clash))) {
            $first = array_key_first($present);
            throw ValidationException::withMessages([
                $mode === null ? "duplicates" : "record" =>
                    $mode === "add"
                        ? $clash . ". A serial number can only be used once."
                        : count($present) .
                            (count($present) === 1
                                ? " row matches an asset"
                                : " rows match assets") .
                            " already at this site by " .
                            "serial number, or by name and location. First: row " .
                            ((int) $first + 2) .
                            ", " .
                            $rows[$first]["name"] .
                            " (AST-" .
                            str_pad(
                                (string) $present[$first],
                                4,
                                "0",
                                STR_PAD_LEFT,
                            ) .
                            "). Nothing has been imported yet.",
            ]);
        }
        $created = $mode === "skip" ? $present : [];
        $rows = array_diff_key($rows, $created);
        Catalog::check(
            $rows,
            "Every asset in this file is already registered.",
        );
        $locations = self::locations($site, $rows);
        $fresh = [];
        foreach ($rows as $i => $row) {
            $data = array_diff_key(
                $row,
                array_flip(["reference", "parent_reference", "location"]),
            );
            $data["location_id"] =
                $row["location"] === null
                    ? null
                    : $locations[mb_strtolower($row["location"])];
            Assets::lifecycle($site, null, $data);
            $created[$i] = $fresh[] = DB::table("assets")->insertGetId(
                $data + ["site_id" => $site],
            );
        }
        foreach (array_intersect_key($parents, $rows) as $i => $parent) {
            DB::table("assets")
                ->where("id", $created[$i])
                ->update(["parent_id" => $created[$parent]]);
        }
        foreach (array_chunk($fresh, 500) as $ids) {
            DB::table("events")->insert(
                array_map(
                    fn($id) => [
                        "site_id" => $site,
                        "entity" => "assets",
                        "record" => $id,
                        "action" => "Imported",
                        "actor" => auth()->id(),
                    ],
                    $ids,
                ),
            );
        }
    }

    const MESSAGES = [
        "date_format" =>
            "The :attribute is not a date this import understands. Use 2024-02-01 or 01/02/2024.",
        "decimal" =>
            "The :attribute must be a number with up to two decimal places, such as 1250.00.",
        "in" => "The :attribute is not one of the choices in the asset form.",
    ];

    // Registered assets that can only be told apart by name and location.
    private static function registered(int $site): array
    {
        return DB::table("assets")
            ->leftJoin("locations", "locations.id", "=", "location_id")
            ->where("assets.site_id", $site)
            ->orderByDesc("assets.id")
            ->get(["assets.id", "assets.name", "locations.name as location"])
            ->mapWithKeys(fn($a) => [self::identity((array) $a) => $a->id])
            ->all();
    }

    private static function identity(array $row): string
    {
        return mb_strtolower(
            trim($row["name"]) . "\0" . trim((string) $row["location"]),
        );
    }

    private static function rules(): array
    {
        $text = "nullable|string|max:200";
        $date = "nullable|date_format:Y-m-d";
        $money = "nullable|decimal:0,2|min:0|max:999999999";
        $options = fn($key) => Rule::in(explode(",", Catalog::OPTIONS[$key]));
        return [
            "reference" => "nullable|string|max:40",
            "name" => "required|string|max:200",
            "category" => $text,
            "manufacturer" => $text,
            "model" => $text,
            "serial" => $text,
            "criticality" => ["required", $options("criticality")],
            "condition" => ["nullable", $options("condition")],
            "status" => ["required", $options("assets")],
            "location" => $text,
            "parent_reference" => "nullable|string|max:40",
            "commissioned" => $date,
            "warranty_until" => $date,
            "purchase_cost" => $money,
            "replacement_cost" => $money,
            "notes" => "nullable|string|max:5000",
        ];
    }

    private static function reference(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    // Row index of each parent. Rejects missing parents and loops.
    private static function parents(array $rows, array $references): array
    {
        $parents = [];
        foreach ($rows as $i => $row) {
            if ($row["parent_reference"] === null) {
                continue;
            }
            $key = self::reference($row["parent_reference"]);
            Catalog::check(
                isset($references[$key]),
                "Row " .
                    ((int) $i + 2) .
                    " · Parent " .
                    $row["parent_reference"] .
                    " is not in this file. Include it or clear the parent.",
            );
            $parents[$i] = $references[$key];
        }
        $safe = [];
        foreach (array_keys($parents) as $start) {
            $path = [];
            for ($i = $start; isset($parents[$i]) && !isset($safe[$i]); ) {
                Catalog::check(
                    !isset($path[$i]),
                    "Row " .
                        ((int) $i + 2) .
                        " · An asset cannot be its own ancestor.",
                );
                $path[$i] = true;
                $i = $parents[$i];
            }
            $safe += $path;
        }
        return $parents;
    }

    // Match locations by name and create the ones this site does not have yet.
    private static function locations(int $site, array $rows): array
    {
        $known = DB::table("locations")
            ->where("site_id", $site)
            ->orderByDesc("id")
            ->pluck("id", "name")
            ->mapWithKeys(fn($id, $name) => [mb_strtolower($name) => $id])
            ->all();
        foreach ($rows as $row) {
            $name = $row["location"];
            if ($name === null || isset($known[mb_strtolower($name)])) {
                continue;
            }
            $id = DB::table("locations")->insertGetId([
                "site_id" => $site,
                "name" => $name,
            ]);
            $known[mb_strtolower($name)] = $id;
            Catalog::log($site, "locations", $id, "Created by asset import");
        }
        return $known;
    }
}
