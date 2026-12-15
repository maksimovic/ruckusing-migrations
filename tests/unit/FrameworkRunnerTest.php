<?php

class FrameworkRunnerTest extends TaskTestCase
{
    private $argv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->argv = $_SERVER['argv'];
        $_SERVER['argv'] = array('ruckus.php');
    }

    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->argv;
        parent::tearDown();
    }

    public function test_runs_the_named_task()
    {
        $this->assertSame("\nHello, World\n", $this->execute_task($this->config(), 'hello:world'));
    }

    public function test_passes_options_to_tasks_from_the_tasks_dir()
    {
        $config = $this->config();
        $config['tasks_dir'] = RUCKUSING_TEST_HOME . '/dummy/tasks';

        $output = $this->execute_task($config, 'sample:echo', array('VERSION=-1', 'Name=Value'));

        $this->assertSame('Sample echo: {"env":"test","version":"-1","name":"Value"}', $output);
    }

    public function test_rejects_a_missing_tasks_dir()
    {
        $config = $this->config();
        $config['tasks_dir'] = $this->work_dir . '/tasks';

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_ARGUMENT,
            'Task dir: ' . $this->work_dir . '/tasks does not exist'
        );

        $this->runner($config);
    }

    public function test_rejects_a_task_name_already_registered()
    {
        $config = $this->config();
        $config['tasks_dir'] = RUCKUSING_TEST_HOME . '/dummy/Task';

        $this->expectOutputString("It doesnt matter what my contents are...\n");
        $this->expectRuckusingException(Ruckusing_Exception::INVALID_ARGUMENT, "Task key 'db:setup' is already defined!");

        $this->runner($config);
    }

    public function tasks()
    {
        return array(
            array('db:generate', 'Task: db:generate <migration name>'),
            array('db:migrate', 'Task: db:migrate [VERSION]'),
            array('db:schema', 'Task: db:schema'),
            array('db:setup', 'Task: db:setup'),
            array('db:status', 'Task: db:status'),
            array('db:version', 'Task: db:version'),
            array('hello:world', 'Task: hello:world'),
        );
    }

    /**
     * @dataProvider tasks
     */
    public function test_help_prints_the_task_usage($task, $usage)
    {
        $output = $this->execute_task($this->config(), $task, array('help'));

        $this->assertStringContainsString($usage, $output);
    }

    public function test_prints_the_usage_without_a_task()
    {
        $output = $this->runner($this->config())->execute();

        $this->assertStringContainsString('Usage: php ruckus.php <task> [help] [task parameters] [env=environment]', $output);
        $this->assertStringNotContainsString('Wrong Task format', $output);
    }

    public function test_reports_a_task_name_without_namespace()
    {
        $_SERVER['argv'] = array('ruckus.php', 'migrate');

        $output = $this->runner($this->config(), array('migrate'))->execute();

        $this->assertStringContainsString("Wrong Task format: migrate\n", $output);
        $this->assertStringContainsString('Usage: php ruckus.php', $output);
    }

    public function test_reports_an_unknown_task()
    {
        $output = $this->execute_task($this->config(), 'db:nope');

        $this->assertStringContainsString("Task not found: db:nope\n", $output);
        $this->assertStringContainsString('Usage: php ruckus.php', $output);
    }

    public function test_env_option_selects_the_database()
    {
        $config = $this->config();
        $config['db']['other'] = $config['db']['test'];
        $config['db']['other']['database'] = $this->work_dir . '/other.sqlite3';

        $runner = ruckusing_test_runner($config, array('ruckus.php', 'env=other'));

        $this->assertSame($config['db']['other'], $runner->get_adapter()->get_dsn());
    }

    public function test_development_is_the_default_env()
    {
        $config = $this->config();
        $config['db'] = array('development' => $config['db']['test']);

        $runner = ruckusing_test_runner($config, array('ruckus.php'));

        $this->assertSame($config['db']['development'], $runner->get_adapter()->get_dsn());
        $this->assertFileExists($this->work_dir . '/logs/development.log');
    }

    public function test_rejects_an_unconfigured_env()
    {
        $this->expectRuckusingException(Ruckusing_Exception::INVALID_CONFIG, "Error: 'nope' DB is not configured");

        ruckusing_test_runner($this->config(), array('ruckus.php', 'ENV=nope'));
    }

    public function db_settings()
    {
        return array(array('type'), array('host'), array('database'), array('user'), array('password'));
    }

    /**
     * @dataProvider db_settings
     */
    public function test_rejects_a_missing_db_setting($setting)
    {
        $config = $this->config();
        unset($config['db']['test'][$setting]);

        $this->expectRuckusingException(Ruckusing_Exception::INVALID_CONFIG, "Error: '{$setting}' is not set for 'test' DB");

        $this->runner($config);
    }

    public function invalid_paths()
    {
        return array(
            'no migrations_dir' => array('migrations_dir', null, "Error: 'migrations_dir' is not set in config."),
            'no default module' => array(
                'migrations_dir',
                array('extra' => 'migrations/extra'),
                "Error: 'migrations_dir' 'default' key is not set in config.",
            ),
            'empty default module' => array(
                'migrations_dir',
                array('default' => ''),
                "Error: 'migrations_dir' 'default' key is empty in config.",
            ),
            'two modules on one path' => array(
                'migrations_dir',
                array('default' => 'migrations/shared', 'extra' => 'migrations/shared'),
                "Error: 'migrations_dir' 'default' and 'extra' keys defined the same path in config.",
            ),
            'no db_dir' => array('db_dir', null, "Error: 'db_dir' is not set in config."),
            'no log_dir' => array('log_dir', null, "Error: 'log_dir' is not set in config."),
        );
    }

    /**
     * @dataProvider invalid_paths
     */
    public function test_rejects_invalid_paths($key, $value, $message)
    {
        $config = $this->config();
        if ($value === null) {
            unset($config[$key]);
        } else {
            $config[$key] = $value;
        }

        $this->expectRuckusingException(Ruckusing_Exception::INVALID_CONFIG, $message);

        $this->runner($config);
    }

    public function test_rejects_an_unknown_module()
    {
        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_CONFIG,
            "Error: module name nope is not set in 'migrations_dir' option in config."
        );

        $this->runner($this->config(), array('module=nope'));
    }

    public function test_rejects_an_unknown_database_type()
    {
        $config = $this->config();
        $config['db']['test']['type'] = 'oracle';

        $this->expectRuckusingException(Ruckusing_Exception::INVALID_ADAPTER, 'No adapter available for DB type: oracle');

        $this->runner($config);
    }

    public function test_creates_a_missing_log_directory()
    {
        $config = $this->config();
        $config['log_dir'] = $this->work_dir . '/logs/nested';

        $this->runner($config);

        $this->assertFileExists($this->work_dir . '/logs/nested/test.log');
    }

    public function test_rejects_a_log_directory_it_cannot_write_to()
    {
        mkdir($this->work_dir . '/logs', 0555);

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_LOG,
            'Cannot write to log directory: ' . $this->work_dir . '/logs'
        );

        $this->runner($this->config());
    }

    public function test_uses_the_given_logger()
    {
        $logger = new Ruckusing_Util_Logger($this->work_dir . '/custom.log');

        $runner = ruckusing_test_runner($this->config(), array('ruckus.php', 'ENV=test'), $logger);

        $this->assertSame($logger, $runner->logger);
        $this->assertSame($logger, $runner->get_adapter()->logger);
        $this->assertDirectoryDoesNotExist($this->work_dir . '/logs');
    }

    public function test_migrations_directories_per_module()
    {
        $config = $this->config();
        $config['migrations_dir'] = array('default' => '/srv/migrations', 'extra' => '/srv/extra');

        $runner = $this->runner($config);

        $this->assertSame('/srv/migrations/task_test', $runner->migrations_directory());
        $this->assertSame('/srv/extra/task_test', $runner->migrations_directory('extra'));
        $this->assertSame(
            array('default' => '/srv/migrations/task_test', 'extra' => '/srv/extra/task_test'),
            $runner->migrations_directories()
        );
    }

    public function test_migrations_directory_from_a_single_path()
    {
        $config = $this->config();
        $config['migrations_dir'] = '/srv/migrations';

        $runner = $this->runner($config);

        $this->assertSame('/srv/migrations/task_test', $runner->migrations_directory());
        $this->assertSame(array('default' => '/srv/migrations/task_test'), $runner->migrations_directories());
    }

    public function test_directories_fall_back_to_the_database_name()
    {
        $config = $this->config();
        unset($config['db']['test']['directory']);
        $config['migrations_dir'] = array('default' => '/srv/migrations');
        $config['db_dir'] = '/srv/db';
        $database = $config['db']['test']['database'];

        $runner = $this->runner($config);

        $this->assertSame('/srv/migrations/' . $database, $runner->migrations_directory());
        $this->assertSame(array('default' => '/srv/migrations/' . $database), $runner->migrations_directories());
        $this->assertSame('/srv/db/' . $database, $runner->db_directory());
    }

    public function test_db_directory_uses_the_directory_setting()
    {
        $config = $this->config();
        $config['db_dir'] = '/srv/db';

        $this->assertSame('/srv/db/task_test', $this->runner($config)->db_directory());
    }

    public function test_rejects_an_unknown_module_directory()
    {
        $runner = $this->runner($this->config());

        $this->expectRuckusingException(Ruckusing_Exception::INVALID_CONFIG, 'No module nope migration_dir set in config');

        $runner->migrations_directory('nope');
    }

    public function legacy_version_databases()
    {
        return array_diff_key($this->databases(), array('pgsql' => true));
    }

    /**
     * @dataProvider legacy_version_databases
     */
    public function test_update_schema_for_timestamps_copies_the_versions_the_old_table_reached($database)
    {
        $config = $this->config($database);
        $config['db']['test']['directory'] = 'ruckusing_migrations_test';
        $config['migrations_dir'] = array('default' => RUCKUSING_TEST_HOME . '/dummy/db/migrations');
        $runner = $this->runner($config);
        $adapter = $runner->get_adapter();
        $adapter->execute('CREATE TABLE ' . RUCKUSING_SCHEMA_TBL_NAME . ' (version integer)');
        $adapter->execute('INSERT INTO ' . RUCKUSING_SCHEMA_TBL_NAME . ' (version) VALUES (3)');

        $runner->update_schema_for_timestamps();
        $runner->update_schema_for_timestamps();

        $this->assertSame(array('1', '3'), $this->executed_versions($config));
    }
}
