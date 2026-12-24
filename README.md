# OneToMany SaaS Bundle

Install in a Symfony 8.2 application with Flex, PHP 8.5 and PDO PostgreSQL. Run these commands from the application root in the dev environment.

```sh
composer require 1tomany/saas-bundle
composer require --dev symfony/maker-bundle
php bin/console make:saas-project shop --domain=shop.example.org
```

To try an unpublished checkout by symlink, use these commands instead.

```sh
composer config repositories.saas path /absolute/path/to/saas-bundle
composer require 1tomany/saas-bundle:dev-master
composer require --dev symfony/maker-bundle
php bin/console make:saas-project shop --domain=shop.example.org
```

Flex registers the bundle. The `make:saas-project` command is available when the [Symfony Maker Bundle](https://symfony.com/bundles/SymfonyMakerBundle/current/index.html) is enabled. It writes missing files and keeps existing ones. It never runs the build or a deployment. Review and commit the generated files and Composer changes.

| Input                | Default                                                                                 |
| -------------------- | --------------------------------------------------------------------------------------- |
| `project`            | Lowercase project directory name, used for the deploy path and local database defaults  |
| `--domain`           | `APP_DOMAIN`, then the hostname from a public `DEFAULT_URI`, then an interactive prompt |
| `--repository`       | Git origin, falling back to `git@github.com:1tomany/<project>.git`                      |
| `--no-install-tools` | Omit the development tool setup when set                                                |

Use a credential-free HTTPS or SSH Git URL. For unattended installation, provide any missing values and add `--no-interaction`.

## Local build

The maker adds executable `build.sh`, `phinx.php` and a `migrations/` directory. With no `DATABASE_URL`, the local PostgreSQL role and database default to the project name on `127.0.0.1:5432`. Phinx reads Symfony’s environment files at runtime. For example, a project named shop can set this in `.env`.

```dotenv
DATABASE_URL="postgresql://shop@127.0.0.1:5432/shop?serverVersion=18&charset=utf8"
```

Keep passwords in untracked local configuration and URL-encode credentials. The test database uses the same connection and appends `_test` to the database name. When using Doctrine, configure the matching test database suffix.

**Running `./build.sh` drops and recreates both local databases after confirmation.** It installs Composer dependencies and npm packages when a `package.json` exists. The PostgreSQL administrator defaults to the current user. Set `DBSUDO` to override it and use standard PostgreSQL authentication. The build creates a login role if missing and leaves existing roles unchanged.

Both databases receive Phinx migrations. The build runs available Tailwind, assets, Messenger and fixture commands, then clears and warms Symfony caches. Use `--force` only for disposable local databases. To migrate without rebuilding, run `vendor/bin/phinx migrate -e dev` or `vendor/bin/phinx migrate -e test`.

## HTML errors

Edit `config/packages/onetomany_saas.yaml` to select the Twig template.

```yaml
onetomany_saas:
    error_template: 'error.html.twig'
```

The generated `templates/error.html.twig` receives a RICH `HttpError` as `error`. The response preserves the HTTP status and headers. RICH handles API errors first. Symfony handles rendering failures.

The maker also writes `src/EventListener/ExceptionListener.php`, which extends `AbstractExceptionListener` from this bundle. It logs exceptions with the level from `HttpError` and renders the error template for HTML requests. The bundle doesn't register a listener itself, so change the priorities, override the methods, or delete the file to use the default Symfony behavior.

## MJML emails

Install the Spatie library and MJML itself to render MJML files as Twig templates.

```sh
composer require spatie/mjml-php
npm install mjml
php bin/console twig:render-mjml
```

The command is only available when `spatie/mjml-php` is installed. Each `*.mjml` file in the source directory is written to the target directory with the extension `.html.twig`. Set these options to change the default directories.

```yaml
onetomany_saas:
    mjml:
        source_directory: '%twig.default_path%/emails/mjml'
        target_directory: '%twig.default_path%/emails'
```

## Deployment

Inspect `vendor/bin/dep config` and `vendor/bin/dep tree deploy` before deploying. The generated `deploy.php` targets `www-data` on the public hostname under `/srv/<project>/www`. It defaults to the latest version-sorted Git tag or HEAD when there are no tags.

Provision the production database and supply its `DATABASE_URL` through the server environment or `/srv/<project>/www/shared/.env.local`. If using a Symfony production secrets vault, provision its decryption key under `shared/config/secrets/prod/`. Deployer sets `APP_ENV=prod`, installs dependencies with `--no-dev`, and runs Phinx before switching the release symlink. The local rebuild command is unavailable in production.

## Development tools

The maker adds Deployer, Symfony AI Mate and the Symfony and Monolog extensions to the application's `require-dev`. It initializes [Mate](https://symfony.com/doc/current/ai/components/mate.html) and runs discovery, including the `mate-rich-bundle` skill shipped by `1tomany/rich-bundle`. Mate manages its configuration, agent instructions and skills in the application. Use `vendor/bin/mate discover` to refresh them and `vendor/bin/mate tools:list` to check available tools.

Run `composer flat` in this bundle checkout to format the code, run PHPStan and execute PHPUnit.
