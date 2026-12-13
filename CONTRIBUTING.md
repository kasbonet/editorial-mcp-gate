# Contributing

Start with the [roadmap](ROADMAP.md) or an open issue. Discuss behavioral changes before writing a large patch. Include reproduction details for bugs and describe the relevant WordPress role, Multisite context, and MCP revision.

- Install PHP 8.2+, Composer and Node 22. Run `composer install` and `npm ci`.
- Run `composer lint` and `composer test` from the repository root.
- To run the HTTP tests, download an official WordPress ZIP and create a fresh disposable MySQL or MariaDB database. Set `EMG_WORDPRESS_ZIP`, `EMG_TEST_URL=http://127.0.0.1:8914`, `EMG_DB_NAME`, `EMG_DB_USER`, `EMG_DB_PASSWORD` and `EMG_DB_HOST`. Run `bash scripts/test-wordpress.sh`. With a separate empty database, set `EMG_TEST_MULTISITE=1` for network mode.
- Add a regression test when changing authorization, routing, approval or output behavior. Run tests on a disposable fixture with synthetic content.
- Follow the pull request template. Contributions are licensed under GPL-3.0-only.

Use [private security reporting](SECURITY.md) for vulnerabilities.
