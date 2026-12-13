# Editorial MCP Gate

A standalone WordPress plugin for giving MCP clients limited access to editorial work. Maintained by **Peyman Pourkhaleghi** and licensed under GPL-3.0-only.

Each connection has its own expiring credential, WordPress user and tool allowlist. Site administrators can approve sensitive changes in WordPress. The plugin runs entirely on your WordPress site and has no production libraries, cloud relay, or model-provider dependency.

## Install

1. Download `editorial-mcp-gate-0.1.0.zip` from the [release](https://github.com/kasbonet/editorial-mcp-gate/releases/tag/v0.1.0).
2. In WordPress, open **Plugins → Add New → Upload Plugin**, select the ZIP, and activate it.
3. Open **Editorial MCP Gate → Connections**. Enter a label and the ID of an existing site user with the required capabilities. Select the tools this connection may use. The form starts in read-only mode.
4. Save the one-time token in your MCP client's secret store. Copy the exact endpoint from the Dashboard.
5. Connect over Streamable HTTP and send `Authorization: Bearer <connection-token>`. Start by listing tools and calling `wp_site_info`.

Requires WordPress 6.9+, PHP 8.2+ and HTTPS. Draft updates also require an InnoDB posts table. The dashboard can be used in English or Persian. To use Persian, set the WordPress site or profile language to **فارسی**. See [installation and client setup](docs/installation.md) for a complete SDK example, Multisite setup and troubleshooting.

## Tools

| Tool | Function | Required access |
| --- | --- | --- |
| `wp_site_info` | Site name, URL, locale and Multisite flag | Read |
| `wp_site_health` | Cached WordPress Site Health counts, HTTPS, indexing and permalink checks | Read |
| `wp_search_content` | Search public, non-password-protected posts and pages | Read |
| `wp_get_content` | Read bounded plain text and obtain an editable draft's revision | Read plus object-level checks |
| `wp_create_draft` | Create an unpublished post or page | Write and WordPress creation capability |
| `wp_update_draft` | Request edits to a specific draft revision | Write, edit capability and approval |
| `wp_list_terms` | List categories or tags | Read |
| `wp_save_term` | Request creation or renaming of a category or tag | Write, taxonomy capability and approval |
| `wp_list_media` | List metadata for attachments the user can edit | Upload and attachment edit capabilities |
| `wp_update_media_alt` | Request a change to an editable image's alternative text | Write, attachment capability and approval |

A pending tool call reports a request ID. Review its arguments in **Permissions** within 15 minutes. An administrator's approval executes the tool as the original WordPress user. Read the updated object to verify the result. Built-in tools cover draft editing, taxonomy names and image alt text. Publishing, deletion, media uploads, arbitrary file reads and general REST forwarding are outside the v0.1.0 tool set.

## Compatibility and security

- The HTTP endpoint implements the tool subset of MCP **2026-07-28** and legacy, sessionless **2025-11-25** compatibility. It sends JSON responses. It accepts a manually provisioned bearer token. OAuth discovery, browser-origin clients, SSE subscriptions, and stdio transport are outside this release.
- Connections expire after 30 days. Revoke a connection to stop future requests, and create a replacement to change its tool permissions. WordPress capabilities are evaluated again on each call and approval.
- Multisite credentials are isolated to the site that issued them. After network activation, visit the plugin dashboard in each participating site's own admin to initialize it.
- Activity contains event names, actor and connection IDs, timestamps and outcomes. Pending proposals store the arguments separately until they are applied, rejected or cleaned up. Rate limits and retention are described in [security](SECURITY.md).
- Read the [release verification](docs/verification.md) for the exact coverage and release limits.

## Contribute

See the [contribution guide](CONTRIBUTING.md), [architecture](docs/architecture.md), [developer guide](docs/developers.md), [initial research](docs/research.md), [changelog](CHANGELOG.md) and [90-day roadmap](ROADMAP.md).
