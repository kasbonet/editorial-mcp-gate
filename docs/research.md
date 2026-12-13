# Protocol and project review

Reviewed on 13 December 2026 using official specifications and project documentation. Findings describe documented behavior and project positioning. This was a comparative review, not a penetration test.

## Protocol

The currently published MCP revision is [2026-07-28](https://blog.modelcontextprotocol.io/posts/2026-07-28/). Its [Streamable HTTP transport](https://modelcontextprotocol.io/specification/2026-07-28/basic/transports/streamable-http) carries independently authorized requests, requires body/HTTP metadata agreement and offers JSON output. [Discovery](https://modelcontextprotocol.io/specification/2026-07-28/server/discover) describes capabilities; [tools](https://modelcontextprotocol.io/specification/2026-07-28/server/tools) specify listing and invoking tools. The plugin also implements compatibility with the initialization-based [2025-11-25 revision](https://modelcontextprotocol.io/specification/2025-11-25). Authorization uses manually provisioned credentials. Automatic authorization with [MCP's OAuth profile](https://modelcontextprotocol.io/specification/2026-07-28/basic/authorization) is a roadmap item.

## Related open-source work

| Project | Strength | Gap for this editorial use case |
| --- | --- | --- |
| [WordPress MCP Adapter](https://github.com/WordPress/mcp-adapter) | Official adapter for the WordPress Abilities API, with integration hooks and support for resources and prompts. | Its documented extension points and exposed abilities leave the editorial tool bundle and site-specific review workflow to abilities and integrations. |
| [Automattic WordPress MCP](https://github.com/Automattic/wordpress-mcp) | Earlier WordPress plugin with MCP functionality. | Its maintainers direct new development to MCP Adapter. |
| [docdyhr/mcp-wordpress](https://github.com/docdyhr/mcp-wordpress) | Broad tool set and multi-site configuration on an external server. | Requires running Node.js and configuring WordPress REST credentials. That is a different deployment and credential boundary. |
| [MCP Bridge WP](https://github.com/benridane/mcp-bridge-wp) | Application Passwords and access to native REST endpoint aliases. | Its broad REST mapping and core credentials serve a different use case from scoped editorial-only tokens and actions. |
| [SLC WP MCP Bridge](https://www.npmjs.com/package/slc-wp-mcp-bridge) | Gutenberg tooling, snapshots and safeguards around deployment. | Designed for block-based web design and deployment; it introduces a local Node connector and WordPress Application Password setup. |

## Differentiators

1. **Endpoint-specific credentials.** A token belongs to one site and a precise tool allowlist. It is separate from the WordPress REST and browser credentials of the bound user.
2. **Approval by a signed-in human.** A sensitive tool call queues its arguments. The change executes after a WordPress admin approves it and the original actor's permissions are checked again.
3. **Editorial policy included.** The default workflow is read-only. Drafts remain drafts, and the same plugin ships built-in editorial actions, seven-day audit metadata and an administration UI localized to English and Persian.

The requested name was close to MCP Bridge WP and SLC WP MCP Bridge. The public name and slug are **Editorial MCP Gate** / `editorial-mcp-gate`.
