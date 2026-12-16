<?php

class DbSchemaTaskTest extends TaskTestCase
{
    /**
     * @dataProvider databases
     */
    public function test_writes_the_schema_to_the_db_directory($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');
        $directory = $this->work_dir . '/db/task_test';

        $output = $this->execute_task($config, 'db:schema');

        $this->assertStringContainsString("DB Schema directory ({$directory} doesn't exist, attempting to create.", $output);
        $this->assertStringContainsString('Created OK', $output);
        $this->assertStringContainsString("Schema written to: {$directory}/schema.txt", $output);
        $this->assertStringContainsString('task_test_comments', file_get_contents($directory . '/schema.txt'));
    }

    public function test_rejects_a_directory_it_cannot_write_to()
    {
        $directory = $this->work_dir . '/db/task_test';
        mkdir($this->work_dir . '/db');
        mkdir($directory, 0555);

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_DB_DIR,
            "ERROR: DB Schema directory '{$directory}' is not writable by the current user."
        );

        $this->execute_task($this->config(), 'db:schema');
    }

    public function test_reports_a_directory_it_cannot_create()
    {
        mkdir($this->work_dir . '/db', 0555);
        $directory = $this->work_dir . '/db/task_test';

        $this->expectRuckusingException(
            Ruckusing_Exception::INVALID_DB_DIR,
            "ERROR: DB Schema directory '{$directory}' is not writable by the current user."
        );

        @$this->execute_task($this->config(), 'db:schema');
    }
}
