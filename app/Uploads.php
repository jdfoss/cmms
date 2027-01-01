<?php
namespace App;
use Illuminate\Support\Facades\{DB, Storage};

final class Uploads
{
    const SLOTS = 2;
    const PATIENCE = 15;
    // Requests that may hold a web process while they wait. The rest are told
    // to retry, so a burst of photos cannot use every process.
    const WAITING = 1;
    private static ?array $ready = null;

    /**
     * Process a file before opening the transaction that records it. Waiting
     * for a photo slot must never hold database locks. The stored file is
     * removed again when the callback fails or does not use it.
     */
    static function during($file, $folder, callable $save)
    {
        if (!$file) {
            return $save();
        }
        $stored = self::store($file, $folder);
        self::$ready = $stored;
        try {
            $result = $save();
        } catch (\Throwable $error) {
            Storage::delete($stored["path"]);
            self::$ready = null;
            throw $error;
        }
        if (self::$ready) {
            Storage::delete($stored["path"]);
            self::$ready = null;
        }
        return $result;
    }

    /** Take the first free lock file of a group, or null when all are held. */
    private static function claim(string $name, int $count)
    {
        for ($i = 0; $i < $count; $i++) {
            $file = fopen(
                storage_path(
                    "framework/$name" . ($i ? "-" . $i : "") . ".lock",
                ),
                "c",
            );
            Catalog::check($file, "Photo storage is unavailable.");
            if (flock($file, LOCK_EX | LOCK_NB)) {
                return $file;
            }
            fclose($file);
        }
        return null;
    }

    /** The queued conversion slot, or null when every slot stayed busy. */
    private static function slot()
    {
        $slot = self::claim("photo", self::SLOTS);
        $place = $slot ? null : self::claim("photo-wait", self::WAITING);
        if (!$place) {
            return $slot;
        }
        $deadline = microtime(true) + self::PATIENCE;
        try {
            do {
                usleep(100000);
                $slot = self::claim("photo", self::SLOTS);
            } while (!$slot && microtime(true) < $deadline);
        } finally {
            fclose($place);
        }
        return $slot;
    }

    static function store($file, $folder)
    {
        if (self::$ready) {
            $stored = self::$ready;
            self::$ready = null;
            return $stored;
        }
        $mime = $file->getMimeType();
        $extension = match ($mime) {
            "image/jpeg" => "jpg",
            "image/png" => "png",
            "image/webp" => "webp",
            "application/pdf" => "pdf",
            "text/plain" => "txt",
            default => null,
        };
        Catalog::check(
            $extension &&
                ($folder !== "photos" || str_starts_with($mime, "image/")),
            "Unsupported file type.",
        );
        $base = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $name = trim(
            mb_substr(
                preg_replace("/[^\pL\pN _.-]/u", "_", $base) ?? "",
                0,
                60,
            ),
            " .",
        );
        $path = $folder . "/" . bin2hex(random_bytes(24)) . "." . $extension;
        if (str_starts_with($mime, "image/")) {
            $size = @getimagesize($file->getRealPath());
            Catalog::check(
                $size && $size[0] * $size[1] <= 64000000,
                "Image is damaged or over 64 megapixels.",
            );
            $format = $extension === "jpg" ? "jpeg" : $extension;
            $convert = new \Symfony\Component\Process\Process([
                "/usr/bin/convert",
                "-limit",
                "thread",
                "1",
                "-limit",
                "memory",
                "128MiB",
                "-limit",
                "map",
                "0",
                "-limit",
                "disk",
                "1GiB",
                ...max($size[0], $size[1]) > 4096
                    ? ["-define", "jpeg:size=2400x2400"]
                    : [],
                $format . ":" . $file->getRealPath() . "[0]",
                "-auto-orient",
                "-resize",
                "3200x3200>",
                "-strip",
                "-quality",
                "90",
                $format . ":-",
            ]);
            $convert->setEnv([
                "MAGICK_CONFIGURE_PATH" => base_path("deploy/imagemagick"),
            ]);
            // Waiting plus conversion stays below the 60 second proxy timeout.
            $convert->setTimeout(40);
            $slot = self::slot();
            // The browser keeps the photo and sends it again on 503.
            abort_unless(
                $slot,
                503,
                "Other photos are still being processed. Retry shortly.",
                ["Retry-After" => "3", "X-Photo-Queue" => "busy"],
            );
            try {
                $convert->run();
            } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException) {
                // Reported below as an unprocessable photo.
            } finally {
                fclose($slot);
            }
            $bytes = $convert->getOutput();
            Catalog::check(
                $convert->isSuccessful() &&
                    $bytes &&
                    Storage::put($path, $bytes),
                "Cannot safely process photo. Check ImageMagick and file size.",
            );
        } else {
            Catalog::check(
                Storage::putFileAs($folder, $file, basename($path)),
                "File storage failed.",
            );
        }
        return [
            "path" => $path,
            "original_name" => ($name ?: "download") . "." . $extension,
        ];
    }

    static function remove($table, $id)
    {
        abort_unless(in_array(auth()->user()->role, ["Admin", "Manager"]), 403);
        $file = DB::table($table)->lockForUpdate()->find($id);
        abort_unless($file, 404);
        $site = match ($table) {
            "order_files" => DB::table("orders")
                ->where("id", $file->order_id)
                ->value("site_id"),
            "asset_photos" => DB::table("assets")
                ->where("id", $file->asset_id)
                ->value("site_id"),
            "requests", "documents" => $file->site_id,
        };
        abort_unless(accessSites()->contains("id", $site), 403);
        abort_unless($file->path, 404);
        $q = DB::table($table)->where("id", $id);
        if ($table === "requests") {
            $q->update(["path" => null, "original_name" => null]);
        } else {
            $q->delete();
        }
        DB::table("pending_deletions")->insert(["path" => $file->path]);
        Catalog::log($site, $table, $id, "Upload removed");
        DB::afterCommit(fn() => self::purge());
    }

    static function purge()
    {
        foreach (DB::table("pending_deletions")->lazyById() as $file) {
            if (!Storage::exists($file->path) || Storage::delete($file->path)) {
                DB::table("pending_deletions")
                    ->where("id", $file->id)
                    ->delete();
            }
        }
    }
}
