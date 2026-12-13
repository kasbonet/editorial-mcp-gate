# Release verification

The v0.1.0 ZIP was installed into clean local WordPress fixtures. Both database servers ran in isolated directories.

| WordPress | PHP | Database | Mode |
| --- | --- | --- | --- |
| 6.9.4 | 8.2.30 | MariaDB 11.8.2 | Single site |
| 6.9.4 | 8.2.30 | MySQL 8.4.0 | Single site |

| 6.9.4 | 8.4.10 | MariaDB 11.8.2 | Single site |
| 7.2 | 8.4.10 | MariaDB 11.8.2 | Single site and subdirectory Multisite |
| 7.2 | 8.4.10 | MySQL 8.4.0 | Subdirectory Multisite |

The Multisite tests used WordPress's Persian language pack and verified the translated dashboard and the RTL document direction.

## Checks

| Check | Coverage |
| --- | --- |
| MCP using official TypeScript clients | v2.5.0 discovered and invoked tools using 2026-07-28. v1.32.2 initialized and invoked tools using 2025-11-25. Both connected over HTTP to actual WordPress fixtures. |
| WordPress admin | Login, connection issuance and revocation, one-time token display, approval with a WordPress nonce, rejection and replay prevention. |
| Content and permissions | Site info and health counts; public search; password-protected and private content exclusion; draft creation, object ownership, stale draft rejection and approved edits; category rename, tag creation and image alt-text changes; custom tool permission and redaction. |
| Transport and secrets | Bearer rejection, Origin rejection, mismatched routing headers, method rejection, rate limiting, no recognized credentials in tool output, no proposal content or token in activity. |
| Multisite | Network activation, site-local connections and cross-site token rejection. |
| Static quality | PHP lint, WordPress Coding Standards with the exceptions documented in the ruleset, PHPUnit, Composer and npm advisory checks, and pre-publication secret scanning of tracked source and installable ZIP. |

The [CI workflow](https://github.com/kasbonet/editorial-mcp-gate/actions) defines WordPress 6.9.4 on PHP 8.2 and WordPress 7.2 on PHP 8.3/8.4 with MySQL 8.4. GitHub-hosted jobs did not start for this release. The evidence above comes from local runs. The HTTP SDK harness exercises the wire protocol on loopback. Hosted SaaS clients, production reverse proxies, OAuth, and the customer environment were outside that test setup. Credential-pattern redaction cannot detect every secret shape embedded in editorial content. See [security](../SECURITY.md) for the trust and retention model.
