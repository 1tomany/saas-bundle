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
build.sh
deploy.php
phinx.php
```

It also installs Deployer and [Symfony AI Mate](https://symfony.com/doc/current/ai/components/mate.html) with its Symfony and Monolog extensions as development dependencies.

The command takes the name of the project as an optional argument. It's used for the path your application is deployed to and the default name of your local database, and defaults to the name of the project's directory. The command has the following options:

- `--domain` The public domain of your application. Defaults to the `APP_DOMAIN` environment variable, and then the host in the `DEFAULT_URI` environment variable. You'll be asked for it if neither is set.
- `--repository` The SSH or HTTPS URL of your Git repository. Defaults to the URL of the `origin` remote. You'll be asked for it if there isn't one.
- `--no-install-tools` Skips installing Deployer and Symfony AI Mate.

Existing files are never overwritten, so you can run the command multiple times to generate any missing files.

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

You'll need to create the production database yourself. Add the `DATABASE_URL` environment variable to your [Symfony secrets](https://symfony.com/doc/current/configuration/secrets.html) or the `/srv/<project>/www/shared/.env.local` file on the server. If you use Symfony secrets, you'll also need to copy the production decryption key to `/srv/<project>/www/shared/config/secrets/prod/`.

### `saas:build`

> [!WARNING]
> This command drops and recreates your local databases. You'll be asked to confirm this unless you use the `--force` option.

Use this command to build your project from scratch. The easiest way to run it is with the generated `build.sh` script, which installs your Composer and npm packages first:

```sh
./build.sh
```

The command does the following:

1. Creates the PostgreSQL user if it doesn't exist
2. Drops and recreates the development and test databases
3. Runs the Phinx migrations on both databases
4. Runs the `tailwind:build`, `assets:install`, `messenger:setup-transports`, and `doctrine:fixtures:load` commands if they're available
5. Clears the `dev` and `test` caches

The connection is defined by the `DATABASE_URL` environment variable:

```env
DATABASE_URL="postgresql://shop@127.0.0.1:5432/shop?serverVersion=18&charset=utf8"
```

If it isn't set, a database and user named after your project on `127.0.0.1:5432` are used. The test database has the same name with a `_test` suffix.

The databases are created by the PostgreSQL user with the same name as your system user. Set the `DBSUDO` environment variable to use a different one:

```sh
DBSUDO=postgres ./build.sh
```

The command is only available in the `dev` environment, and refuses to run if the database isn't on your local machine.

You don't need to rebuild your project each time you add a migration. Use Phinx to run it instead:

```sh
vendor/bin/phinx migrate -e dev
vendor/bin/phinx migrate -e test
```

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
