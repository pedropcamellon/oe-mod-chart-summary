# Coding agent guide

## Module

- This is the OpenEMR Patient Chart Summary module. It generates AI-powered patient chart summaries.
- Make focused changes and preserve existing behavior unless the task requires a change.

## Layout

- `src/Controllers/` contains page and action controllers. `public/index.php` routes public actions through `src/Controllers/PublicActionMap.php` and the `*ActionController.php` classes.
- `src/Services/` contains application services. `src/Services/Providers/` contains `SummaryProviderInterface`, `ProviderSetting`, `ProviderRegistry`, `ProviderFactory`, and provider classes.
- `src/Models/` contains data models. `src/Utilities/` contains shared utilities, including `EntryPointRoots.php` for entry-point root discovery.
- `src/Helpers/` contains shared helpers.
- `templates/` contains Twig templates. `public/` contains entry points and assets; `public/assets/` contains CSS and JavaScript.
- `acl/` contains ACL setup and removal scripts. `table.sql` defines module tables.
- `tests/` contains PHPUnit tests, `tests/mocks/` contains test doubles, and `tests/manual/` contains manual test material.
- `docs/` contains product and developer guides.

## Runtime and tests

- The module supports PHP 8.0 through 8.x (`>=8.0` in Composer). Composer maps `OpenEMR\Modules\ChartSummary\` to `src/`.
- Run `./run-tests.sh` from the module root. It installs dependencies if PHPUnit is missing, then runs `./vendor/bin/phpunit --configuration phpunit.xml`.
- `phpunit.xml` bootstraps `tests/bootstrap.php` and discovers tests under `tests/`.
- Docker Compose provides `mysql`, `composer`, and `openemr` services. The OpenEMR image defaults to 7.0.0; set `OPENEMR_TAG` to test another tag. Database, site, and log volumes are isolated by tag.
- Run the PHPUnit suite on PHP 8.4 with `docker compose run --build --rm tests` or on PHP 8.0 with `docker compose run --build --rm tests-php80`. Both test services use the `test` profile and share the PHP-version build argument in `Dockerfile`.
- Run both PHPUnit versions with `composer test:matrix` and both PHPStan versions with `composer phpstan:matrix`.
- Run PHPStan on `src/` using the settings in `phpstan.neon` with `docker compose run --build --rm --entrypoint sh tests -c './vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=512M'`.
- Format PHP files with `composer format`; check formatting without changing files with `composer format:check`. Both run in the PHP 8.0 `tests-php80` container so formatting never introduces syntax newer than the minimum.
- Lint module PHP files with PHP 8.0. This skips `vendor/`, `node_modules/`, and `tools/`:
  `docker compose run --build --rm --entrypoint sh tests-php80 -c 'find . -type d \( -name vendor -o -name node_modules -o -name tools \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -l'`
- Lint all module PHP files with PHP 8.4. This skips `vendor/` and `node_modules/` and prints only errors:
  `docker run --rm -v "$PWD":/app -w /app php:8.4-cli sh -c 'find . -type d \( -name vendor -o -name node_modules \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -d error_reporting=E_ALL -d display_errors=1 -l' | awk '!/^No syntax errors/ { print; found=1 } END { if (found) exit 1 }'`
- Twig files use Prettier with the Twig plugin. Run `npm run check:twig` to check formatting. Run `npm run format:twig` only when you want to rewrite templates.
- Node.js is required for these npm scripts. Without Node.js on the host, run the check from the module root with:
  `docker run --rm -v "$PWD":/app -w /app node:22-alpine npm run check:twig`
- The optional `ollama` service uses the `local-llm` profile: `docker compose --profile local-llm up -d`.

## Naming and identifiers

- Use `ChartSummary`, `chartSummary`, `chart_summary`, or `chart-summary` in new names.
- Keep the install folder name `oe-module-chart-summary` and route constants unchanged.
- Run `composer dump-autoload` after namespace or autoload changes.

## Privacy and AI providers

- `ProviderRegistry` lists the supported provider classes. Provider-specific settings use normalized keys in `module_chart_summary_provider_settings`; shared settings use `module_chart_summary_config`.
- De-identify and verify patient data before any provider call. Never log secrets or PHI.
- The module is local-first. Cloud providers require a BAA.
- See [AI providers](docs/developer-guide.md#ai-providers) for provider architecture. Follow `.github/skills/add-ai-provider/SKILL.md` when adding or changing a provider.

## Coding conventions

- Prefer long, descriptive function and variable names, for example `$providerSettingDefinition` and `findSettingByKey()`. Avoid abbreviations and one-letter names except loop indexes.
- Keep PHP compatible with PHP 8.0 through 8.x. PHP 8.0 features are allowed: union and `mixed` types, `match`, nullsafe `?->`, named arguments, constructor property promotion, attributes, the `static` return type, and `str_contains`, `str_starts_with`, and `str_ends_with`.
- Do not use PHP 8.1+ features unless the minimum PHP version is raised: enums, `readonly` properties, the `never` return type, first-class callable syntax (`foo(...)`), `new` in initializers, pure intersection types, or `array_is_list`.
- Avoid PHP 8 deprecations: declare nullable parameters explicitly (`?Type $x = null`) and declare properties instead of using dynamic properties. Do not use `${var}` interpolation, optional parameters before required ones, or pass `null` to non-nullable built-in parameters.
- Use the `OpenEMR\Modules\ChartSummary` namespace for classes under `src/`.
- Follow nearby code style.
- Use OpenEMR global SQL functions (`sqlQuery`, `sqlStatement`, `sqlFetchArray`, `sqlStatementThrowException`), which are available in OpenEMR 7.0.0. Do not use the namespaced database query utility.
- Collect CSRF tokens for forms and verify them on writes. Use OpenEMR ACL checks for privileged actions.
- Render views with OpenEMR's Twig integration. Pass template data explicitly and keep auto-escaping enabled; do not build unsafe HTML.
- New PHP files use `@author Pedro P. Camellon <pedropcamellon@gmail.com>`, `@copyright Copyright (c) 2026 Pedro P. Camellon`, and `@license https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3`.
- Do not add dependencies unless the task needs them.

## Docs

- Keep `README.md` focused on product features, installation, and use. Use `docs/` for product and developer guides.
- Label unimplemented items **Planned**. Do not add per-file change logs.
- Check that related documentation still matches the code before you update it.

## Writing style

- Write clearly and directly. Prefer short sentences, familiar words, and active voice.
- Keep instructions specific and concise.

## Done checklist

- [ ] Tests: `docker compose run --rm tests`
- [ ] PHP 8.0 lint: `docker compose run --build --rm --entrypoint sh tests-php80 -c 'find . -type d \( -name vendor -o -name node_modules -o -name tools \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -l'`
- [ ] PHP 8.x lint: `docker run --rm -v "$PWD":/app -w /app php:8.4-cli sh -c 'find . -type d \( -name vendor -o -name node_modules \) -prune -o -type f -name "*.php" -print0 | xargs -0 -n1 php -d error_reporting=E_ALL -d display_errors=1 -l' | awk '!/^No syntax errors/ { print; found=1 } END { if (found) exit 1 }'`
- [ ] Twig check: `docker run --rm -v "$PWD":/app -w /app node:22-alpine npm run check:twig`
- [ ] PHPStan: `docker compose run --rm --entrypoint sh tests -c './vendor/bin/phpstan analyse --configuration=phpstan.neon --no-progress --memory-limit=512M'`
- [ ] Update related docs and the task DEV zone.
