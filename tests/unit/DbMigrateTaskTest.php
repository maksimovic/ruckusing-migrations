<?php

class DbMigrateTaskTest extends TaskTestCase
{
    /**
     * @dataProvider databases
     */
    public function test_creates_the_schema_table_and_runs_every_migration($database)
    {
        $config = $this->config($database);

        $output = $this->execute_task($config, 'db:migrate');

        $this->assertStringContainsString('Schema version table does not exist. Auto-creating.', $output);
        $this->assertStringContainsString('Creating schema version table: schema_migrations', $output);
        $this->assertStringContainsString("Migrating UP:\n", $output);
        $this->assertMatchesRegularExpression('/= CreateTaskTestUsers =.*= CreateTaskTestPosts =.*= CreateTaskTestComments =/s', $output);
        $this->assertSame(self::VERSIONS, $this->executed_versions($config));
        $this->assertTaskTables($config, self::TABLES);
    }

    /**
     * @dataProvider databases
     */
    public function test_has_nothing_to_run_once_up_to_date($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:migrate');

        $this->assertStringNotContainsString('Auto-creating', $output);
        $this->assertStringContainsString('No relevant migrations to run. Exiting...', $output);
        $this->assertSame(self::VERSIONS, $this->executed_versions($config));
    }

    /**
     * @dataProvider databases
     */
    public function test_migrates_up_to_a_version($database)
    {
        $config = $this->config($database);

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=20250101000002'));

        $this->assertStringContainsString('Migrating UP to: 20250101000002', $output);
        $this->assertStringNotContainsString('CreateTaskTestComments', $output);
        $this->assertSame(array('20250101000001', '20250101000002'), $this->executed_versions($config));
        $this->assertTaskTables($config, array('task_test_users', 'task_test_posts'));
    }

    /**
     * @dataProvider databases
     */
    public function test_migrates_down_to_a_version($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=20250101000001'));

        $this->assertStringContainsString('Migrating DOWN to: 20250101000001', $output);
        $this->assertMatchesRegularExpression('/= CreateTaskTestComments =.*= CreateTaskTestPosts =/s', $output);
        $this->assertSame(array('20250101000001'), $this->executed_versions($config));
        $this->assertTaskTables($config, array('task_test_users'));
    }

    /**
     * @dataProvider databases
     */
    public function test_rolls_back_the_last_migration($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=-1'));

        $this->assertStringContainsString('Migrating DOWN to: 20250101000002', $output);
        $this->assertStringContainsString('= CreateTaskTestComments =', $output);
        $this->assertSame(array('20250101000001', '20250101000002'), $this->executed_versions($config));
        $this->assertTaskTables($config, array('task_test_users', 'task_test_posts'));
    }

    /**
     * @dataProvider databases
     */
    public function test_rolls_back_more_steps_than_were_run($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate', array('VERSION=20250101000002'));

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=-5'));

        $this->assertStringContainsString("Migrating DOWN:\n", $output);
        $this->assertSame(array(), $this->executed_versions($config));
        $this->assertTaskTables($config, array());
    }

    /**
     * @dataProvider databases
     */
    public function test_migrates_forward_by_steps($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate', array('VERSION=+1'));

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=+1'));

        $this->assertStringContainsString('Migrating UP to: 20250101000002', $output);
        $this->assertSame(array('20250101000001', '20250101000002'), $this->executed_versions($config));
        $this->assertTaskTables($config, array('task_test_users', 'task_test_posts'));
    }

    /**
     * @dataProvider databases
     */
    public function test_rollback_with_nothing_applied_runs_nothing($database)
    {
        $config = $this->config($database);

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=-1'));

        $this->assertStringContainsString("Migrating DOWN:\n", $output);
        $this->assertStringContainsString('No relevant migrations to run. Exiting...', $output);
        $this->assertSame(array(), $this->executed_versions($config));
    }

