Symfony Demo Application
========================

The "Symfony Demo Application" is a reference application created to show how
to develop applications following the [Symfony Best Practices][1].

Requirements
------------

  * PHP 8.0.2 or higher (`composer.json` requires `>=8.0.2`);
  * PDO-SQLite PHP extension enabled, plus the `intl`, `xml`, `xmlwriter` (needed
    by the tests) and `mbstring` extensions (on Ubuntu:
    `php-cli php-sqlite3 php-intl php-xml php-mbstring`; `php-xml` includes
    `xmlwriter`);
  * [Composer][5] **2.1** (Composer 2.2 and later stop `composer install` with an
    `allow-plugins` error for this `composer.lock`; the installation steps below
    download a separate Composer 2.1 just for this project), plus `git`,
    `curl` and `unzip`;
  * Node.js 14 and Yarn 1 to build the frontend assets (`node-sass` 4 does not
    build on newer Node.js). `node-sass` 4.14 only ships prebuilt binaries for
    x64; on Linux ARM64 it compiles from source, which also needs Python 2,
    `make` and a C++ compiler. Node.js 14 has no native Apple Silicon build:
    there, install the x64 Node.js 14 and run it under Rosetta 2, which also
    uses the prebuilt x64 `node-sass` binary;
  * and the [usual Symfony application requirements][2].

Installation
------------

`symfony new --demo` and `composer create-project symfony/symfony-demo` install
the latest upstream Symfony Demo, not this repository. Clone this repository
instead and install its dependencies:

```bash
$ git clone https://github.com/COG-GTM/-symfony-rest-sample-v7.0.git my_project
$ cd my_project/
$ curl -sSLo ~/composer-2.1.phar https://getcomposer.org/download/2.1.14/composer.phar
$ php ~/composer-2.1.phar install
$ yarn install
$ yarn build
```

Use the downloaded Composer 2.1 only for this project: running
`composer self-update 2.1.14` instead would downgrade your global Composer and
turn off its plugin approval for every project (and Ubuntu's packaged
Composer has no `self-update` command).

`yarn install` updates `yarn.lock` locally because the committed lock file is
out of date (`yarn install --frozen-lockfile` fails). `yarn build` is needed
because the compiled JavaScript files are not committed: without it, pages
load without their JavaScript. It also rewrites the committed
`public/build/entrypoints.json` and `public/build/manifest.json` and adds new
untracked files under `public/build/`, so expect those in `git status`.

The SQLite database with demo data is committed in `data/database.sqlite`, so
there's nothing else to configure.

Usage
-----

If you have [installed the Symfony binary][4], run this command from the
`my_project/` directory:

```bash
$ symfony serve
```

Then access the application in your browser at the URL it prints:
<http://127.0.0.1:8000> by default, or <https://127.0.0.1:8000> once you have
run `symfony server:ca:install` to enable TLS.

If you don't have the Symfony binary installed, run `php -S localhost:8000 -t public/`
to use the built-in PHP web server and open <http://localhost:8000>, or
[configure a web server][3] like Nginx or Apache to run the application.

Tests
-----

Execute this command from the `my_project/` directory to run tests (the first
run downloads PHPUnit 9.5 with Composer, so point it at the Composer 2.1
downloaded above):

```bash
$ COMPOSER_BINARY=~/composer-2.1.phar ./bin/phpunit
```

[1]: https://symfony.com/doc/current/best_practices.html
[2]: https://symfony.com/doc/current/reference/requirements.html
[3]: https://symfony.com/doc/current/cookbook/configuration/web_server_configuration.html
[4]: https://symfony.com/download
[5]: https://getcomposer.org/download/
