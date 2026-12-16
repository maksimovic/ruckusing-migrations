<?php

/**
 * Runs tasks through Ruckusing_FrameworkRunner in a scratch directory, against
 * SQLite and, when configured, the MySQL and PostgreSQL test databases.
 */
abstract class TaskTestCase extends PHPUnit\Framework\TestCase
{
    const VERSIONS = array('20250101000001', '20250101000002', '20250101000003');

    const TABLES = array('task_test_users', 'task_test_posts', 'task_test_comments');

    protected $work_dir;

    private $server_configs = array();

    protected function setUp(): void
    {
        $this->work_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . uniqid('ruckusing_test_', true);
        mkdir($this->work_dir);
    }

    protected function tearDown(): void
    {
        foreach ($this->server_configs as $config) {
            $this->drop_task_tables($config);
        }
        $this->remove_directory($this->work_dir);
        // a runner that ran a task references itself through the task, so only the cycle collector closes its connection
        gc_collect_cycles();
    }

    public function databases()
    {
        $config = ruckusing_test_config();
        $databases = array('sqlite' => array('sqlite'));
        if (isset($config['db']['mysql_test'])) {
            $databases['mysql'] = array('mysql');
        }
        if (isset($config['db']['pg_test'])) {
            $databases['pgsql'] = array('pgsql');
        }

        return $databases;
    }

    /**
     * Config with one environment, "test", whose migrations are the fixtures in
     * tests/dummy/db/task_migrations/task_test.
     */
    protected function config($database = 'sqlite')
    {
        if ($database === 'sqlite') {
            $db = array(
                'type' => 'sqlite',
                'host' => 'localhost',
                'port' => '',
                'database' => $this->work_dir . DIRECTORY_SEPARATOR . 'test.sqlite3',
                'user' => '',
                'password' => '',
            );
        } else {
            $test_config = ruckusing_test_config();
            $db = $test_config['db'][$database === 'mysql' ? 'mysql_test' : 'pg_test'];
        }
        $db['directory'] = 'task_test';

        $config = array(
            'db' => array('test' => $db),
            'migrations_dir' => array('default' => RUCKUSING_TEST_HOME . '/dummy/db/task_migrations'),
            'db_dir' => $this->work_dir . DIRECTORY_SEPARATOR . 'db',
            'log_dir' => $this->work_dir . DIRECTORY_SEPARATOR . 'logs',
        );

        if ($database !== 'sqlite' && !isset($this->server_configs[$database])) {
            $this->server_configs[$database] = $config;
            $this->drop_task_tables($config);
        }

        return $config;
    }

    protected function runner($config, array $arguments = array())
    {
        return ruckusing_test_runner($config, array_merge(array('ruckus.php', 'ENV=test'), $arguments));
    }

    protected function execute_task($config, $task, array $arguments = array())
    {
        return $this->runner($config, array_merge(array($task), $arguments))->execute();
    }

    protected function adapter($config)
    {
        return $this->runner($config)->get_adapter();
    }

    protected function executed_versions($config)
    {
        $adapter = $this->adapter($config);
        $versions = array();
        foreach ($adapter->select_all('SELECT version FROM ' . $adapter->get_schema_version_table_name()) as $row) {
            $versions[] = (string) $row['version'];
        }
        sort($versions);

        return $versions;
    }

    protected function assertTaskTables($config, array $expected)
    {
        $adapter = $this->adapter($config);
        $existing = array();
        foreach (self::TABLES as $table) {
            if ($adapter->table_exists($table, true)) {
                $existing[] = $table;
            }
        }

        $this->assertSame($expected, $existing);
    }

    protected function expectRuckusingException($code, $message)
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode($code);
        $this->expectExceptionMessage($message);
    }

    private function drop_task_tables($config)
    {
        $adapter = $this->adapter($config);
        foreach (array_merge(self::TABLES, array($adapter->get_schema_version_table_name(), RUCKUSING_SCHEMA_TBL_NAME)) as $table) {
            if ($adapter->table_exists($table, true)) {
                $adapter->drop_table($table);
            }
        }
    }

    private function remove_directory($path)
    {
        if (!is_dir($path)) {
            return;
        }
        chmod($path, 0755);
        foreach (scandir($path) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full_path = $path . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($full_path)) {
                $this->remove_directory($full_path);
            } else {
                unlink($full_path);
            }
        }
        rmdir($path);
    }
}
