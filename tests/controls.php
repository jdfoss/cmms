<?php
use Illuminate\Support\Facades\{DB, Hash, Storage, Artisan};
use Illuminate\Validation\ValidationException;
use App\{Identity, Catalog, Stores};
require __DIR__ . "/../vendor/autoload.php";
$app = require __DIR__ . "/../bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
function verifyControl($ok, $message)
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
function invalidControl($fn)
{
    try {
        $fn();
    } catch (ValidationException) {
        return;
    }
    throw new RuntimeException("Expected validation error");
}
DB::beginTransaction();
try {
    verifyControl(!Identity::strong("aaaaaaaaaaaa"), "Weak password");
    verifyControl(!Identity::strong("Summer2027!!"), "Seasonal password");
    foreach (["Acme2027!!!!", "Manchester2027!", "Windmill2028!!!"] as $weak) {
        verifyControl(
            !Identity::strong($weak, ["Windmill Engineering"]),
            "Predictable password",
        );
    }
    foreach (
        [
            "MyAcme2027!!",
            "Maintenance27!",
            "Engineer2027!",
            "Southampton27!",
            "P@ssw0rd12345!",
            "JdossCmms2027!",
            "password password password",
        ]
        as $weak
    ) {
        verifyControl(!Identity::strong($weak, ["Acme Ltd"]), "Accepted $weak");
    }
    foreach (
        [
            "leeds rain on a tin roof at midnight",
            "correct horse battery staple",
            "Tuba-mango.47-quilt",
            "t7#Kq9!vLm2x",
        ]
        as $good
    ) {
        verifyControl(Identity::strong($good, ["Leeds"]), "Refused $good");
    }
    $secret = bin2hex(random_bytes(18));
    $id = DB::table("users")->insertGetId([
        "name" => "Fixture",
        "email" => uniqid() . "@example.invalid",
        "password" => Hash::make($secret),
        "role" => "Engineer",
    ]);
    $u = DB::table("users")->find($id);
    foreach (["otp" => 5] as $factor => $limit) {
        for ($i = 0; $i < $limit; $i++) {
            Identity::attemptMfa($id, fn() => false);
        }
        verifyControl(!Identity::attemptMfa($id, fn() => true), "Missing lock");
    }
    Identity::unlock($id);
    verifyControl(Identity::attemptMfa($id, fn() => true), "Unlock");
    $code = Identity::issue($u, 30);
    $d = [
        "email" => $u->email,
        "reset_code" => $code,
        "password" => bin2hex(random_bytes(18)),
    ];
    Identity::reset($d);
    invalidControl(
        fn() => Identity::reset(
            array_replace($d, ["password" => bin2hex(random_bytes(18))]),
        ),
    );
    $after = DB::table("users")->find($id);
    verifyControl(
        $after->auth_version > $u->auth_version &&
            Hash::check($d["password"], $after->password),
        "Reset",
    );
    $a = DB::table("assets")->first();
    $site = $a->site_id;
    DB::table("memberships")->insert(["user_id" => $id, "site_id" => $site]);
    verifyControl(Catalog::eligible($site, $id), "Active engineer");
    DB::table("users")
        ->where("id", $id)
        ->update(["role" => "Requester"]);
    verifyControl(!Catalog::eligible($site, $id), "Requester assignment");
    DB::table("users")
        ->where("id", $id)
        ->update(["role" => "Engineer", "active" => false]);
    verifyControl(!Catalog::eligible($site, $id), "Disabled assignment");
    DB::table("organisation")->update(["mfa_policy" => "admins"]);
    verifyControl(
        Identity::mandatory((object) ["role" => "Admin"]) &&
            !Identity::mandatory($u),
        "MFA policy",
    );
    verifyControl(
        !in_array("movements", Catalog::allowed("Engineer")),
        "Unrestricted movement",
    );
    // JPEG APP1 is where camera location metadata would be stored.
    ob_start();
    imagejpeg(imagecreatetruecolor(30, 20));
    $jpg = ob_get_clean();
    $tag =
        "Exif\0\0" .
        hex2bin("49492a0008000000010012010300010000000600000000000000");
    $bytes =
        substr($jpg, 0, 2) .
        "\xff\xe1" .
        pack("n", strlen($tag) + 2) .
        $tag .
        substr($jpg, 2);
    $photo = Illuminate\Http\UploadedFile::fake()->createWithContent(
        "sample.jpg",
        $bytes,
    );
    $path = App\Uploads::store($photo, "photos")["path"];
    try {
        $stored = Storage::get($path);
        verifyControl(
            array_slice(getimagesizefromstring($stored), 0, 2) === [20, 30] &&
                !str_contains($stored, "Exif"),
            "EXIF orientation or removal failed",
        );
    } finally {
        Storage::delete($path);
    }
    $data = [
        "asset_id" => $a->id,
        "classification" => "Unplanned",
        "cause" => "Other",
        "name" => "Breakdown",
        "started" => now()->subHour()->format("Y-m-d\\TH:i"),
        "ended" => null,
    ];
    request()->replace($data);
    Catalog::validate("downtime", $site);
    request()->merge(["ended" => now()->addYear()->format("Y-m-d\\TH:i")]);
    invalidControl(fn() => Catalog::validate("downtime", $site));
    request()->merge(["ended" => now()->subMinute()->format("Y-m-d\\TH:i")]);
    Catalog::validate("downtime", $site);
    $job = DB::table("orders")->insertGetId([
        "site_id" => $site,
        "name" => "Closed",
        "status" => "Closed",
        "completed_at" => now(),
        "due" => today(),
    ]);
    invalidControl(
        fn() => Catalog::move([
            "site_id" => $site,
            "job_id" => $job,
            "amount" => 2,
        ]),
    );
    $part = DB::table("parts")->where("site_id", $site)->first();
    $po = DB::table("purchases")->insertGetId([
        "name" => "Price",
        "part_id" => $part->id,
        "site_id" => $site,
        "units" => 3,
        "unit_cost" => 2,
        "status" => "Ordered",
        "due" => today(),
    ]);
    foreach ([[1, 2.5], [2, 4]] as [$units, $paid]) {
        Stores::receive(DB::table("purchases")->find($po), $units, $paid);
    }
    verifyControl(
        DB::table("purchases")->find($po)->amount_paid == 10.5,
        "Receipt price",
    );
    DB::table("users")
        ->where("id", $id)
        ->update(["active" => false, "disabled_at" => now()->subDays(31)]);
    DB::table("organisation")->update(["personal_days" => 30]);
    // Avoid touching unrelated pending files in the disposable database.
    DB::table("pending_deletions")->delete();
    DB::table("organisation")->update(["log_days" => 30]);
    Catalog::log($site, "permits", $job, "Issued");
    $event = DB::table("events")->orderByDesc("id")->first();
    DB::table("events")
        ->where("id", $event->id)
        ->update(["created_at" => now()->subDays(31)]);
    Artisan::call("jdoss:retain");
    verifyControl(
        DB::table("events")->find($event->id),
        "Permit history erased",
    );
    verifyControl(DB::table("users")->find($id)->anonymised_at, "Retention");
    echo "Account lock, reset, downtime, closed stock, price and retention checks passed\n";
} finally {
    DB::rollBack();
}
