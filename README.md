# SaaS Bundle for Symfony

This bundle contains the boilerplate code I use to start, build, and deploy a new SaaS application with Symfony. It generates the files needed to build your project locally and deploy it with [Deployer](https://deployer.org), logs exceptions and renders them as HTML pages, converts [MJML](https://mjml.io) emails to Twig templates, and has a few traits for your Doctrine entities.

It's opinionated: it assumes you're using PostgreSQL for your database, [Phinx](https://phinx.org) for your migrations, and the [RICH Bundle](https://github.com/1tomany/rich-bundle) for your architecture.

## Installation

The bundle requires PHP 8.5, Symfony 8.2, and the `pdo_pgsql` extension. Install it using Composer:

```sh
composer require 1tomany/saas-bundle
```

The bundle integrates with the [Symfony Maker Bundle](https://symfony.com/bundles/SymfonyMakerBundle/current/index.html) to generate your project files. Install it as well if you haven't already:

```sh
composer require --dev symfony/maker-bundle
```

Finally, generate the files for your project:

```sh
php bin/console make:saas-project shop --domain=shop.com
```

See [`make:saas-project`](#makesaas-project) for more information on what this command does.

## Configuration

Below is the complete configuration for this bundle. The `make:saas-project` command creates a file named `onetomany_saas.yaml` in `config/packages/` that you can use to customize it for your Symfony application.

```yaml
onetomany_saas:
    error_template: 'error.html.twig'

    mjml:
        source_directory: '%twig.default_path%/emails/mjml'
        target_directory: '%twig.default_path%/emails'
```

#### `onetomany_saas.error_template`

The Twig template used to render an exception as an HTML page. It has access to a variable named `error`, which is an instance of the `OneToMany\RichBundle\Error\HttpError` class:

```twig
<h1>{{ error.getStatus }} {{ error.getTitle }}</h1>
<p>{{ error.getMessage }}</p>
```

This is only used by the exception listener created by the `make:saas-project` command. See [Handling exceptions](#handling-exceptions) for more information.

#### `onetomany_saas.mjml.source_directory`

The directory with the MJML files to render. Files in subdirectories are ignored.

#### `onetomany_saas.mjml.target_directory`

The directory where the rendered Twig templates will be written.

## Commands

### `make:saas-project`

Use this command to generate the files to build and deploy your project:

```sh
php bin/console make:saas-project shop --domain=shop.com --repository=git@github.com:1tomany/shop.git
```

This generates the following files:

```
config/
  packages/
    onetomany_saas.yaml
migrations/
src/
  EventListener/
    ExceptionListener.php
templates/
  error.html.twig
tests/
  bootstrap.php
.editorconfig
.envrc
.php-cs-fixer.dist.php
.prettierrc
.symfony-lsp.json
.symfony.local.yaml
build.sh
deploy.php
phinx.php
phpstan.dist.neon
phpunit.dist.xml
```

It also installs Deployer, [PHP CS Fixer](https://cs.symfony.com), [PHPStan](https://phpstan.org), [PHPUnit](https://phpunit.de), and [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html) with its Symfony and Monolog extensions as development dependencies. PHPUnit and its dependencies are upgraded to the latest version each time you run the command, even if your project already has it.

The command takes the name of the project as an optional argument. It's used for the path your application is deployed to and the default name of your local database, and defaults to the name of the project's directory. The command has the following options:

- `--domain` The public domain of your application. Defaults to the `APP_DOMAIN` environment variable, and then the host in the `DEFAULT_URI` environment variable. You'll be asked for it if neither is set.
- `--repository` The SSH or HTTPS URL of your Git repository. Defaults to the URL of the `origin` remote. You'll be asked for it if there isn't one. An HTTPS URL is converted to its SSH equivalent, like `git@github.com:1tomany/shop.git`.
- `--force` Overwrites any existing files after asking you to confirm it. Nothing is changed if you answer no or use the `--no-interaction` option.
- `--no-install-tools` Skips installing Deployer, PHP CS Fixer, PHPStan, PHPUnit, and Symfony AI Mate.

Existing files are not overwritten unless you use the `--force` option, so you can run the command multiple times to generate any missing files.

#### Handling exceptions

The generated `App\EventListener\ExceptionListener` class extends the `OneToMany\SaasBundle\EventListener\AbstractExceptionListener` class and does two things:

- `logKernelException()` Logs each exception using the level determined by the RICH Bundle.
- `onKernelException()` Renders the `onetomany_saas.error_template` template if the client prefers an HTML response.

The bundle does not register a listener itself, so this class is yours to change. Override either method to customize it, or delete the file to go back to the default Symfony behavior.

#### Deploying your project

Review the generated `deploy.php` file, and then deploy your project with Deployer:

```sh
vendor/bin/dep deploy
```

By default, this connects to your domain as the `www-data` user and deploys the latest Git tag to `/srv/<project>/www`. The `HEAD` of the repository is deployed if it doesn't have any tags. Phinx migrations are run right before the new release goes live.

You'll need to create the production database yourself. The generated `phinx.php` file only has the connections for your local databases, so it's shared between releases instead of being deployed with each one. Before you deploy for the first time, copy it to `/srv/<project>/www/shared/phinx.php` on the server and add an environment named `prod` with the connection to your production database.

Your application needs the connection as well. Add the `DATABASE_URL` environment variable to your [Symfony secrets](https://symfony.com/doc/current/configuration/secrets.html) or the `/srv/<project>/www/shared/.env.local` file on the server. If you use Symfony secrets, you'll also need to copy the production decryption key to `/srv/<project>/www/shared/config/secrets/prod/`.

If your project has a systemd unit to run Symfony Messenger, add it to your repository as `config/server/systemd/symfony-messenger.service`. It's installed and restarted each time you deploy. Change the `systemd_messenger_unit_path` setting in the `deploy.php` file to use a different location.

### `twig:render-mjml`

Use this command to render your MJML files as Twig templates. You'll need to install the MJML libraries from Spatie and npm first:

```sh
composer require spatie/mjml-php
npm install mjml
```

Next, run the command each time you change an MJML file:

```sh
php bin/console twig:render-mjml
```

Each file is rendered to a template with the same name. For example, `templates/emails/mjml/welcome.mjml` is rendered to `templates/emails/welcome.html.twig`.

## Building your project

> [!WARNING]
> The `build.sh` script drops and recreates your local databases, and does not ask you to confirm it.

Use the generated `build.sh` script to build your project from scratch:

```sh
./build.sh
```

The script does the following:

1. Stops the Symfony web server
2. Installs your Composer packages, and your npm packages if there is a `package.json` file in the root directory
3. Drops and recreates the PostgreSQL user and the development and test databases
4. Deletes the Redis streams if you're using `symfony/redis-messenger`
5. Clears and warms up the `dev` and `test` caches
6. Builds and installs your assets
7. Runs the Phinx migrations on both databases
8. Sets up the Messenger transports and loads your Doctrine fixtures if those commands are available

The script stops and displays the output of the first command that fails.

Use a database dump to import it into the development database instead of loading your fixtures:

```sh
./build.sh dump.sql
```

The databases and user are named after your project, and there isn't a password. These values are also in the `phinx.php` file, so be sure to change both. The following environment variables are available:

- `DBHOST` The host of the PostgreSQL server. Defaults to `127.0.0.1`.
- `DBSUDO` The PostgreSQL superuser that creates the databases. Defaults to the name of your system user.

You don't need to rebuild your project each time you add a migration. Use Phinx to run it instead:

```sh
vendor/bin/phinx migrate -e dev
vendor/bin/phinx migrate -e test
```

## Entity traits

The bundle has three traits for the code I end up writing in almost every Doctrine entity. They don't add any properties or columns, so your entity is responsible for defining those along with their getters and setters. The setters must return `static`.

| Trait             | Methods your entity must define                          |
| ----------------- | -------------------------------------------------------- |
| `StatusTrait`     | `getDisabledAt()` and `setDisabledAt()`                  |
| `StringableTrait` | `getId()`                                                |
| `TimestampTrait`  | `getCreatedAt()`, `setCreatedAt()`, and `setUpdatedAt()` |

All of them are in the `OneToMany\SaasBundle\Entity\Trait` namespace. Here's an entity that uses each one:

```php
<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use OneToMany\SaasBundle\Entity\Trait\StatusTrait;
use OneToMany\SaasBundle\Entity\Trait\StringableTrait;
use OneToMany\SaasBundle\Entity\Trait\TimestampTrait;

#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
class Account implements \Stringable
{
    use StatusTrait;
    use StringableTrait;
    use TimestampTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::BIGINT)]
    private ?int $id = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $disabledAt = null;

    public function __construct()
    {
        $this->resolveTimestamps();
    }

    #[ORM\PreUpdate]
    public function preUpdate(): void
    {
        $this->markAsUpdated();
    }

    // Getters and setters...
}
```

### `StatusTrait`

An entity is enabled until it has a disabled timestamp.

- `isEnabled()` Returns `true` if the disabled timestamp is `null`.
- `isDisabled()` Returns `true` if the disabled timestamp is not `null`.
- `markAsEnabled()` Sets the disabled timestamp to `null`.
- `markAsDisabled()` Sets the disabled timestamp to the current time. An existing timestamp is not changed.
- `toggleAccess(?bool $isEnabled)` Enables the entity if `true`, disables it if `false`, and does nothing if `null`.

### `StringableTrait`

Implements the `\Stringable` interface so it's easy to identify an entity in a log or exception message. An `Account` with an ID of 42 is converted to `Account(ID=42)`.

- `__toString()` Returns the name of the class and the ID of the entity.
- `toString()` An alias of `__toString()`.

### `TimestampTrait`

- `markAsCreated()` Sets the created timestamp to the current time. An existing timestamp is not changed.
- `markAsUpdated()` Sets the updated timestamp to the current time.
- `resolveTimestamps()` A private method that calls both. Use it in your constructor to ensure a new entity always has each timestamp.

## Credits

- [Vic Cherubini](https://github.com/viccherubini), [1:N Labs, LLC](https://1tomany.com)

## License

The MIT License
