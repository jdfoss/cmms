<?php
use Illuminate\Support\Facades\{Route, DB};
if (!config("mcp.enabled")) {
    return;
}
$base = rtrim(config("app.url"), "/");
foreach (
    [
        "/.well-known/oauth-protected-resource/mcp",
        "/.well-known/oauth-protected-resource",
    ]
    as $uri
) {
    Route::get(
        $uri,
        fn() => response()->json([
            "resource" => $base . "/mcp",
            "authorization_servers" => [$base],
            "scopes_supported" => ["cmms.read"],
        ]),
    );
}
Route::get(
    "/.well-known/oauth-authorization-server",
    fn() => response()->json([
        "issuer" => $base,
        "authorization_endpoint" => $base . "/oauth/authorize",
        "token_endpoint" => $base . "/oauth/token",
        "response_types_supported" => ["code"],
        "grant_types_supported" => ["authorization_code"],
        "token_endpoint_auth_methods_supported" => ["none"],
        "code_challenge_methods_supported" => ["S256"],
        "scopes_supported" => ["cmms.read"],
    ]),
);
Route::match(["GET", "POST"], "/oauth/authorize", function () use ($base) {
    $u = auth()->user();
    abort_unless($u->active && $u->role !== "Requester", 403);
    $d = request()->only(
        "client_id",
        "redirect_uri",
        "response_type",
        "code_challenge",
        "code_challenge_method",
        "state",
        "scope",
        "resource",
    );
    $client = $d["client_id"] ?? "";
    $callback = $d["redirect_uri"] ?? "";
    abort_unless(
        is_string($client) &&
            is_string($callback) &&
            str_starts_with($callback, "https://") &&
            filter_var($callback, FILTER_VALIDATE_URL) &&
            !str_contains($callback, "#") &&
            (config("mcp.clients")[$client] ?? null) === $callback,
        400,
    );
    abort_unless(
        validator($d, [
            "response_type" => "required|in:code",
            "code_challenge" => 'required|string|regex:/^[A-Za-z0-9_-]{43}$/',
            "code_challenge_method" => "required|in:S256",
            "state" => "required|string|max:1024",
            "scope" => "sometimes|in:cmms.read",
            "resource" => "sometimes|in:" . $base . "/mcp",
        ])->passes(),
        400,
    );
    $tools = ["orders", "assets", "parts", "plans", "downtime", "reliability"];
    if (config("mcp.documents")) {
        $tools[] = "documents";
    }
    if (request()->isMethod("get")) {
        return response()
            ->view("consent", compact("tools", "client", "callback", "d", "u"))
            ->withHeaders([
                "Cache-Control" => "no-store",
                "Referrer-Policy" => "no-referrer",
                "Content-Security-Policy" =>
                    "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; form-action 'self' https:; base-uri 'none'",
            ]);
    }
    $result = ["state" => $d["state"]];
    if (request("decision") === "allow") {
        $selected = request("tools");
        abort_unless(
            is_array($selected) &&
                count($selected) &&
                collect($selected)->every(
                    fn($x) => is_string($x) && in_array($x, $tools, true),
                ),
            400,
        );
        $code = bin2hex(random_bytes(32));
        DB::table("connector_codes")->where("expires", "<=", now())->delete();
        DB::table("connector_codes")->insert([
            "hash" => hash("sha256", $code),
            "user_id" => $u->id,
            "client" => $client,
            "callback" => $callback,
            "challenge" => $d["code_challenge"],
            "tools" => implode(",", $selected),
            "expires" => now()->addMinutes(3),
        ]);
        $result["code"] = $code;
    } else {
        $result["error"] = "access_denied";
    }
    return redirect()
        ->away(
            $callback .
                (str_contains($callback, "?") ? "&" : "?") .
                http_build_query($result),
            303,
        )
        ->header("Referrer-Policy", "no-referrer");
})->middleware(["auth", "throttle:30,1,consent"]);
Route::post("/oauth/token", function () use ($base) {
    $bad = fn() => response()->json(["error" => "invalid_grant"], 400);
    if (
        !validator(request()->all(), [
            "client_id" => "required|string",
            "redirect_uri" => "required|string",
            "grant_type" => "required|in:authorization_code",
            "code" => "required|string|size:64",
            "code_verifier" =>
                'required|string|regex:/^[a-zA-Z0-9._~-]{43,128}$/',
            "resource" => "sometimes|in:" . $base . "/mcp",
        ])->passes()
    ) {
        return $bad();
    }
    return DB::transaction(function () use ($bad) {
        $q = DB::table("connector_codes")->where(
            "hash",
            hash("sha256", request("code")),
        );
        $c = $q->lockForUpdate()->where("expires", ">", now())->first();
        if (
            !$c ||
            $c->client !== request("client_id") ||
            $c->callback !== request("redirect_uri") ||
            (config("mcp.clients")[$c->client] ?? null) !== $c->callback ||
            !hash_equals(
                $c->challenge,
                rtrim(
                    strtr(
                        base64_encode(
                            hash("sha256", request("code_verifier"), true),
                        ),
                        "+/",
                        "-_",
                    ),
                    "=",
                ),
            )
        ) {
            return $bad();
        }
        $q->delete();
        $user = DB::table("users")->lockForUpdate()->find($c->user_id);
        if (
            !$user->active ||
            $user->must_change ||
            (!$user->mfa_key && App\Identity::mandatory($user)) ||
            $user->role === "Requester"
        ) {
            return $bad();
        }
        $key = bin2hex(random_bytes(32));
        DB::table("tokens")->insert([
            "hash" => hash("sha256", $key),
            "client" => $c->client,
            "user_id" => $c->user_id,
            "tools" => $c->tools,
            "expires" => now()->addHour(),
        ]);
        return response()
            ->json([
                "access_token" => $key,
                "expires_in" => 3600,
                "token_type" => "Bearer",
                "scope" => "cmms.read",
            ])
            ->header("Cache-Control", "no-store");
    });
})
    ->withoutMiddleware("web")
    ->middleware("throttle:30,1,exchange");
