<?php

class DbGenerateTaskTest extends TaskTestCase
{
    private $argv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->argv = $_SERVER['argv'];
    }

    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->argv;
        parent::tearDown();
    }

    public function test_writes_a_migration_class()
    {
        $directory = $this->work_dir . '/migrations/task_test';

        $output = $this->execute_task($this->generate_config(), 'db:generate', array('NAME=add_task_test_index'));

        $files = glob($directory . '/*.php');
        $this->assertCount(1, $files);
        $file = basename($files[0]);
        $this->assertMatchesRegularExpression('/^\d{14}_AddTaskTestIndex\.php$/', $file);
        $this->assertStringContainsString("Migrations directory ({$directory} doesn't exist, attempting to create.", $output);
        $this->assertStringContainsString('Created OK', $output);
        $this->assertStringContainsString("Created migration: {$file}", $output);

        $source = file_get_contents($files[0]);
        $this->assertStringContainsString('class AddTaskTestIndex extends Ruckusing_Migration_Base', $source);
        $this->assertStringContainsString('public function up()', $source);
        $this->assertStringContainsString('public function down()', $source);
    }

    public function test_reads_the_name_from_the_command_line()
    {
        $_SERVER['argv'] = array('ruckus.php', 'db:generate', 'add_task_test_index', 'ENV=test');

        $output = $this->execute_task($this->generate_config(), 'db:generate', array('add_task_test_index'));

        $this->assertStringContainsString('_AddTaskTestIndex.php', $output);
        $this->assertCount(1, glob($this->work_dir . '/migrations/task_test/*_AddTaskTestIndex.php'));
    }

    public function test_prints_the_usage_without_a_name()
    {
        $_SERVER['argv'] = array('ruckus.php', 'db:generate');

        $output = $this->execute_task($this->generate_config(), 'db:generate');

        $this->assertStringContainsString('Task: db:generate <migration name>', $output);
        $this->assertDirectoryDoesNotExist($this->work_dir . '/migrations');
    }

    public function test_writes_into_the_module_directory()
    {
        $config = $this->generate_config();
        $config['migrations_dir']['extra'] = $this->work_dir . '/extra';

        $this->execute_task($config, 'db:generate', array('NAME=add_task_test_index', 'module=extra'));

        $this->assertCount(1, glob($this->work_dir . '/extra/task_test/*_AddTaskTestIndex.php'));
        $this->assertCount(0, glob($this->work_dir . '/migrations/task_test/*.php'));
    }

    public function test_rejects_a_name_that_is_not_a_class_name()
    {
        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_ARGUMENT,
            "Bad migration name,PHP class can't be named as 1stTaskTest.Please, choose another name."
        );

        $this->execute_task($this->generate_config(), 'db:generate', array('NAME=1st_task_test'));
    }

    public function test_rejects_a_name_already_used()
    {
        $config = $this->generate_config();
        $this->execute_task($config, 'db:generate', array('NAME=add_task_test_index'));

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_ARGUMENT,
            'This migration name is already used in the "default" directory. Please, choose another name.'
        );

        $this->execute_task($config, 'db:generate', array('NAME=add_task_test_index'));
    }

    public function test_rejects_a_directory_it_cannot_write_to()
    {
        $directory = $this->work_dir . '/migrations/task_test';
        mkdir($this->work_dir . '/migrations');
        mkdir($directory, 0555);

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_MIGRATION_DIR,
            "ERROR: migration directory '{$directory}' is not writable by the current user."
        );

        $this->execute_task($this->generate_config(), 'db:generate', array('NAME=add_task_test_index'));
    }

    private function generate_config()
    {
        $config = $this->config();
        $config['migrations_dir'] = array('default' => $this->work_dir . '/migrations');

        return $config;
    }

    public function test_reports_a_directory_it_cannot_create()
    {
        mkdir($this->work_dir . '/migrations', 0555);
        $directory = $this->work_dir . '/migrations/task_test';

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_MIGRATION_DIR,
            "Unable to create migrations directory at {$directory}, check permissions?"
        );

        @$this->execute_task($this->generate_config(), 'db:generate', array('NAME=add_task_test_index'));
    }
}
