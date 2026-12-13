# Installation and client setup

Use the release ZIP in **Plugins → Add New → Upload Plugin**. Use **Editorial MCP Gate → Connections** to create a connection as a site administrator.

1. Choose a dedicated WordPress user. Use a subscriber for site identity and public content, a contributor for their own post drafts, or an account with the specific page, taxonomy, or media capabilities needed. Find the numeric user ID in the WordPress Users table by opening that user's profile as an administrator.
2. Select the exact tools for that connection. Select **Enable writes for this connection** only when its job requires it. This switch works together with each tool's checkbox and the user's WordPress capabilities.
3. Copy the endpoint and the one-time token. Configure the client with Streamable HTTP, the copied endpoint, and an `Authorization` header whose value is `Bearer <connection-token>`. Use your client's secret management.
4. List tools and call `wp_site_info`. For a write that requests approval, use **Permissions** in the site's admin. Review the arguments and choose **Approve and apply** or **Reject**.

## TypeScript client example

Install the official client in your own project with `npm install @modelcontextprotocol/client@2.5.0`. Set `EMG_ENDPOINT` and pass `EMG_TOKEN` through your environment or secret manager.

```js
import { Client, StreamableHTTPClientTransport } from '@modelcontextprotocol/client';

const client = new Client(
  { name: 'editorial-example', version: '1.0.0' },
  { versionNegotiation: { mode: 'auto' } }
);
const transport = new StreamableHTTPClientTransport(new URL(process.env.EMG_ENDPOINT), {
  requestInit: { headers: { Authorization: 'Bearer ' + process.env.EMG_TOKEN } }
});

await client.connect(transport);
try {
  console.log((await client.listTools()).tools.map(tool => tool.name));
  console.log((await client.callTool({ name: 'wp_site_info', arguments: {} })).structuredContent);
} finally {
  await client.close();
}
```

## Multisite

Network-activate the plugin, then open its dashboard from the site administration menu for each participating site. Activation initializes the current site. Other sites, including newly added sites, initialize on their first dashboard visit. Each site owns its connections, limits, logs and approvals. Use the site-specific endpoint printed in its dashboard. Keep each bound WordPress user a member of its site. Connections cannot bind Multisite super administrators.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| 401 | Ensure your host forwards the Authorization header. Check expiration, revocation, site membership and which site issued the token. |
| 403 | Serve WordPress over HTTPS with the proxy configured to convey HTTPS through trusted server settings. Connect from a non-browser client that sends no Origin header. |
| 400 with a header mismatch | Let the modern SDK supply protocol metadata headers, or check that they match the JSON body. |
| 405 | Use POST. The endpoint sends JSON over Streamable HTTP. A legacy client may probe GET for SSE and receive 405. |
| 429 | Honor Retry-After. If clients share a reverse proxy address, they share its source quota. |
| Tool denied | Check the tool allowlist, independent write permission, the user's current capabilities, and object ownership. |
| Draft update denied | Read the draft again and request a change against its current revision. Inspect the database engine if approval fails. |
| Approval expired | Submit the proposal again. A request can be used once. |
| Health counts are null | WordPress has yet to store its aggregate Site Health checks in the local transient. Open WordPress Site Health or wait for its scheduled check. |
| 503 | Open the site-specific dashboard once and check that WordPress can create plugin tables. |

For local testing, loopback HTTP is allowed when WordPress identifies the environment as `local` and the connection also originates from loopback. Keep the fixture bound to loopback.
