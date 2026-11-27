# Changelog

## [Unreleased](https://codefloe.com/celema/quma/compare/0.13.0...HEAD)

No notable changes since the last release.

## [0.13.0](https://codefloe.com/celema/quma/src/tag/0.13.0) (2026-11-27)

### Added

- `db:add-migration --namespace=<name>` creates the migration in the first directory of that namespace instead of the first configured one.

## [0.12.0](https://codefloe.com/celema/quma/src/tag/0.12.0) (2026-11-17)

### Breaking

- `Connection::onExecute()` adds a hook instead of replacing the one added before, like the new hook methods below, so that a library and the application can each register their own. Hooks run in the order they were added. `Connection::$executionHook` is now `$executionHooks`, a list.

### Added

- `Connection::onConnect()` calls a function with the `Database` after every connect, also when Quma replaces a broken or old connection, for example to set the search path, the time zone, or SQLite pragmas.
- `Connection::credentialsFrom()` resolves the username and password at every connect, for credentials that expire, such as cloud IAM tokens or dynamic secrets.
- `Database::afterCommit()` calls a function once the open transaction is committed, for side effects such as mail or external queues. A rollback, or the failure of the nested block that registered it, discards it. Outside a transaction it runs at once.
- `Database::isolate()` opens a transaction for a test that the code under test does not see, and `discard()` rolls it back with all the work in it. Inside it, the code's `begin()`, `commit()`, and `rollback()` work on a savepoint, `transaction()` starts on one, `afterCommit()` runs its callbacks when the code's own transaction commits, and `reset()` and `disconnect()` end only that transaction.
- `Connection::beforeMigrations()` calls a function before the first pending migration of each namespace, inside the run's transaction, for example to create the schema the namespace's migrations write to. It is not recorded, does not depend on file names, and is not called by a plan.
- `Connection::afterMigrations()` calls a function with the ids of the applied migrations once per run, after the last migration and inside the run's transaction, for example to grant rights on new tables or to refresh materialized views. A run that applied nothing or failed does not call it, and an exception it throws fails the run.
- Concurrent `db:migrations` runs on the same migrations table wait for each other, so containers that migrate when they start apply each migration once. PostgreSQL uses an advisory lock and runs the transaction at `READ COMMITTED`, so that a waiting run sees the migrations applied before, MySQL a named lock, and SQLite begins the run's transaction immediately. A MySQL run that cannot get the lock stops with an error.

### Changed

- The runner creates the migrations table after taking the lock, also on MySQL, and checks for it again then. `Migrations\RunOptions` no longer takes whether the table exists.

## [0.11.0](https://codefloe.com/celema/quma/src/tag/0.11.0) (2026-11-17)

### Added

- `Connection::migrationOrder()` names the namespaces `db:migrations` runs without `--namespace`, in order. On SQLite and PostgreSQL the whole run is one transaction, for `--apply` and `--test-run`, so a failing migration in any namespace leaves the database unchanged. The plan lists the pending migrations of every namespace.

### Changed

- The plan of `db:migrations` lists pending migrations by the id they are recorded with, so a migration of a namespace other than `default` shows its prefix, such as `feature:000001-users.sql`.
- `Migrations\Runner::run()` and `Migrations\Plan::show()` take the migrations keyed by namespace instead of one namespace and its migrations.

## [0.10.0](https://codefloe.com/celema/quma/src/tag/0.10.0) (2026-11-06)

### Breaking

- `Query::len()` no longer executes a query that has already run. It returns the row count of the latest run, so `run()` followed by `len()` no longer repeats a write. Call `run()` to execute a query again.
- A query with a missing parameter throws the new `Celema\Quma\Exception\MissingParameter`, an `InvalidArgumentException` that names the parameter and the script, before it reaches PDO. SQLite used to bind `NULL` silently, which code may have relied on, and the other drivers reported a syntax error.
- The constants `Query::PATTERN_STRING`, `PATTERN_BLOCK`, `PATTERN_COMMENT_MULTI`, and `PATTERN_COMMENT_SINGLE` are removed.

### Added

