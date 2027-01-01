<?php
return [
    "enabled" => env("MCP_ENABLED", false),
    "clients" => json_decode(env("MCP_CLIENTS", "{}"), true) ?: [],
    "reader" => env("MCP_USER", "jdoss_reader"),
    "password" => env("MCP_PASSWORD"),
    "documents" => env("MCP_DOCUMENTS", false),
];
