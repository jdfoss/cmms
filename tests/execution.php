<?php
use App\Execution;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
DB::beginTransaction();
try {
    $users = DB::table("users")->where("role", "Engineer")->limit(3)->get();
    if (count($users) < 3) {
        throw new Exception("Use a demo installation");
    }
    $site = DB::table("sites")->value("id");
    $id = DB::table("orders")->insertGetId([
        "site_id" => $site,
        "name" => "Joint inspection",
        "due" => today(),
        "assignee" => $users[0]->id,
        "status" => "In progress",
    ]);
    $order = DB::table("orders")->find($id);
    DB::table("order_team")->insert([
        "order_id" => $id,
        "user_id" => $users[1]->id,
    ]);
    foreach ($users as $i => $user) {
        $visible = Execution::assigned(
            DB::table("orders")->where("id", $id),
            $user->id,
        )->exists();
        if ($visible !== ($i !== 2)) {
            throw new Exception("Assignment visibility");
        }
        try {
            Execution::authorise($order, $user);
            if ($i === 2) {
                throw new Exception("Unassigned employee had write access");
            }
        } catch (HttpException $e) {
            if ($i !== 2 || $e->getStatusCode() !== 403) {
                throw $e;
            }
        }
    }
    Execution::update($order, $users[1], "start");
    try {
        Execution::safeToPause($id);
        throw new Exception("Running timer was ignored");
    } catch (ValidationException $e) {
    }
    Execution::update($order, $users[1], "stop");
    Execution::safeToPause($id);
    echo "Shared assignment and timer checks passed\n";
} finally {
    DB::rollBack();
}