- A failing statement or transaction call throws `Celema\Quma\Exception\QueryFailed` or one of its subclasses, whichever the driver: `UniqueViolation`, `ForeignKeyViolation`, `NotNullViolation`, `CheckViolation`, and `ExclusionViolation` under `IntegrityViolation`, and `DataError`, `TransactionConflict`, and `ConnectionLost`. They hold the `$script` and the `$constraint`. All extend `PDOException` and keep the driver's message, code, and `errorInfo`, so existing catch blocks keep working.
- `Query::stream()` lets the server send a large result while the loop runs, which `lazy()` does not do on MySQL and PostgreSQL, whatever its documentation claimed. While a stream is open, other statements through the same `Database` throw `Celema\Quma\Exception\StreamOpen`. On PostgreSQL this needs PHP 8.5.10, as lazy fetching in `pdo_pgsql` before that version can crash PHP or block the next statement; older versions load the whole result first.
- `Connection::onExecute()` calls a function with an `Execution` after every statement, also a failed one: the script, SQL, duration, row count, and error, without the bound values.
- A named array directly after `IN` or `NOT IN`, like `WHERE id IN :ids`, becomes one placeholder per element on every driver. An empty array throws `InvalidArgumentException`. Elsewhere an array is still JSON-encoded.
- `Database::transaction()` runs a function atomically, with a savepoint when a transaction is already open, and returns its result. `commit()` and `rollback()` throw inside such a block.

### Fixed

- A quote in a comment of a `.tpql` file no longer hides the named parameters up to the next quote. They were dropped before binding, which caused a syntax error on MySQL and PostgreSQL and silently bound `NULL` on SQLite. The same applies to `$$` in a comment or string.
- Finding the named parameters of a `.tpql` file and debug interpolation follow the syntax of the driver: backslash escapes, `#` comments, and `--` without whitespace as an operator on MySQL, `E''` strings and `$tag$` blocks on PostgreSQL, and backtick identifiers on MySQL and SQLite and `[...]` identifiers on SQLite. A MySQL server with `NO_BACKSLASH_ESCAPES` is read as if the mode were off.
- Debug interpolation no longer skips parameters after such a quote or leaves `___CHUCK_REPLACE_` tokens in its output.
- A `.tpql` file whose comments or `$$` blocks exceed PCRE's backtrack limit, from about 1 MB, no longer loses all its named parameters. Ordinary comments and blocks of that size now work, and if the limit is still reached, for example by millions of `*` in a comment, Quma throws a `RuntimeException` naming the file.

## [0.9.0](https://codefloe.com/celema/quma/src/tag/0.9.0) (2026-10-22)

### Breaking

- `PdoConfig::effectiveOptions()` takes the PDO driver name, as the defaults depend on it.

### Added

- `Database` throws `Celema\Quma\Exception\ConnectionFailed` when PDO cannot open the connection, so an application can tell an unreachable or misconfigured database from a failed query, for example to answer 503. It extends `PDOException`, so `catch (PDOException)` blocks still catch it, and keeps the driver's code and `errorInfo`. Its message starts with "Could not connect to the database:" followed by the driver's message.

### Changed

- `PDO::ATTR_TIMEOUT` defaults to 5 seconds for MySQL and PostgreSQL, so connecting to a server that does not answer fails after 5 seconds instead of PDO's 30. Set the option to wait longer. SQLite reads the attribute as how long to wait for a locked database and keeps PDO's default.

## [0.8.1](https://codefloe.com/celema/quma/src/tag/0.8.1) (2026-10-16)

### Changed

- Requires `celema/console` 0.7.

## [0.8.0](https://codefloe.com/celema/quma/src/tag/0.8.0) (2026-10-15)

### Added

- A PHPStan 2 extension types `$db->folder` as `Folder`, `$db->folder->script` as `Script`, and `$db->folder->script(...)` as `Query`, as Psalm already does. Before, PHPStan reported every folder access as an undefined property. phpstan/extension-installer includes it automatically; otherwise include `vendor/celema/quma/phpstan/extension.neon`.

## [0.7.0](https://codefloe.com/celema/quma/src/tag/0.7.0) (2026-10-15)

### Breaking

