<?php
namespace App;
use Illuminate\Support\Facades\{DB, Hash, RateLimiter};

final class Identity
{
    // Words people reach for in this application, beyond the common-password list.
    const FAMILIAR = [
        "jdoss",
        "cmms",
        "maintenance",
        "engineer",
        "engineering",
        "technician",
        "workshop",
        "factory",
        "manager",
        "administrator",
        "admin",
        "changeme",
        "autumn",
        "winter",
        "spring",
        "summer",
        "abcd",
    ];

    /** Explain why a password is too easy to guess, or return null. */
    static function weakness($secret, $context = null): ?string
    {
        if (
            !is_string($secret) ||
            mb_strlen($secret) < 12 ||
            strlen($secret) > 72 ||
            str_contains($secret, chr(0))
        ) {
            return "Use between 12 characters and 72 bytes.";
        }
        if (count(array_unique(mb_str_split($secret))) < 7) {
            return "Use at least seven different characters.";
        }
        $long = mb_strlen($secret) >= 20;
        if (
            !$long &&
            !(preg_match("/\pL/u", $secret) && preg_match("/[^\pL]/u", $secret))
        ) {
            return "Mix letters with numbers or symbols, or use a passphrase of 20 or more characters.";
        }
        $context ??= [
            DB::table("organisation")->value("name"),
            ...DB::table("sites")->pluck("name"),
        ];
        $plain = self::plain($secret);
        $names = [];
        foreach ($context as $name) {
            $name = self::plain((string) $name);
            foreach (
                [
                    preg_replace("/[^a-z]/", "", $name),
                    ...preg_split("/[^a-z]+/", $name),
                ]
                as $word
            ) {
                if (strlen($word) >= 4) {
                    $names[$word] = "\x01";
                }
            }
        }
        // Score what is left after guessable parts shrink to a single token.
        $tokens =
            $names +
            array_fill_keys(self::FAMILIAR, "\x02") +
            array_fill_keys(self::common(), "\x02");
        $seen = [];
        $score = 0;
        $rest = preg_replace_callback(
            "/[a-z]+/",
            function ($run) use ($tokens, &$seen, &$score) {
                foreach (
                    preg_split(
                        "/([\x01\x02])/",
                        strtr($run[0], $tokens),
                        -1,
                        PREG_SPLIT_NO_EMPTY | PREG_SPLIT_DELIM_CAPTURE,
                    )
                    as $part
                ) {
                    if ($part === "\x01" || $part === "\x02") {
                        // Repeating a familiar word adds nothing.
                        $key = $part . $run[0];
                        $score += isset($seen[$key]) ? 0 : ord($part);
                        $seen[$key] = true;
                    } else {
                        $score += strlen(preg_replace('/(.)\1+/', '$1', $part));
                    }
                }
                return " ";
            },
            $plain,
        );
        // Years, counting sequences and repeated symbols are single guesses.
        $rest = preg_replace(
            ["/(?<!\d)(19|20)\d\d(?!\d)/", "/0?12345\d*/"],
            "#",
            $rest,
        );
        $extra = mb_strlen(
            preg_replace(["/ /", '/(.)\1+/u'], ["", '$1'], $rest),
        );
        $score += $extra;
        $words = array_filter(
            array_unique(preg_split("/[^\pL]+/u", mb_strtolower($secret))),
            fn($w) => mb_strlen($w) >= 2,
        );
        if ($long) {
            return count($words) >= 4 || $score >= 8
                ? null
                : "Use at least four different words in a passphrase.";
        }
        if ($score < 7) {
            if (count($words) > 1) {
                return "These words are common, so together they are still easy to guess. Use four or more unrelated words, or add less predictable ones.";
            }
            return "This is a common word or your organisation’s name with numbers added. Add unrelated words, or use a passphrase of four or more words.";
        }
        if (preg_match_all("/\pL+/u", $secret) === 1 && $extra <= 4) {
            return "A single word with a few numbers or symbols is easy to guess. Add unrelated words, or use a passphrase of four or more words.";
        }
        return null;
    }

    static function strong($secret, $context = null): bool
    {
        return self::weakness($secret, $context) === null;
    }

    static function password($secret, $context = null)
    {
        $problem = self::weakness($secret, $context);
        Catalog::check(
            $problem === null,
            "Choose a less predictable password. " . $problem,
        );
    }

