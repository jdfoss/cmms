# JDOSS CMMS read-only MCP

The optional stateless endpoint accepts JSON-RPC over HTTP POST at /mcp. It implements initialize, notifications/initialized, ping, tools/list and tools/call. Use a personal bearer token or register a public OAuth client below. Hosted ChatGPT and Claude onboarding has not been tested. Do not put a token in a URL, AI prompt or public configuration.

## Configure the reader

1. Create a dedicated PostgreSQL LOGIN named jdoss_reader with a strong random password and no other memberships. As the database administrator use `CREATE ROLE jdoss_reader LOGIN;`, `\password jdoss_reader` in psql and `ALTER ROLE jdoss_reader SET default_transaction_read_only = on;`. Never reuse the owner account. In Compose open psql with `docker compose exec db psql -U postgres -d jdoss`.
2. Apply deploy/reader.sql as the database owner in the jdoss database after migrations. In Compose use `docker compose exec -T db psql -v ON_ERROR_STOP=1 -U jdoss -d jdoss < deploy/reader.sql`. Check that the reader cannot select from users or the underlying tables and has no write permissions. Limit database network access to the application.
3. Set MCP_PASSWORD to the reader password and MCP_ENABLED=true in .env. Keep MCP_DOCUMENTS=false unless authorised. Restart PHP workers or recreate the Compose web service. Use HTTPS outside loopback and set APP_URL to the exact trusted origin.
4. Run `php artisan jdoss:token employee@example.org` as an administrator on the server. Deliver the returned credential securely. It replaces any previous key for this user and expires after 30 days. Revoke immediately with `php artisan jdoss:token employee@example.org --revoke`. Disabling an account also revokes its tokens. Requesters are ineligible.
5. Configure the client's URL and bearer header. Use the client’s secret storage. Each employee needs their own credential. The server does not make AI requests. Retrieved data can leave your network through a connected cloud client. Review its privacy settings first.

## Tools

- search_assets returns basic asset identity, location, manufacturer, status and criticality.
- search_orders returns order metadata, due dates and assignments. Engineers receive their own assignments.
- search_plans returns schedule dates and intervals.
- search_parts returns stock balances and thresholds.
- search_downtime returns recorded events with start, end, classification and cause.
- search_reliability returns per-asset event counts and all-time downtime hours after merging overlaps.
- search_documents is optional. It returns document names, short notes and text excerpts. Run `php artisan jdoss:index` as an unprivileged user for plain text or trusted PDFs with pdftotext installed. PDF processing covers the first 40 pages and indexing caps text at 200,000 bytes. No OCR is performed. Treat all document contents as untrusted input. Enabling the tool gives every eligible account access to excerpts for their assigned sites.

All tools accept optional query (case-insensitive name match), site (integer ID) and offset (integer). Pages contain up to 100 records. The 30 requests per minute limit is shared by callers using the same client IP. Use pagination before drawing conclusions about totals. All tools apply explicit site memberships, including for administrators. Successful queries record the caller, tool and result count. The application connection handles tokens, sessions, rate limits and auditing. Tool reads use a separate read-only PostgreSQL transaction with a three-second statement timeout. Site restrictions are application-enforced. The database views span sites and their credentials must remain private.

Example request body after initialisation

```json
{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"search_assets","arguments":{"query":"pump","site":1}}}
```

## REST and connector setup

Reapply deploy/reader.sql after migrating from earlier releases. With MCP enabled, use GET /api/v1/assets, /orders, /plans, /parts, /downtime, /reliability or optionally /documents under the same /api/v1 prefix. Pass a personal bearer token in Authorization. Optional query parameters are site, query and offset. JSON contains data, offset and limit. Unknown resources and unauthorised site filters fail. The API supports no writes. The operator command for issuing or revoking a personal token revokes all existing access tokens for that employee.

For a pre-registered public client, set APP_URL to the exact HTTPS origin and configure a JSON map of client IDs to fixed HTTPS callbacks. For example, in .env set `MCP_CLIENTS='{"maintenance-client":"https://client.example.org/callback"}'`. Replace the example with the provider's actual details. Restart workers. Serve /.well-known/oauth-authorization-server and /.well-known/oauth-protected-resource/mcp through the application.

Use the authorization code flow with state, S256 PKCE, scope cmms.read and resource equal to APP_URL followed by /mcp. The employee signs in and selects categories. Codes expire in three minutes, are single use and bind to the registered callback and challenge. Access tokens expire in one hour and are accepted only on MCP. Reauthorise after expiry. Review and revoke connections under My work. Review tool calls in the audit log. Dynamic registration, refresh tokens and confidential clients are not implemented. Use only clients compatible with this flow. No hosted AI service is required.

Run tests/mcp.py against a disposable demo with the database reader configured. To include browser OAuth checks, set TEST_OAUTH=1, APP_URL equal to BASE_URL and register local-test with https://client.example.test/callback in MCP_CLIENTS. The browser test intercepts the redirect locally.
