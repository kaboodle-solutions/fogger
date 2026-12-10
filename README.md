# *Fogger* - GDPR friendly database masker

## Purpose

*Fogger* is a tool that solves the problem of data privacy. When developers need to work with production data but are obliged to comply with GDPR regulations they need a way to get the database copy with all the sensitive data masked. And while you can always write your own, custom solution to the problem - **you don't have to anymore** - with *fogger* you are covered.

Apart from masking data you can also subset or even exclude some tables. Don't worry for the relations with foreign keys, *fogger* will refine database so everything is clean and shiny.  

You can configure various masking and subsetting strategies, and when what *fogger* has to offer is not enough - you can easily extend it with your own strategies.

## How to use the docker image

*Fogger* requires docker environment, redis for caching and two databases: source and target. You can set up this stack using for example this docker-compose file: 
```
version: '2.0'
services:
  fogger:
    image: tshio/fogger:latest
    volumes:
    - .:/fogger
    environment:
      SOURCE_DATABASE_URL: mysql://user:pass@source:3306/source
      TARGET_DATABASE_URL: mysql://user:pass@target:3306/target
      REDIS_URL: redis://redis
  worker:
    image: tshio/fogger:latest
    environment:
      SOURCE_DATABASE_URL: mysql://user:pass@source:3306/source
      TARGET_DATABASE_URL: mysql://user:pass@target:3306/target
      REDIS_URL: redis://redis
    restart: always
    command: fogger:consumer --messages=200
  redis:
    image: redis:4
  source:
    volumes:
    - ./dump.sql:/docker-entrypoint-initdb.d/dump.sql
    environment:
      MYSQL_DATABASE: source
      MYSQL_PASSWORD: pass
      MYSQL_ROOT_PASSWORD: pass
      MYSQL_USER: user
    image: mysql:5.7
  target:
    environment:
      MYSQL_DATABASE: target
      MYSQL_PASSWORD: pass
      MYSQL_ROOT_PASSWORD: pass
      MYSQL_USER: user
    image: mysql:5.7
```
Note: 
  - we are mapping volume to fogger's and worker's `/fogger` directory - so the config file would be accessible both in container and in our host filesystem
  - we are importing database content from `dump.sql`
     
Of course you can modify and adjust the settings to your needs - for example - instead of importing database from dump file you can pass the existing database url to `fogger` and `worker` containers in the env variables.

Now we can spin up the set-up by `docker-compose up -d`. If the database is huge and you want to speed up the process you can spawn additional workers executing `docker-compose up -d --scale=worker=4` instead. Give it a few seconds for the services to spin up then you can start with *Fogger*:

*Fogger* gives you three CLI commands:

* `docker-compose run --rm fogger fogger:init` will connect to your source database and prepare a boilerplate configuration file with the information on tables and columns in your database. This configuration file is a place where you define which column should be masked (and how) and which tables should be subsetted. See [example config file](Example config file).
* `docker-compose run --rm fogger fogger:run` is the core command that will orchestrate the copying, masking and subsetting of data. The actual copying will be done by background worker that can scale horizontally. Before `run` is executed, make sure that the config file has been modified to your needs. Available subset and mask strategies has been described below. 
* `docker-compose run --rm fogger fogger:finish` will recreate indexes, refine database so that all the foreign key constraints are still valid, and then recreate them as well. This command runs automatically after run so you need to execute it only when you have stopped the `run` command with `ctrl-c`.
* it's done - the masked and subsetted data are in a target database. You can do whatever you please with it. For example: `docker-compose exec target /usr/bin/mysqldump -u user --password=pass target > target.sql` will save the dump of masked database in your filesystem.           

### Example config file

```
tables:
  posts:
    columns:
      title: { maskStrategy: starify, options: { length: 12 } }
      body: { maskStrategy: faker, options: { method: "sentences" } }
    subsetStrategy: tail
    subsetOptions: { length: 1000 }
  comments:
    columns:
      comment: { maskStrategy: faker, options: { method: "sentences" } }
  users:
    columns:
      email: { maskStrategy: faker, options: { method: "safeEmail" } }
excludes:
    - logs
```
This is an example of config file. The boilerplate based on your database schema will be generated for you by `fogger:init`, all you have to do is fill in the mask strategies on the columns that you want masked and subset strategies on the tables for which you only want fraction of the rows. 