- Requires `celema/console` 0.6. The commands declare their arguments and options as typed `__invoke()` parameters, and usage errors exit with code 2; `db:migrations --apply --test-run` is one now.
- `Commands::get()` returns the commands as lazy factories keyed by class name instead of a `Celema\Console\Commands` collection, which the new console release removes. `new Runner(Commands::get($conn))` keeps working; `$commands->add(...)` on the result becomes `$runner->add(Commands::get($conn))`.
- `Environment` no longer reads `--conn` and `--stacktrace` from `$_SERVER['argv']`. It takes the connection key and the stack trace flag as constructor arguments, `new Environment($connections, $options, connection: 'reporting', showStacktrace: true)`, and the commands pass their options. Code that relied on the global, such as a runner given its own argument vector, selected the wrong connection before.

### Changed

- Errors and warnings print as red and yellow lines through the new console output methods; the lines below an error, such as the exception message, the stack trace, or a list of paths, stay plain. The `db:migrations --test-run` confirmation prompts only when both input and output are terminals, instead of when only the input is one.
- Psalm types `$db->folder` as `Folder`, `$db->folder->script` as `Script`, and `$db->folder->script(...)` as `Query` instead of `mixed`: `Database` and `Folder` declare their magic properties and methods unsealed, which Psalm 6 assumes otherwise. Psalm may now report type errors in code that uses them.
- Arrays in the public API declare their value types: `Database::getSqlDirs()` returns `list<non-empty-string>`, `$options` of `Commands::get()`, `Environment`, and the commands is `array<array-key, mixed>`, and `Connection::migrationNamespace()` takes the same directory configuration as `Connection::migrations()`.

### Fixed

- `db:create-migrations-table` reports a PDO driver that is installed but not supported, such as `odbc`, instead of failing with an `UnhandledMatchError`.
- Writing SQL debug files from the CLI no longer fails with a `TypeError` when `$_SERVER['argv']` was replaced by something other than an array.
- `Database::quote()` throws a `RuntimeException` that names the driver when the driver cannot quote values, instead of a `TypeError`.
- PHP named arguments to queries, such as `$db->users->byEmail(email: $email)` or `$db->execute($sql, id: 7)`, bind to their named placeholders, and template queries accept them. Before, they bound by position, so with more than one argument the values went to the wrong placeholders. Mixing positional and named arguments, or an array that is neither a list nor keyed by names, throws `InvalidArgumentException` instead of binding wrong values or failing in PDO.

## [0.6.1](https://codefloe.com/celema/quma/src/tag/0.6.1) (2026-10-06)

### Fixed

- Hydrating `INF`, `-INF` or `NAN` into a union with `float`, such as `int|float`, fails like a plain `float` parameter does. Before, the union accepted the value as is.
- Hydration failures that wrap another failure embed only its reason. Before, the union "last failure" and invalid targets repeated the inner message with its own prefix and row keys.
- Hydration failures name anonymous classes `class@anonymous`, without a NUL byte and the declaring file.

## [0.6.0](https://codefloe.com/celema/quma/src/tag/0.6.0) (2026-10-02)

### Breaking

- `QUMA_DEBUG_PRINT` writes to PHP's error log (stderr in the CLI unless `error_log` is configured) instead of stdout. Without `SERVER_SOFTWARE`, for example in a FrankenPHP worker at boot or a RoadRunner worker, the output went to stdout and corrupted responses.
- `Database::reset()` returns whether an open connection is kept. It no longer throws when the rollback fails; the broken connection is dropped and the next statement connects anew. If a query or a transaction call failed since the last reset, `reset()` also pings the connection and drops it if it is broken, which replaces a lost MySQL connection even while it is used continuously.

### Added

- Before a connection that was idle for at least `pingAfterIdle` seconds (default 60) is reused, `Database` pings it and connects anew if it is broken. `Connection::maxConnectionAge()` replaces connections after a number of seconds (default 0, never). Neither check runs inside a transaction, and failed statements are never retried. A query built before its connection was replaced is prepared again on the new one.
- Documentation for long-running processes: resetting between units of work, connection budgets, transaction-local session state, and cached scripts.

### Fixed

