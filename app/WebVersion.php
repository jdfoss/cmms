<?php
namespace App;

final class WebVersion extends \Inertia\Middleware
{
    public static function build(): string
    {
        $path = public_path("build/manifest.json");
        return is_file($path)
            ? substr(hash_file("sha256", $path), 0, 16)
            : "development";
    }

    public function share(\Illuminate\Http\Request $request): array
    {
        return parent::share($request) + ["source" => config("app.source")];
    }

    public function version(\Illuminate\Http\Request $request): string
    {
        return self::build();
    }
}
