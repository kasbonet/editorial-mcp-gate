# Release verification

The v0.1.0 ZIP was installed into clean WordPress 6.9.4 and 7.2 single-site fixtures and a WordPress 7.2 subdirectory Multisite fixture. These local runs used PHP 8.4.10 and MariaDB 11.8.2. The Multisite test used WordPress's Persian language pack and verified the translated dashboard and the RTL document direction.

## Checks

| Check | Coverage |
| --- | --- |
| MCP using official TypeScript clients | v2.5.0 discovered and invoked tools using 2026-07-28. v1.32.2 initialized and invoked tools using 2025-11-25. Both connected over HTTP to actual WordPress fixtures. |
| WordPress admin | Login, connection issuance and revocation, one-time token display, approval with a WordPress nonce, rejection and replay prevention. |
| Content and permissions | Site info and health counts; public search; password-protected and private content exclusion; draft creation, object ownership, stale draft rejection and approved edits; category rename, tag creation and image alt-text changes; custom tool permission and redaction. |
| Transport and secrets | Bearer rejection, Origin rejection, mismatched routing headers, method rejection, rate limiting, no recognized credentials in tool output, no proposal content or token in activity. |
| Multisite | Network activation, site-local connections and cross-site token rejection. |
| Static quality | PHP lint, WordPress Coding Standards with the exceptions documented in the ruleset, PHPUnit, Composer and npm advisory checks, and pre-publication secret scanning of tracked source and installable ZIP. |

The [CI workflow](https://github.com/kasbonet/editorial-mcp-gate/actions) covers WordPress 6.9.4 on PHP 8.2 and WordPress 7.2 on PHP 8.3/8.4 with MySQL 8.4. The local fixture requires no AI account. The HTTP SDK harness exercises the wire protocol on loopback. Hosted SaaS clients, production reverse proxies, OAuth, and the customer environment were outside that test setup. Credential-pattern redaction cannot detect every secret shape embedded in editorial content. See [security](../SECURITY.md) for the trust and retention model.