    /**
     * @dataProvider databases
     */
    public function test_version_zero_reverts_everything($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:migrate', array('VERSION=0'));

        $this->assertStringContainsString('Migrating DOWN to: 0', $output);
        $this->assertMatchesRegularExpression('/= CreateTaskTestComments =.*= CreateTaskTestPosts =.*= CreateTaskTestUsers =/s', $output);
        $this->assertSame(array(), $this->executed_versions($config));
        $this->assertTaskTables($config, array());
    }

    public function test_unknown_target_version_is_rejected()
    {
        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_TARGET_MIGRATION,
            'Could not find target version 20990101000000 in set of migrations.'
        );

        $this->execute_task($this->config(), 'db:migrate', array('VERSION=20990101000000'));
    }

    /**
     * @dataProvider databases
     */
    public function test_failed_migration_is_reported_and_not_recorded($database)
    {
        $config = $this->config($database);
        $config['db']['test']['directory'] = 'task_test_failing';

        try {
            $this->execute_task($config, 'db:migrate');
            $this->fail('db:migrate did not report the failed migration');
        } catch (Ruckusing_Exception $e) {
            $this->assertSame(Ruckusing_Exception::MIGRATION_FAILED, $e->getCode());
            $this->assertSame('FailTaskTest - Synthetic migration failure', $e->getMessage());
        }

        $this->assertSame(array(), $this->executed_versions($config));
    }

    public function test_creates_a_missing_migrations_directory()
    {
        $config = $this->config();
        $config['migrations_dir'] = array('default' => $this->work_dir . '/migrations');
        $directory = $this->work_dir . '/migrations/task_test';

        $output = $this->execute_task($config, 'db:migrate');

        $this->assertStringContainsString("Migrations directory ({$directory}) doesn't exist, attempting to create.", $output);
        $this->assertStringContainsString('Created OK', $output);
        $this->assertStringContainsString('No relevant migrations to run. Exiting...', $output);
        $this->assertDirectoryExists($directory);
    }

    public function test_adapter_without_migrations_is_rejected()
    {
        $adapter = $this->createMock(Ruckusing_Adapter_Sqlite3_Base::class);
        $adapter->method('supports_migrations')->willReturn(false);

        $this->expectRuckusingException(
            Ruckusing_Exception::MIGRATION_NOT_SUPPORTED,
            'This database does not support migrations.'
        );

        (new Task_Db_Migrate($adapter))->execute(array());
    }

    public function test_reports_a_schema_table_it_cannot_create()
    {
        $adapter = $this->createMock(Ruckusing_Adapter_Sqlite3_Base::class);
        $adapter->method('supports_migrations')->willReturn(true);
        $adapter->method('table_exists')->willReturn(false);
        $adapter->method('get_schema_version_table_name')->willReturn('schema_migrations');
        $adapter->method('create_schema_version_table')
            ->willThrowException(new Ruckusing_Exception('Synthetic create failure', Ruckusing_Exception::QUERY_ERROR));

        $this->expectRuckusingException(
            Ruckusing_Exception::MIGRATION_FAILED,
            "Error auto-creating 'schema_info' table: Synthetic create failure"
        );

        (new Task_Db_Migrate($adapter))->execute(array());
    }

    public function test_reports_a_missing_schema_table_the_adapter_signals()
    {
        $adapter = $this->createMock(Ruckusing_Adapter_Sqlite3_Base::class);
        $adapter->method('supports_migrations')->willReturn(true);
        $adapter->method('table_exists')
            ->willThrowException(new Ruckusing_Exception('Synthetic missing table', Ruckusing_Exception::MISSING_SCHEMA_INFO_TABLE));

        $output = (new Task_Db_Migrate($adapter))->execute(array());

        $this->assertStringContainsString('Schema info table does not exist. I tried creating it but failed. Check permissions.', $output);
    }

    public function test_reports_a_migrations_directory_it_cannot_create()
    {
        mkdir($this->work_dir . '/locked', 0555);
        $config = $this->config();
        $config['migrations_dir'] = array('default' => $this->work_dir . '/locked');
        $directory = $this->work_dir . '/locked/task_test';

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_MIGRATION_DIR,
            "Unable to create migrations directory at {$directory}, check permissions?"
        );

        @$this->execute_task($config, 'db:migrate');
    }
}
