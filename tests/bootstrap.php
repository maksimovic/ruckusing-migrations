<?php

//set up some preliminary defaults, this is so all of our framework includes work

define('RUCKUSING_WORKING_BASE', dirname(__FILE__) . DIRECTORY_SEPARATOR . 'dummy' . DIRECTORY_SEPARATOR . 'db');

$ruckusing_config = require dirname(__FILE__) . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.inc.php';
if (isset($ruckusing_config['ruckusing_base'])) {
    define('RUCKUSING_BASE', $ruckusing_config['ruckusing_base']);
} else {
    define('RUCKUSING_BASE', dirname(__FILE__) . DIRECTORY_SEPARATOR . '..');
}

require RUCKUSING_BASE . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'config.inc.php';

if (!defined('BASE')) {
    define('BASE', dirname(__FILE__));
}

if (!defined('RUCKUSING_TEST_HOME')) {
    define('RUCKUSING_TEST_HOME', RUCKUSING_BASE . DIRECTORY_SEPARATOR . 'tests');
}

spl_autoload_register('loader', true);

set_include_path(
        implode(
                PATH_SEPARATOR,
                array(
                        RUCKUSING_BASE . DIRECTORY_SEPARATOR . 'lib',
                        get_include_path(),
                )
        )
);

function loader($classname)
{
    $filename = RUCKUSING_BASE . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . str_replace('_', DIRECTORY_SEPARATOR, $classname) . '.php';
    if (is_file($filename)) {
        include $filename;
    }
}

/**
 * config/database.inc.php, with the MySQL and PostgreSQL test databases taken
 * from RUCKUSING_TEST_MYSQL_* and RUCKUSING_TEST_PGSQL_*. Without a host
 * variable the entry is removed, so the tests for that database are skipped.
 *
 * @return array
 */
function ruckusing_test_config()
{
    $config = require RUCKUSING_BASE . '/config/database.inc.php';

    foreach (array('mysql_test' => 'RUCKUSING_TEST_MYSQL_', 'pg_test' => 'RUCKUSING_TEST_PGSQL_') as $name => $prefix) {
        if (getenv($prefix . 'HOST') === false) {
            unset($config['db'][$name]);
            continue;
        }

        foreach (array('host', 'port', 'user', 'password', 'database') as $key) {
            $value = getenv($prefix . strtoupper($key));
            if ($value !== false) {
                $config['db'][$name][$key] = $value;
            }
        }
    }

    return $config;
}

/**
 * A framework runner that leaves PHPUnit's error and exception handlers in
 * place, so deprecations raised while it runs still fail the test.
 *
 * @return Ruckusing_FrameworkRunner
 */
function ruckusing_test_runner($config, $argv, ?Ruckusing_Util_Logger $logger = null)
{
    try {
        return new Ruckusing_FrameworkRunner($config, $argv, $logger);
    } finally {
        restore_error_handler();
        restore_exception_handler();
    }
}

require __DIR__ . DIRECTORY_SEPARATOR . 'TaskTestCase.php';