- Template queries accept no arguments or an empty array and render without parameters. Before, both threw `InvalidArgumentException` like positional arguments, so a template whose parameters are all optional could not be called without a dummy named parameter.

## [0.5.0](https://codefloe.com/celema/quma/src/tag/0.5.0) (2026-09-27)

### Breaking

- Constructorless hydration targets now throw `InvalidHydrationTarget` unless they implement `Hydratable`. This includes empty classes and property-only DTOs. Add a public constructor or implement `Hydratable::fromRow()` for affected targets. Public inherited and explicit zero-argument constructors remain supported.
- Unmapped query methods now consistently accept only `PDO::FETCH_ASSOC`, `PDO::FETCH_NUM`, `PDO::FETCH_BOTH`, and `PDO::FETCH_NAMED`. Other fetch modes and mode flags throw `InvalidArgumentException` before execution instead of returning inconsistent results or silently reporting missing rows. Code using other PDO fetch modes through `all()` must prepare and execute statements directly through `Database::getConn()` instead.

## [0.4.0](https://codefloe.com/celema/quma/src/tag/0.4.0) (2026-07-20)

### Breaking

- Adopted the attribute-based command API of `celema/console` 0.5. The commands are now plain `#[Command]` classes invoked via `__invoke(Args $args, Io $io)`; the shared `Celema\Quma\Commands\Command` base class was removed. `Commands::get()` is unchanged but registers lazy factories, so an unknown `--conn` now surfaces as a runner error message instead of an uncaught `RuntimeException` during registration.
- The commands are strict per console 0.5: undeclared options and positionals are rejected before a command runs. `db:add-migration` declares `--conn`, and `db:create-migrations-table` declares `--conn` and `--stacktrace`, so those keep working and now show in the command help.
- `db:add-migration` takes the migration file name as an optional positional argument — `php run db:add-migration create-users.sql` — instead of the removed `--file`/`-f` option; without a name it still prompts interactively. The argument is declared via `#[Arg]`, so surplus positionals are rejected before the command runs, and a dashed file name can be passed after the `--` separator.

### Changed

- `Environment` accepts a single `Connection` besides a connection array and defaults `options` to `[]`.
- `db:add-migration` prompts for the file name and prints its messages through the console `Io` instead of `readline()` and raw `echo`, so the prompt path is testable with `BufferedIo`.
- The whole migrations machinery prints through the console `Io` instead of native `echo` with hardcoded escape codes: colors are now inline markup (honoring `NO_COLOR`, terminal detection, and `BufferedIo`), errors and warnings go to STDERR, and exception messages are escaped. `Plan`, `Runner`, `Executor`, and `MetadataTable` take the `Io` as an additional constructor argument, `CreateMigrationsTable::__invoke()` takes only `Io`, and `Environment::getMigrations()` no longer prints — the migrations command reports the missing-directories problem itself.
- The `--test-run` confirmation renders through the console `Io` as well and uses its `confirm()` prompt in interactive shells; non-interactive runs still require `--yes`.

## [0.3.0](https://codefloe.com/celema/quma/src/tag/0.3.0) (2026-07-18)

### Breaking

- Renamed the package from `celemas/quma` to `celema/quma` and the root namespace from `Celemas\Quma` to `Celema\Quma`.
- Moved the source repository to the Celema organization and updated the project domain and contact email.
- Moved Quma exceptions to `Celema\Quma\Exception`, renamed hydration failures to `HydrationFailure`, renamed type-coercion failures to `InvalidTypeCoercion`, and removed the `Exception` suffix from class names.
- Changed `db:migrations` without `--apply` to plan-only mode for every driver. Use `--test-run --yes` for the previous transactional execute-and-rollback behavior on SQLite and PostgreSQL.
- Removed the runtime `ext-tokenizer` requirement.
- Removed `Connection::applyPlaceholders()`, `Connection::assertNoTemplatePlaceholders()`, `Connection::cache()`, `Connection::noCache()`, `Config::$cacheDir`, placeholder introspection helpers, and the old direct `Script` constructor shape.
- Changed `.tpql` query and migration execution to render templates before applying static placeholders.
- Stopped writing persistent compiled `.tpql` query cache files.

### Added

