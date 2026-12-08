# FastComments for Joomla 3 tests

## Unit tests

```
composer install
vendor/bin/phpunit
```

They cover the library classes that do not need Joomla: `Settings`, `ArticleThread`, `K2Thread`, `SsoPayload`, `WebhookSignature`, `CommentNotification` and `Styles`. PHPUnit 9 needs PHP 7.3 or later; the package itself runs on PHP 5.6, which CI checks by linting every file under PHP 5.6 and running the integration tests on it.

## Integration tests

```
npm run build
node test/run-integration.mjs
```

The runner:

1. downloads K2's rolling release to `test/.cache/k2.zip`, once
2. starts a fresh stack from `test/docker-compose.yml`: Joomla 3, MariaDB, Mailpit and a mock FastComments API (`test/mock-api/server.mjs`), which records every request
3. installs Joomla with `test/fixtures/install-joomla.php`, since the Joomla 3 images leave the install to the browser: it imports the core schema, adds the admin user, writes `configuration.php` with mail pointed at Mailpit, and removes the installation folder
4. logs in to the administrator and installs K2, then `dist/pkg_fastcomments.zip`, through **Extensions > Manage > Install**, so the package's install script runs as it does for a site owner
5. runs `test/fixtures/seed.php`, which sets the plugin config and creates two categories, seven articles, two modules, a K2 category with K2's default options and three K2 items
6. runs `test/integration/*.test.mjs` one file at a time

| Option | Effect |
|---|---|
| `JOOMLA_IMAGE=joomla:3.9-php5.6-apache` | Joomla and PHP versions to test. Default `joomla:3.10-php7.4-apache`. |
| `--reuse` | Keep the running stack; only reinstall the package and reseed. |
| `--down` | Remove the stack afterwards. |
| `JOOMLA_PORT`, `MAILPIT_PORT`, `MOCK_API_PORT` | Host ports. Defaults 8088, 8098 and 9088, so this stack can run beside the one in FastComments for Joomla. |

With the stack up:

- Site: <http://localhost:8088>
- Admin: <http://localhost:8088/administrator>, user `admin`, password `AdminPass123456`
- Mail: <http://localhost:8098>
- Mock API requests: <http://localhost:9088/__requests>

The plugin's Site URL points at the mock API, so the noscript iframe and page sync go there; the widget scripts still load from the real CDN with the `demo` tenant.

Fixtures that change a running stack:

```
docker compose -f test/docker-compose.yml exec -u www-data joomla php /opt/fixtures/plugin-params.php '{"comment_style": "livechat"}'
docker compose -f test/docker-compose.yml exec -u www-data joomla php /opt/fixtures/plugin-enabled.php k2 0
docker compose -f test/docker-compose.yml exec -u www-data joomla php /opt/fixtures/extensions.php
```

Remove the stack with `docker compose -f test/docker-compose.yml down -v`.

## Upgrade test

```
npm run build
(cd ../fastcomments-joomla && npm run build)
node test/run-upgrade.mjs
```

Tests the documented route from this package to FastComments for Joomla:

1. installs Joomla 3.10 on PHP 7.4, this package (without K2, which does not run on Joomla 4) and the seed
2. upgrades the core to Joomla 4.4 the way Joomla's updater does: copies the Joomla 4.4 files from the official `joomla:4.4` image over the site, then runs the update model's finalisation (`test/fixtures/upgrade-core.php`) for the schema changes, the core update script and the removal of Joomla 3 files, and makes Cassiopeia the site template
3. runs `test/upgrade/*.test.mjs`: Joomla's updater offers FastComments for Joomla after the core upgrade and not before, the site still works for guests and logged-in users with this package installed, then FastComments for Joomla installs over it and keeps the settings, threads, SSO, modules, emails and page sync

`MAIN_PACKAGE` points at the package for Joomla 4.4 and later; the default is `../fastcomments-joomla/dist/pkg_fastcomments.zip`. The update manifest next to it, and this package's own, are copied into the site, and `test/fixtures/find-updates.php` points the two GitHub update server URLs at those copies before it asks Joomla for updates.

## Notes

- The fixtures run inside the Joomla container, so they are written for PHP 5.6 too.
- Joomla 3 sends every request to the web installer while `installation/` exists, which is why the install fixture removes it.
- The build clears the contents of `dist/` rather than the directory, so the bind mount survives rebuilds.
