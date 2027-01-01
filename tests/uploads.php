<?php
// Photo processing queue. Uses only temporary files and a rolled back database.
use App\Uploads;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, Storage};
use Illuminate\Validation\ValidationException;
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function checkUpload($ok, $message)
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
$photo = fn() => UploadedFile::fake()->image("leak.jpg", 60, 40);
// Hold a slot from another process. File locks belong to the open handle.
$hold = function (string $name, float $seconds) {
    $command = [
        PHP_BINARY,
        "-r",
        '$f=fopen($argv[1],"c");flock($f,LOCK_EX);echo "x";usleep((int)($argv[2]*1e6));',
        storage_path("framework/$name.lock"),
        (string) $seconds,
    ];
    $process = new Symfony\Component\Process\Process($command);
    $process->start();
    $process->waitUntil(fn($type, $out) => $out === "x");
    return $process;
};
DB::beginTransaction();
$paths = [];
try {
    $one = $hold("photo", 1.5);
    $start = microtime(true);
    $paths[] = Uploads::store($photo(), "photos")["path"];
    checkUpload(microtime(true) - $start < 1.4, "Second slot unused");
    $two = $hold("photo-1", 1.5);
    $paths[] = Uploads::store($photo(), "photos")["path"];
    checkUpload(Storage::exists(end($paths)), "Queued photo lost");
    // Only one request waits. The next is told to retry at once.
    $holds = [$hold("photo", 3), $hold("photo-1", 3), $hold("photo-wait", 3)];
    $start = microtime(true);
    $status = null;
    try {
        Uploads::store($photo(), "photos");
    } catch (Symfony\Component\HttpKernel\Exception\HttpException $busy) {
        $status = $busy->getStatusCode();
    }
    checkUpload(
        $status === 503 && microtime(true) - $start < 1,
        "A burst of photos holds web processes",
    );
    foreach ($holds as $process) {
        $process->stop(0);
    }
    $unused = null;
    try {
        Uploads::during($photo(), "photos", function () use ($photo, &$unused) {
            $unused = Uploads::store($photo(), "photos")["path"];
            throw new RuntimeException("rollback");
        });
    } catch (RuntimeException) {
    }
    checkUpload($unused && !Storage::exists($unused), "Orphaned upload");

    // A photo that cannot be processed must not lose the fault report.
    $user = App\Models\User::where([
        "role" => "Admin",
        "active" => true,
    ])->first();
    auth()->onceUsingId($user->id);
    $site = DB::table("sites")->value("id");
    $name = "Fault " . uniqid();
    $post = function ($path, $fields, $file) use ($app) {
        $request = Illuminate\Http\Request::create(
            $path,
            "POST",
            $fields,
            [],
            ["photo" => $file],
        );
        $request->setLaravelSession(app("session.store"));
        $request->setUserResolver(fn() => auth()->user());
        $app->instance("request", $request);
        Illuminate\Support\Facades\Facade::clearResolvedInstance("request");
        return $app["router"]->getRoutes()->match($request)->run();
    };
    $source = $photo();
    $broken = UploadedFile::fake()->createWithContent(
        "broken.png",
        substr(file_get_contents($source->getRealPath()), 0, 400),
    );
    $post(
        "/save/$site/requests",
        ["name" => $name, "priority" => "Normal"],
        $broken,
    );
    $fault = DB::table("requests")->where("name", $name)->sole();
    checkUpload(
        $fault->path === null &&
            str_contains(session("flash"), "saved without its photo"),
        "Fault message",
    );
    $post("/fault-photo/$site/" . $fault->id, [], $photo());
    $paths[] = DB::table("requests")->find($fault->id)->path;
    checkUpload(end($paths) && Storage::exists(end($paths)), "Photo not added");
    echo "Photo queue, clean-up and fault recovery passed\n";
} finally {
    DB::rollBack();
    Storage::delete(array_filter($paths));
}