- Added `db:migrations --test-run` for explicit transactional execute-and-rollback migration test runs on SQLite and PostgreSQL.
- Added support for trusted static placeholders generated by rendered `.tpql` output.

## [0.2.0](https://codefloe.com/celema/quma/src/tag/0.2.0) (2026-05-17)

### Breaking

- Renamed the Composer package, root namespace, repository URLs, homepage, and contact email from Duon to Celemas.
- Changed `Connection` setup to take only DSN and SQL directories in the constructor; credentials, PDO options, fetch mode, migrations, placeholders, cache, and migration metadata now use fluent methods.
- Replaced direct `Connection` properties and getter methods with read-only `Connection::$config` for inspecting resolved configuration.
- Required `ext-tokenizer` at runtime for template placeholder parsing.
- Changed the default query fetch mode from `PDO::FETCH_BOTH` to `PDO::FETCH_ASSOC`.
- Changed query terminal method signatures so the optional hydration map is the first argument and the per-call fetch mode is the second argument or `fetchMode` named argument.
- Changed `Query::one()` to require exactly one row and throw on empty or multi-row results.
- Changed non-default migration namespaces to record applied migrations as `namespace:basename`.
- Removed `Connection::print()` and `Database::print()` in favor of `QUMA_DEBUG` and `QUMA_DEBUG_PRINT`.
- Changed PHP migrations to return class names implementing `Contract\Migration` and support optional `Contract\MigrationFactory` construction.

### Added

- Added opt-in, driver-aware static placeholders for trusted SQL fragments through `Connection::placeholders(Delimiters, ...)`, including `/*:name:*/`, `[::name::]`, and custom delimiter support.
- Added static placeholder support to `.sql` queries, `.tpql` query templates, `.sql` migrations, and `.tpql` migrations.
- Added optional `.tpql` query template caching via `Connection::cache()`.
- Added environment-controlled SQL debugging with `QUMA_DEBUG`, `QUMA_DEBUG_PRINT`, `QUMA_DEBUG_TRANSLATED`, `QUMA_DEBUG_INTERPOLATED`, and `QUMA_DEBUG_SESSION`, including session-grouped translated and interpolated SQL files. #10
- Added `Database::$debug` to expose whether debug handling was enabled when a database handle was created.
- Added `Database` lifecycle helpers: `connected()`, `disconnect()`, `reconnect()`, `ping()`, and `reset()`.
- Added `Query::first()` for stable first-row reads and `Query::fetch()` for cursor-style reads.
- Added optional row hydration for `one()`, `first()`, `fetch()`, `all()`, and `lazy()` through class-string targets, resolver closures, `#[Column]`, `Hydratable`, and hydration-specific exceptions. #8

### Changed

- Changed MySQL migration dry runs to print a pending migration plan without creating tables or applying migrations unless `--apply` is used.

### Fixed

- Fixed PDO option precedence so custom options override Quma defaults except for required exception error mode.
- Fixed migration metadata handling to use configured table and column names consistently, including current-database table checks on MySQL.
- Fixed duplicate migration IDs to abort before running the migration batch.
- Fixed array query parameters with invalid JSON input to fail instead of binding an empty string.
- Fixed generated PHP migration stubs to use the current migration contract signature.
- Fixed dynamic SQL folder and script resolution to reject invalid path segments.

## [0.1.1](https://codefloe.com/celema/quma/src/tag/0.1.1) (2026-02-07)

### Changed

- Reworked template execution for `*.tpql` and PHP migrations to load files via `include`/`require` instead of evaluating raw file contents.
- Improved SQL and migration directory parsing for nested and namespaced configurations, including safer handling of invalid entries.
- Hardened named-parameter preparation for template queries to keep only placeholders that are actually present in rendered SQL.

### Fixed

- Added stricter migration loading validation with clearer failures for missing files and invalid migration objects.
- Added a defensive runtime guard when reading the PDO connection before initialization.

## [0.1.0](https://codefloe.com/celema/quma/src/tag/0.1.0) (2026-01-31)

Initial release.

### Added

- No-ORM database library for executing raw SQL files
- SQL file organization and query management
- Database migration support
- PDO-based connection handling
