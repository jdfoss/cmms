<?php
$addresses = array_filter(
    array_map("trim", explode(",", (string) env("TRUSTED_PROXIES", ""))),
    "strlen",
);
foreach ($addresses as $entry) {
    [$ip, $bits] = array_pad(explode("/", $entry, 2), 2, null);
    if (
        !filter_var($ip, FILTER_VALIDATE_IP) ||
        ($bits !== null &&
            (!ctype_digit($bits) ||
                (int) $bits < 1 ||
                (int) $bits > (str_contains($ip, ":") ? 128 : 32)))
    ) {
        throw new InvalidArgumentException(
            "Invalid TRUSTED_PROXIES. Specify exact proxy addresses or restricted CIDR networks.",
        );
    }
}
return ["proxies" => array_values($addresses)];
