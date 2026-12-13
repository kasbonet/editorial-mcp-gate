# Architecture

The plugin registers a site-local WordPress REST route. Each call goes through transport checks, atomically enforced source and connection quotas, bearer validation, the tool allowlist, JSON Schema validation and the WordPress capabilities of the bound user.

```mermaid
flowchart LR
    Client["MCP client"] --> Route["Site REST endpoint"]
    Route --> Grant["Bearer, quota and allowlist"]
    Grant --> Tool["Schema and WordPress capability checks"]
    Tool --> Read["Read or create draft"]
    Tool --> Pending["Pending proposal"]
    Pending --> Review["WordPress administrator"]
    Review --> Recheck["Reload grant and capabilities"]
    Recheck --> Apply["Execute exact proposal as bound user"]
    Route --> Audit["Site activity metadata"]
    Review --> Audit
```

## Persistence

Each WordPress site has four tables prefixed with its local WordPress prefix. `emg_connections` stores the grant and an HMAC digest of a 256-bit random token. `emg_limits` stores fixed-minute counters keyed by HMACs. `emg_activity` stores activity metadata. `emg_approvals` stores proposed arguments for short-lived review.

Approval claims use a conditional DELETE that succeeds for one worker. That worker reloads the grant and capabilities, then runs the stored arguments. If a worker stops after claiming a request, a reviewer must inspect the target and submit a fresh proposal. The activity log records that approval started before invocation.

Draft edits verify the expected revision while holding the InnoDB post row lock. They preserve the draft status and use the core update path so WordPress hooks run. The trust boundary includes installed WordPress code and the database. Other trusted plugins can affect hooks and database transactions.

Authentication is applied by the bridge and is limited to this route. The scoped token does not authenticate a WordPress browser session or a separate REST endpoint. Admin approvals use the existing WordPress login, `manage_options` and a form nonce. The plugin does not accept a client-supplied confirmation flag.

## Limits

Content results are bounded and omit arbitrary metadata, passwords and configuration. Searches return published titles and omit password-protected content. Draft reads require edit permissions on the target. Custom tools are trusted PHP extensions. They must use the same permission callback for reads and changes and must declare their effects honestly.

The audit trail is an operational log. Requests refused early or suppressed by rate limits may have no row. Invalid bearer attempts that reach authentication are logged without raw identifiers. WP-Cron deletes expired data; expiration is enforced on access even when Cron is delayed. Deactivation retains tables and grants. Revoke active grants before deactivation when prior credentials should no longer work after reactivation.
