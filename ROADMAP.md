# 90-day roadmap

Day 1 starts with the v0.1.0 release. Features enter a release after their authorization tests and documentation pass. Scope may change based on contributor feedback.

| Window | Work | Acceptance |
| --- | --- | --- |
| Days 1–30 | OAuth design and compatibility prototype | A local test authorization server proves discovery, PKCE, audience and scope handling. Document migration and manual-token coexistence. |
| Days 1–30 | Independent security review and abuse-case matrix | Publish a review summary, triage findings privately, add regression coverage for credential lifecycle, cache boundaries and approvals. |
| Days 31–60 | Approval status and editorial revisions | Clients can query their own request IDs and administrators can compare old and proposed values. Cover expiry and duplicate submission. |
| Days 31–60 | Secure image upload | Add validated size-limited image uploads through a separate approved scope. Test type detection, quotas and temporary file cleanup. |
| Days 61–90 | WordPress Abilities API integration | Explicitly map approved abilities using least privilege and prove collisions and unscoped abilities cannot become callable. |
| Days 61–90 | Public compatibility matrix and contributor docs | Reproduce supported version combinations and client configuration examples in CI; document RTL and Multisite checks. |

Each item is tracked in the [roadmap issues](https://github.com/kasbonet/editorial-mcp-gate/issues?q=is%3Aissue+label%3Aroadmap).
