# Security policy

## Reporting

Open **Security → Report a vulnerability** on the [GitHub repository](https://github.com/kasbonet/editorial-mcp-gate/security/advisories/new). Include the plugin, PHP, WordPress and MCP versions, the role, expected behavior and observed impact. Use synthetic data and redact credentials. If the private form is unavailable, contact the repository maintainer through their published GitHub contact information.

The maintainer aims to acknowledge reports within seven days. The current v0.1.x release line receives security fixes.

## Operating model

Use HTTPS and store each bearer token in the client's secret store. Tokens expire after 30 days and are displayed once in the intentionally authorized issuance form. Keep WordPress debug display off on public sites. Use a dedicated account with the narrowest appropriate capabilities and revoke obsolete connections or suspected leaked credentials. Scope grants per site on Multisite.

The plugin scopes tokens to its own route, enforces tool allowlists and independent write permission, and runs WordPress capability checks. Sensitive proposals require an admin session and nonce to approve. The built-in tool set excludes publication, deletion, plugin installation, user management, local file reads, and arbitrary network requests. Installed plugins and WordPress administrators are trusted.

Source quotas are 120 requests per minute, connection quotas 60, and write quotas 10 per connection. Limits use REMOTE_ADDR supplied by the web server and ignore caller-controlled forwarding headers. Traffic behind the same reverse proxy can share a quota. Configure the trusted gateway and web server body limits as appropriate.

The audit trail excludes headers, credentials, raw IP addresses, request IDs supplied by clients and tool arguments. Entries retain WordPress user and connection IDs, timestamps, responses and tool outcomes for seven days. Pending approvals store arguments separately for review, expire after 15 minutes and are removed by review or hourly cleanup. Access checks enforce expiration immediately. For hosting with disabled WP-Cron, run WordPress scheduled events through the host scheduler.

Result fields are intentionally minimal. Redaction removes credential-shaped keys and common token patterns. It cannot recognize every custom secret embedded in site content. Treat site text as untrusted and exclude secrets from posts, drafts, term names, alt text and custom tool output.

The checks in [release verification](docs/verification.md) describe the security regression coverage. Independent review and OAuth interoperability are tracked on the roadmap.
