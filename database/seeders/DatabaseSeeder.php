<?php
namespace Database\Seeders;
use Illuminate\Support\Facades\DB;
class DatabaseSeeder extends \Illuminate\Database\Seeder
{
    function run(): void
    {
        $site = DB::table("sites")->value("id");
        $add = fn($t, $d) => DB::table($t)->insertGetId(
            $d + ["site_id" => $site],
        );
        $tech = [DB::table("users")->value("id")];
        foreach (
            ["Maya Patel", "Tom Bennett", "Ella James", "Chris Wilson"]
            as $i => $name
        ) {
            $tech[] = $id = DB::table("users")->insertGetId([
                "name" => $name,
                "role" => "Engineer",
                "email" => "demo$i@example.invalid",
                "password" => password_hash(
                    bin2hex(random_bytes(24)),
                    PASSWORD_DEFAULT,
                ),
            ]);
            DB::table("memberships")->insert([
                "site_id" => $site,
                "user_id" => $id,
            ]);
        }
        foreach (
            ["Production hall", "Utilities", "Packing line", "Workshop"]
            as $name
        ) {
            $loc[] = $add("locations", compact("name"));
        }
        foreach (
            [
                "Conveyor CV-04",
                "Air compressor AC-02",
                "Packaging line PL-01",
                "Hydraulic press HP-03",
                "Cooling pump CP-07",
                "Extraction fan EF-02",
                "CNC mill MC-05",
                "Pallet wrapper PW-01",
                "Chiller CH-04",
                "Drive motor DM-09",
                "Forklift FL-03",
                "Steam boiler SB-01",
            ]
            as $i => $name
        ) {
            $assets[] = $a = $add("assets", [
                "name" => $name,
                "location_id" => $loc[$i % 4],
                "status" => $i == 0 ? "Out of service" : "Operational",
                "criticality" => $i % 2 ? "Normal" : "High",
                "serial" => "UK-438" . ($i + 1),
                "manufacturer" => "Westfield Industrial",
                "model" => "WX-" . (100 + $i),
                "condition" => $i === 0 ? "Poor" : "Good",
                "category" => [
                    "Production",
                    "Utilities",
                    "Packaging",
                    "Workshop",
                ][$i % 4],
                "commissioned" => "2023-06-10",
                "replace_on" => "2033-06-10",
                "warranty_until" => "2028-06-10",
                "purchase_cost" => 3000 + $i * 225,
                "replacement_cost" => 3500 + $i * 325,
            ]);
            $add("plans", [
                "asset_id" => $a,
                "name" => "Service " . $name,
                "due" => today()->addDays($i + 3),
                "frequency" => 30,
                "lead_days" => 2,
                "status" => "Active",
                "assignee" => $tech[$i % 5],
            ]);
        }
        foreach (
            [
                "Drive belt alignment",
                "Replace inlet filter",
                "Check photoelectric sensor",
                "Investigate pressure loss",
                "Inspect pump seals",
                "Clean ventilation grille",
                "Lubricate spindle",
                "Calibrate tension roller",
                "Check coolant level",
                "Inspect motor bearings",
                "Test emergency stop",
                "Check pressure gauge",
            ]
            as $i => $name
        ) {
            $add("orders", [
                "name" => $name,
                "asset_id" => $assets[$i],
                "priority" => ["Emergency", "High", "Normal", "High", "Low"][
                    $i % 5
                ],
                "kind" => $i % 2 ? "Preventative" : "Reactive",
                "assignee" => $tech[($i + 1) % 5],
                "due" => today()->addDays($i - 2),
                "status" => ["Open", "In progress", "Open", "On hold"][$i % 4],
            ]);
            for ($j = 0; $j < ($i % 4) + 1; $j++) {
                $date = now()->subDays(($i * 5 + $j * 2) % 28);
                $add("orders", [
                    "name" => $name,
                    "asset_id" => $assets[$i],
                    "priority" => "Normal",
                    "kind" => $i % 3 ? "Preventative" : "Reactive",
                    "assignee" => $tech[$i % 5],
                    "due" => $date,
                    "created_at" => $date->copy()->subDays(2),
                    "completed_at" => $date,
                    "status" => "Closed",
                    "hours" => 2,
                    "cost" => 80,
                    "resolution" => "Checked and tested.",
                ]);
            }
        }
        foreach (
            ["Bearing 6205", "Oil filter", "V-belt A45", "Proximity sensor"]
            as $i => $name
        ) {
            $part = $add("parts", [
                "name" => $name,
                "sku" => "SP-10" . $i,
                "minimum" => 4,
                "price" => 12 + $i,
                "bin" => "A" . ($i + 1),
            ]);
            \App\Catalog::move([
                "site_id" => $site,
                "part_id" => $part,
                "amount" => $i * 4 + 1,
                "notes" => "Opening balance",
            ]);
        }
        $add("requests", [
            "name" => "Unusual noise on startup",
            "asset_id" => $assets[0],
            "priority" => "High",
            "reporter" => $tech[0],
        ]);
    }
}
