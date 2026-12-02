<p align="center">
    <a href="https://github.com/yiisoft" target="_blank">
        <img src="https://avatars0.githubusercontent.com/u/993323" height="100px">
    </a>
    <h1 align="center">Yii 2 Basic Project Template</h1>
    <br>
</p>

Yii 2 Basic Project Template is a skeleton [Yii 2](http://www.yiiframework.com/) application best for
rapidly creating small projects.

The template contains the basic features including user login/logout and a contact page.
It includes all commonly used configurations that would allow you to focus on adding new
features to your application.

[![Latest Stable Version](https://img.shields.io/packagist/v/yiisoft/yii2-app-basic.svg)](https://packagist.org/packages/yiisoft/yii2-app-basic)
[![Total Downloads](https://img.shields.io/packagist/dt/yiisoft/yii2-app-basic.svg)](https://packagist.org/packages/yiisoft/yii2-app-basic)
[![build](https://github.com/yiisoft/yii2-app-basic/workflows/build/badge.svg)](https://github.com/yiisoft/yii2-app-basic/actions?query=workflow%3Abuild)

DIRECTORY STRUCTURE
-------------------

      assets/             contains assets definition
      commands/           contains console commands (controllers)
      config/             contains application configurations
      controllers/        contains Web controller classes
      mail/               contains view files for e-mails
      models/             contains model classes
      runtime/            contains files generated during runtime
      tests/              contains various tests for the basic application
      vendor/             contains dependent 3rd-party packages
      views/              contains view files for the Web application
      web/                contains the entry script and Web resources



REQUIREMENTS
------------

- PHP 8.3 or newer, with the extensions
  - `pdo_pgsql` (database)
  - `intl` — without it the formatter falls back to English day and month names, e.g. in the date above the navbar
  - `gd` (image thumbnails), `json`, `simplexml`, `xmlwriter`
- PostgreSQL (14 in the Docker setup)
- Apache with `mod_rewrite` (or another web server pointing to `web/`)
- Composer

On Debian/Ubuntu, for example:

    sudo apt install php8.3 php8.3-pgsql php8.3-intl php8.3-gd php8.3-xml
    sudo systemctl restart apache2

Check the extensions with `php -m`, and for the web server's PHP with `phpinfo()`, the two can differ.
The Docker image (`yiisoftware/yii2-php:8.3-apache`) already has all of them.


NEW MACHINE CHECKLIST (local development with Docker)
-----------------------------------------------------

`docker compose up` starts the containers, but these steps are not done by it. In this order:

1. **Local config files** (gitignored, from `sample/`):

       cp sample/db_local.php config/db_local.php   # then set: pgsql:host=db;dbname=eszleles, keltom / admin
       cp sample/smtp.php config/smtp.php           # required by both the web and the console config
       cp sample/params_local.php config/params_local.php   # optional: local feature flags
       cp sample/social.php config/social.php       # optional: Google/Facebook login keys

2. **Folders** that must be writable by the containers. On macOS (Docker Desktop) Docker creates a missing mounted
   folder writable for everyone; **on Linux it creates it as root**, so make them first:

       mkdir -p runtime/science-fits/incoming runtime/science-fits/previews runtime/science-fits/catalogs \
                web/uploads/thumbnails web/uploads/medium
       chmod -R 0777 runtime web/uploads web/assets

3. **Containers and PHP dependencies:**

       docker compose up -d db php memcached
       docker compose run --rm php composer install

4. **Database.** It starts empty (the data of an existing machine is in its `my-db` Docker volume: copy it with
   `pg_dump` / `psql` if you need it). Make the worker's role before migrating, the migrations grant its rights:

       docker compose exec db psql -U keltom -d eszleles -c "CREATE ROLE science_worker LOGIN PASSWORD 'science'"
       docker compose exec php php yii migrate --interactive=0
       docker compose exec php php yii seed          # optional: deep sky observations from seed/megfigyelesek.csv

   Made the role later? `php yii science/grant`.

5. **The science worker** (plate solving, Műhely): the astrometry.net index files (~0.7 GB, not in git), then the
   container:

       science/download-index.sh science/index 4107 4108 4109 4110 4111 4112 4113 4114 4115 4116 4117 4118 4119 5206
       docker compose up -d --build science
       docker compose logs -f science

   Add `5205 5204 5203` to the index list for fields smaller than ~20′ (long focal lengths). More:
   `README-tudomany.md`, FITS uploads: `README-valtozocsillagok.md`.

6. **Browse** http://localhost (or any name pointing to it, e.g. `127.0.0.1 obs.test` in `/etc/hosts`: the home URL
   follows the host).
   Uploaded images (`web/uploads`) are not in git either; without them the observations have no pictures.


INSTALLATION
------------

### Install via Composer

If you do not have [Composer](http://getcomposer.org/), you may install it by following the instructions
at [getcomposer.org](http://getcomposer.org/doc/00-intro.md#installation-nix).

You can then install this project template using the following command:

~~~
composer create-project --prefer-dist yiisoft/yii2-app-basic basic
~~~

Now you should be able to access the application through the following URL, assuming `basic` is the directory
directly under the Web root.

~~~
http://localhost/basic/web/
~~~

### Install from an Archive File

Extract the archive file downloaded from [yiiframework.com](http://www.yiiframework.com/download/) to
a directory named `basic` that is directly under the Web root.

Set cookie validation key in `config/web.php` file to some random secret string:

```php
'request' => [
    // !!! insert a secret key in the following (if it is empty) - this is required by cookie validation
    'cookieValidationKey' => '<secret random string goes here>',
],
```

You can then access the application through the following URL:

~~~
http://localhost/basic/web/
~~~


### Install with Docker

Update your vendor packages

    docker-compose run --rm php composer update --prefer-dist
    
Run the installation triggers (creating cookie validation code)

    docker-compose run --rm php composer install    
    
Start the container

    docker-compose up -d
    
You can then access the application through the following URL:

    http://127.0.0.1:8000

**NOTES:** 
- Minimum required Docker engine version `17.04` for development (see [Performance tuning for volume mounts](https://docs.docker.com/docker-for-mac/osxfs-caching/))
- The default configuration uses a host-volume in your home directory `.docker-composer` for composer caches


CONFIGURATION
-------------

### Database

Edit the file `config/db.php` with real data, for example:

```php
return [
    'class' => 'yii\db\Connection',
    'dsn' => 'mysql:host=localhost;dbname=yii2basic',
    'username' => 'root',
    'password' => '1234',
    'charset' => 'utf8',
];
```

**NOTES:**
- Yii won't create the database for you, this has to be done manually before you can access it.
- Check and edit the other files in the `config/` directory to customize your application as required.
- Refer to the README in the `tests` directory for information specific to basic application tests.


TESTING
-------

Tests are located in `tests` directory. They are developed with [Codeception PHP Testing Framework](http://codeception.com/).
By default there are 3 test suites:

- `unit`
- `functional`
- `acceptance`

Tests can be executed by running

```
vendor/bin/codecept run
```

The command above will execute unit and functional tests. Unit tests are testing the system components, while functional
tests are for testing user interaction. Acceptance tests are disabled by default as they require additional setup since
they perform testing in real browser. 


### Running  acceptance tests

To execute acceptance tests do the following:  

1. Rename `tests/acceptance.suite.yml.example` to `tests/acceptance.suite.yml` to enable suite configuration

2. Replace `codeception/base` package in `composer.json` with `codeception/codeception` to install full featured
   version of Codeception

3. Update dependencies with Composer 

    ```
    composer update  
    ```

4. Download [Selenium Server](http://www.seleniumhq.org/download/) and launch it:

    ```
    java -jar ~/selenium-server-standalone-x.xx.x.jar
    ```

    In case of using Selenium Server 3.0 with Firefox browser since v48 or Google Chrome since v53 you must download [GeckoDriver](https://github.com/mozilla/geckodriver/releases) or [ChromeDriver](https://sites.google.com/a/chromium.org/chromedriver/downloads) and launch Selenium with it:

    ```
    # for Firefox
    java -jar -Dwebdriver.gecko.driver=~/geckodriver ~/selenium-server-standalone-3.xx.x.jar
    
    # for Google Chrome
    java -jar -Dwebdriver.chrome.driver=~/chromedriver ~/selenium-server-standalone-3.xx.x.jar
    ``` 
    
    As an alternative way you can use already configured Docker container with older versions of Selenium and Firefox:
    
    ```
    docker run --net=host selenium/standalone-firefox:2.53.0
    ```

5. (Optional) Create `yii2basic_test` database and update it by applying migrations if you have them.

   ```
   tests/bin/yii migrate
   ```

   The database configuration can be found at `config/test_db.php`.


6. Start web server:

    ```
    tests/bin/yii serve
    ```

7. Now you can run all available tests

   ```
   # run all available tests
   vendor/bin/codecept run

   # run acceptance tests
   vendor/bin/codecept run acceptance

   # run only unit and functional tests
   vendor/bin/codecept run unit,functional
   ```

### Code coverage support

By default, code coverage is disabled in `codeception.yml` configuration file, you should uncomment needed rows to be able
to collect code coverage. You can run your tests and collect coverage with the following command:

```
#collect coverage for all tests
vendor/bin/codecept run --coverage --coverage-html --coverage-xml

#collect coverage only for unit tests
vendor/bin/codecept run unit --coverage --coverage-html --coverage-xml

#collect coverage for unit and functional tests
vendor/bin/codecept run functional,unit --coverage --coverage-html --coverage-xml
```

You can see code coverage output under the `tests/_output` directory.
