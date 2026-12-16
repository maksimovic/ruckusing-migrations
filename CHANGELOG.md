# Changelog

## 1.2.1 (2026-12-16)

A maintained fork of ruckusing/ruckusing-migrations for PHP 7.4 and 8.1–8.6, based on upstream's master after 1.1.1. No new features.

1.2.0, tagged earlier the same day, was withdrawn. In it, a migration's `execute()` returned `true` instead of the last statement's result by accident, so a migration that used the new row's id from an `INSERT` wrote wrong rows or failed. 1.2.1 returns the result again, as 1.0.x does.

### Breaking changes
- The package is `maksimovic/ruckusing-migrations` and replaces `ruckusing/ruckusing-migrations` 1.*. It installs to `vendor/maksimovic/ruckusing-migrations`, so a `ruckusing_base` setting pointing into `vendor/ruckusing/` must change. The setting can also be removed: `ruckus.php` then uses its own folder.
- Requires 64-bit PHP 7.4 or later (was PHP 5.2).
- The adapters now declare `$conn` and `$db_info` as public properties. A custom adapter that declares either as protected or private no longer loads.

### Supported versions
- PHP 7.4 and 8.1–8.6.
- MySQL 5.6 to 9.7 (the `json` type needs 5.7.8 or later), PostgreSQL 9.2–19, SQLite 3.

### Improvements
- Deprecations and notices raised with `trigger_error()` (`E_USER_DEPRECATED`, `E_USER_NOTICE`) are reported and the run continues, as with PHP's own. They used to stop the run. `E_USER_WARNING` and `E_USER_ERROR` still stop it.

### Fixed
- MySQL on PHP 8.1+: failed connections and queries throw `Ruckusing_Exception` with the usual messages again; mysqli's own exceptions had bypassed them. An application that sets its own mysqli report mode still gets mysqli's exceptions.
- PHP 8 `TypeError`s in PostgreSQL `database_exists()`, PostgreSQL `create_database()` called without options (as a migration's `$this->create_database('name')` does), `update_schema_for_timestamps()`, and a MySQL adapter created without connection settings.
- PHP deprecations: undeclared properties (8.2), implicitly nullable parameters (8.4), and `pg_escape_string()` without a connection in PostgreSQL `quote_string()` (8.1).
- PostgreSQL 12+: reading column information failed, so every column change failed.
- PostgreSQL: `update_schema_for_timestamps()` failed when comparing the text `version` column with a number.
- `update_schema_for_timestamps()` with SQLite on PHP 7.4 copied versions the old `schema_info` table never reached.
- MySQL `db:schema` left views out of the dump; they now follow the tables.
- The sample `config/database.inc.php`, copied into a project as the README says, set `ruckusing_base` to the folder above the project. It now leaves the setting out.

### Removed
- The repeated-column check in `create_table()`: it looked in a list that was never filled, so it never found a repeat. The database rejects a repeated column, as before.
- The 32-bit check in `update_schema_for_timestamps()`: 64-bit PHP is now required, and there a timestamp version never reaches the integer limit.
- The error for a missing adapter folder: the folder ships with the package, so only a partly deleted install lacks it.
- The error for a log file that fails to close: closing the logger's own open file does not fail in practice.
- `lib/version.php`: nothing loaded it, so `RUCKUSING_VERSION` was never defined. The release tag is the version.
- The tests, CI files and PHPUnit config are left out of the package download.
- Code that could never run (no behaviour change):
  - private methods nothing called: `set_opt()`, `is_select()`, PostgreSQL's `is_sql_method_call()`, `find_version_index()`
  - `db:migrate` debug output behind a flag that was always off
  - `Ruckusing_Util_Logger::instance()`'s branch for an instance it never stored
  - the branches for PHP older than 5.3 in `Ruckusing_Exception` and older than 5.3.2 in `ruckus.php`
  - the check for a repeated `migrations_dir` key, which a PHP array cannot have
  - the transaction helpers' state checks, which their callers already make
  - the table definitions' "not initialized" check; the constructor always initializes
  - the handler for a missing table when forcing a drop; `drop_table()` uses `IF EXISTS`
  - SQLite `select_one()`'s second error check; the query call already throws
  - PostgreSQL's handling of a `RENAME` statement, which PostgreSQL does not have
  - MySQL `database_exists()`'s empty-list branch, which returned what the loop returns

### Included from upstream after 1.1.1 (never released there)
- MySQL `json` and PostgreSQL `money` column types.
- MySQL SSL settings: `ssl_enabled`, `ssl_key`, `ssl_certificate`, `ssl_ca_certificate`, `ssl_ca_path`, `ssl_cipher_algos`. With `ssl_enabled` the connection is now encrypted, where upstream's version connected unencrypted, so a server without SSL refuses it.
- PHP's own deprecations (`E_DEPRECATED`) no longer stop a run.
- Error messages are built before being passed to exceptions (upstream #173).

### Upgrading from 1.1.x
- A migration's `execute()` works as in 1.0.x again, on purpose: it splits the SQL on `;` outside single quotes, runs each statement through `query()` and returns the last statement's result (the new row's id after an `INSERT` on MySQL and SQLite, the rows of a `SELECT`, otherwise `true`). Upstream 1.1.0 had made it pass everything to the adapter's `multi_query()` and return `true`, which breaks migrations written for 1.0.x that use the new row's id. SQL that must not be split at a `;` can be sent in one piece with `$this->get_adapter()->multi_query($sql)`. `split_query()` is back in `Ruckusing_Migration_Base` with it.

### Upgrading from 1.0.x
Upstream 1.1.0 changed:
- `Ruckusing_Adapter_Interface` gained `multi_query()`, `add_timestamps()` and `remove_timestamps()`. A custom adapter that implements the interface itself must add them; one extending a shipped adapter inherits them.
- `Ruckusing_Migration_Base` gained `add_timestamps()` and `remove_timestamps()`; a migration with its own method of either name and a different signature fails on PHP 8.

1.1.0 and 1.1.1 also added a `schema_version_table_name` setting, and fixed transaction state after a commit, MySQL table options, NULL on timestamp columns, and PostgreSQL `column_info()` for a missing column.