For the clarity and readability of the config files, all the tables that will not be changed can be omitted. They will be copied as they are. Similarly you can omit columns that are not to be masked. Tables from the `excludes` section will exist in the target database, but will be empty. 

### List of available strategies

#### Masking data

* hashify - will save the MD5 hash instead of data - you can pass optional argument: `template`
    
    `email: { maskStrategy: "hashify", options: { template: "%s@example.com" } }`

* starify - will save the 10 stars instead of data - you can pass optional argument: `length` to override default 10
    
    `email: { maskStrategy: "starify", options: { }`

* echo - will save the given text instead of data (null values stay null; unlike the other masks, empty strings are replaced too). The `text` option is required; without it the chunk fails with `Mask echo requires option "text" to be set`
    
    `notes: { maskStrategy: "echo", options: { text: "redacted" } }`

* jsonwhitelist - for columns holding a JSON object, keeps only the fields listed in `whitelist` and removes the rest. The JSON type is kept: an object with no matching fields becomes `{}`, a JSON list becomes `[]`. Null and empty values stay as they are. Invalid JSON or a JSON scalar (e.g. `"text"`, `5`) fails the chunk with an error; the error does not include the value
    
    `settings: { maskStrategy: "jsonwhitelist", options: { whitelist: ["theme", "language"] } }`

