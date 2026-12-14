# MirrorHub MCP Server

MirrorHub exposes a read-only Model Context Protocol server at:

```text
https://your-host.example/mcp/
```

The endpoint implements the stateless Streamable HTTP protocol revision `2026-07-28` and keeps a compatibility path for legacy `initialize` clients (`2025-11-25`, `2025-06-18` and `2025-03-26`). It is implemented in PHP and adds no Composer, npm or database-table dependency.

## Client connection

Configure an MCP client with the Streamable HTTP endpoint above. Current clients first call `server/discover`. For protocol revision `2026-07-28`, every request must carry the protocol version and client capabilities in `params._meta`, plus the matching `MCP-Protocol-Version` and `Mcp-Method` HTTP headers. `tools/call` and `resources/read` also require a matching `Mcp-Name` header. The server returns JSON responses; it does not open a separate GET/SSE stream or create MCP sessions.

Clients that only understand the 2025 protocol family can use the legacy `initialize` handshake. The endpoint returns `405 Method Not Allowed` for GET and accepts only POST (plus OPTIONS for browser preflight).

## Tools

| Tool | Purpose |
|---|---|
| `list_mirrors` | Search and paginate active mirrors. Supports provider, category, protocol, HTTP status and repository-health filters. |
| `get_mirror` | Read one active mirror and its stored status. |
| `list_categories` | List software and provider categories. |
| `list_providers` | List provider categories, Base URLs and assigned active-mirror counts. |
| `get_provider` | Read one provider and its Base URL. |
| `get_status` | Read the global or provider-scoped monitoring summary and mirrors. |
| `search_guides` | Search published Markdown documentation. |
| `get_guide` | Read the full text of a published software/provider guide. |

## Resource

The server publishes `mirrorhub://overview`, a small Markdown resource describing the public catalogue, REST API and documentation routes.

## Provider filtering

A provider Base URL is metadata that identifies the provider and enables the provider filter when it is a valid HTTP(S) URL. Filtered mirrors are selected by their explicit `mirror_categories` association with that provider category. The URL of each mirror is not compared with the provider Base URL; mirrors may use different hosts, paths and protocols.

## Security and deployment

- The server is read-only. It does not expose admin operations, arbitrary SQL, shell commands, network fetching, contribution creation or other database writes.
- The endpoint validates `Origin` against the origin derived from `SITE_URL`. Additional exact origins may be configured in the comma-separated `MIRRORHUB_MCP_ALLOWED_ORIGINS` environment variable. Wildcards are not supported.
- Requests require `Content-Type: application/json`; bodies are limited to 256 KiB.
- Only POST and OPTIONS are accepted. Modern protocol metadata is checked against the matching HTTP headers.
- Use HTTPS for public deployments. Requests without an `Origin` header are accepted for native MCP clients; configure authentication or place the endpoint behind an authenticated gateway when the catalogue itself should not be public.
- All database queries use prepared statements or fixed internal SQL. The server never fetches URLs supplied by tool arguments.

For a transport smoke test, send a `server/discover` JSON-RPC request with the `2026-07-28` metadata envelope and matching HTTP headers, then call `tools/list`.
