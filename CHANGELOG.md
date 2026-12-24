# Changelog

## 0.0.1

This is the first release. It requires PHP 8.5, Symfony 8.2, and the `pdo_pgsql` extension.

- Add the `make:saas-project` command to generate the files to build and deploy a project. It also installs Deployer and Symfony AI Mate unless the `--no-install-tools` option is used. This command requires the `symfony/maker-bundle` package.
- Add the `saas:build` command to recreate the local PostgreSQL databases, run the Phinx migrations, and build the application. It is only available in the `dev` environment.
- Add the `twig:render-mjml` command to render MJML files as Twig templates. This command requires the `spatie/mjml-php` package.
- Add `OneToMany\SaasBundle\EventListener\AbstractExceptionListener` to log exceptions and render them as HTML pages. The bundle does not register a listener itself; the `make:saas-project` command generates one that extends this class.
- Add `OneToMany\SaasBundle\Helper\PhinxHelper` to create the Phinx environments from the `DATABASE_URL` environment variable
- Add the `StatusTrait`, `StringableTrait`, and `TimestampTrait` traits for Doctrine entities
- Add the `onetomany_saas.error_template`, `onetomany_saas.mjml.source_directory`, and `onetomany_saas.mjml.target_directory` options:

    ```yaml
    onetomany_saas:
        error_template: 'error.html.twig'

        mjml:
            source_directory: '%twig.default_path%/emails/mjml'
            target_directory: '%twig.default_path%/emails'
    ```