    // Lower case with accents and letter-for-symbol swaps removed.
    private static function plain(string $value): string
    {
        $value = strtr(strtolower(\Illuminate\Support\Str::ascii($value)), [
            "@" => "a",
            '$' => "s",
        ]);
        return preg_replace_callback(
            "/(?<=[a-z])[013457]+(?=[a-z])/",
            fn($m) => strtr($m[0], "013457", "oieast"),
            $value,
        );
    }

    // Derived from the SecLists 10k-most-common list. See resources/data/README.md.
    private static function common(): array
    {
        static $words;
        return $words ??= array_map(
            "trim",
            gzfile(resource_path("data/common-passwords.txt.gz")) ?: [],
        );
    }

    /**
     * Sites where fewer than two people can close work. Administrators reach
     * every site. Managers only count where they are members.
     */
    static function singleCloserSites(): \Illuminate\Support\Collection
    {
        return DB::table("sites")
            ->whereRaw(
                <<<'SQL'
                (select count(*) from users where active and (role='Admin' or (role='Manager'
                and exists(select from memberships where user_id=users.id and site_id=sites.id))))<2
                SQL
                ,
            )
            ->orderBy("name")
            ->pluck("name", "id");
    }

    /** A warning when independent sign-off is on but cannot work everywhere. */
    static function closureWarning(): ?string
    {
        if (!DB::table("organisation")->value("second_signoff")) {
            return null;
        }
        $sites = self::singleCloserSites();
        return $sites->isEmpty()
            ? null
            : "Only one person can now close work at " .
                    self::listed($sites) .
                    ". Add another manager there or turn off independent sign-off in Organisation.";
    }

    static function listed($names): string
    {
        $more = $names->count() - 3;
        return $names->take(3)->join(", ") .
            ($more > 0 ? " and $more more" : "");
    }

    static function mandatory($user)
    {
        $policy = DB::table("organisation")->value("mfa_policy");
        return $policy === "all" ||
            ($policy === "admins" && $user->role === "Admin");
    }

    // Count across all addresses. A password success never clears MFA failures.
    static function attemptMfa($id, callable $validate)
    {
        $key = "account:otp:$id";
        $allowed = 5;
        $ok = DB::transaction(function () use ($id, $key, $validate, $allowed) {
            $u = DB::table("users")
                ->where("active", true)
                ->lockForUpdate()
                ->find($id);
            if (!$u || RateLimiter::tooManyAttempts($key, $allowed)) {
                return false;
            }
            if ($validate($u)) {
                RateLimiter::clear($key);
                return true;
            }
            RateLimiter::hit($key, 86400);
            if (RateLimiter::tooManyAttempts($key, $allowed)) {
                Security::log("MFA locked", $id);
            }
            return false;
        });
        return $ok;
    }

    static function unlock($id)
    {
        foreach (["otp", "password"] as $factor) {
            RateLimiter::clear("account:$factor:$id");
        }
        $email = DB::table("users")->where("id", $id)->value("email");
        if ($email) {
            LoginBudget::clear($email);
        }
    }

    static function issue($user, $lifetime)
    {
        $code = bin2hex(random_bytes(24));
        DB::table("password_reset_tokens")->updateOrInsert(
            ["email" => $user->email],
            [
                "token" => hash("sha256", $code),
                "created_at" => now()->addMinutes($lifetime),
            ],
        );
        Security::log(
            "Single-use password reset code issued",
            $user->id,
            auth()->id(),
        );
        return $code;
    }

    static function reset($d)
    {
        self::password($d["password"]);
        return DB::transaction(function () use ($d) {
            $user = DB::table("users")
                ->where("email", $d["email"])
                ->where("active", true)
                ->lockForUpdate()
                ->first();
            $token = DB::table("password_reset_tokens")
                ->where("email", $d["email"])
                ->where("created_at", ">", now())
                ->lockForUpdate()
                ->first();
            Catalog::check(
                $user &&
                    $token &&
                    hash_equals(
                        $token->token,
                        hash("sha256", $d["reset_code"]),
                    ),
                "Invalid or expired reset code.",
            );
            Catalog::check(
                !Hash::check($d["password"], $user->password),
                "Choose a different password.",
            );
            DB::table("users")
                ->where("id", $user->id)
                ->update([
                    "password" => Hash::make($d["password"]),
                    "must_change" => false,
                ]);
            Security::invalidate($user->id);
            LoginBudget::clear($user->email);
            Security::log("Password recovered", $user->id);
            return DB::table("users")->find($user->id);
        });
    }
}