* faker - will use a marvelous [faker](https://github.com/fzaninotto/Faker) library. Pass the `method` of faker that you want to use here as an option. 

    `email: { maskStrategy: "faker", options: { method: "safeEmail" }`
    `date: { maskStrategy: "faker", options: { method: "date", arguments: ["Y::m::d", "2017-12-31 23:59:59"] }`
    
#### Subsetting data

* range - only copy those rows, where `column` is between `min` and `max`
```
subsetStrategy: range
subsetOptions: { column: "createdAt", min: "2018-01-01 00:00", max: "2018-01-31 23:59:59" }
```

* head and tail - only copy `length` first / last rows
```
subsetStrategy: head
subsetOptions: { length: 1000 }
```
or
```
subsetStrategy: tail
subsetOptions: { length: 1000 }
```

### Under the hood

If you are interested what really happens: 

* source database schema without indices and foreign keys is copied to target
* data is divided into chunks (this includes query modification for subsetting). Chunks are processed by background workers (using RabbitMQ) 
* during copying sensitive data is substituted for masked version - in order to keep the substituted values consistent, redis is used as a cache
* when all data is copied, *fogger* will recreate indices 
* refining cleans up database removing (or setting to null) relations that point to excluded or subsetted table rows
* the last step is to recreate foreign keys 

### ENUM and SET columns (MySQL)

*Fogger* uses Doctrine DBAL 2.x, which has no `ENUM` or `SET` type (native `ENUM` support only arrived in DBAL 4.2, which needs PHP 8.1+). Support is added in two parts:

1. **Reading the source schema** - `config/packages/doctrine.yaml` maps both types to DBAL's `string` type on the `source` and `target` connections:

   ```yaml
   mapping_types:
       enum: string
       set: string
   ```

   Without this, DBAL throws `Unknown database type enum requested` when it inspects the source schema, and the `fogger:run` and `fogger:finish` commands fail to register.

2. **Keeping the real type on the target** - with the mapping alone, these columns would be created on the target as `VARCHAR(255)`. To avoid that, `SchemaManipulator::copySchemaDroppingIndexesAndForeignKeys()` calls `preserveMysqlEnumAndSetColumns()` for each table. It reads the source's `information_schema.COLUMNS` for `enum`/`set` columns and sets a custom column definition rebuilt from:
   * `COLUMN_TYPE` (e.g. `enum('new','paid')`), used as MySQL renders it
   * character set and collation
   * `NULL` / `NOT NULL`
   * default value (including expression defaults, MySQL 8.0.13+)
   * column comment

   This only runs when both source and target are MySQL. In other cases the columns are copied as `VARCHAR(255)`.

Consequences to be aware of:

* masks applied to `ENUM`/`SET` columns must produce values from the allowed list; in strict SQL mode an invalid value makes the insert fail rather than being stored silently
* the type mappings make DoctrineBundle detect the database platform when a connection is created. To avoid connecting during `cache:clear` (e.g. at image build), the server versions are configured with `SOURCE_SERVER_VERSION` (default `8.4`) and `TARGET_SERVER_VERSION` (default `8.0`). Set these to match your servers - for example the Postgres test setup uses `10`

The behaviour is covered by `features/Run/Data/copyEnumAndSet.feature` (MySQL only, tagged `@mysql`). To run it on its own with full output:

```
docker-compose -f docker-compose.yml -f docker-compose.override.yml -f docker-compose.test-mysql.yml \
  run --rm --entrypoint=php app vendor/bin/behat features/Run/Data/copyEnumAndSet.feature --format=pretty -vvv
```

If DBAL is upgraded to 4.2+, the `ENUM` handling can be replaced by DBAL's native `EnumType`, but `SET` would still need the custom handling.

## Running the tests

The tests run in Docker: Behat scenarios in `features/` (end to end, against real source and target databases) and phpspec specs in `spec/` (unit tests).

### First-time setup

```
cp docker-compose.override.yml.dist docker-compose.override.yml
make install
```

* the Makefile always includes `docker-compose.override.yml`, which is gitignored; the `.dist` copy is an empty template you can add local overrides to
* the `app` container mounts the checkout over `/app`, which hides the `vendor/` built into the image - `make install` runs `composer install` in the container so `vendor/` exists in your checkout

### Running the full suites

```
make test-mysql      # source MySQL 8.4, target MySQL 8.0
make test-postgres   # source and target Postgres (latest)
make test            # both
```

Each target starts its databases, runs Behat and then phpspec. If Behat fails, `make` stops there, so phpspec only runs once Behat passes.

* the MySQL test databases (`docker-compose.test-mysql.yml`) enable `mysql_native_password` for the test user and `local_infile` on the target (needed by `LOAD DATA LOCAL INFILE`). These only take effect when the containers are first created; after changing them, recreate the containers:

  ```
  docker-compose -f docker-compose.yml -f docker-compose.override.yml -f docker-compose.test-mysql.yml \
    up -d --force-recreate mysql_test_source mysql_test_target
  ```

* scenarios tagged `@mysql` use MySQL-specific SQL and are excluded from the Postgres run
* the Postgres compose file sets `SOURCE_SERVER_VERSION`/`TARGET_SERVER_VERSION` so Doctrine doesn't assume the MySQL defaults

### Running part of the suite with full output

With the databases already running (e.g. after `make test-mysql`), one feature file, or one scenario by line number:

```
docker-compose -f docker-compose.yml -f docker-compose.override.yml -f docker-compose.test-mysql.yml \
  run --rm --entrypoint=php app vendor/bin/behat features/Run/Data/copyEnumAndSet.feature --format=pretty -vvv

docker-compose -f docker-compose.yml -f docker-compose.override.yml -f docker-compose.test-mysql.yml \
  run --rm --entrypoint=php app vendor/bin/behat features/Run/Data/copyEnumAndSet.feature:7 --format=pretty -vvv
```

phpspec, for all specs or one file:

```
docker-compose -f docker-compose.yml -f docker-compose.override.yml -f docker-compose.test-mysql.yml \
  run --rm --entrypoint=php app vendor/bin/phpspec run spec/Fogger/Mask/EchoMaskSpec.php --format=pretty -vvv --no-interaction
```

When a step checking command output fails, the failure message includes the command's full output (Fogger reports errors there, e.g. `There has been an error: ...`). To see the output of a passing command too, add the step `Then print commands output` after it.

## Contributing

Feel free to contribute to this project! Just fork the code, make any updates and let us know!
