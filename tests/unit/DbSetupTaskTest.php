<?php

class DbSetupTaskTest extends TaskTestCase
{
    /**
     * @dataProvider databases
     */
    public function test_creates_the_schema_table($database)
    {
        $config = $this->config($database);

        $output = $this->execute_task($config, 'db:setup');

        $this->assertStringContainsString("Creating table: schema_migrations\n\tDone.", $output);
        $this->assertTrue($this->adapter($config)->table_exists('schema_migrations', true));
    }

    /**
     * @dataProvider databases
     */
    public function test_leaves_an_existing_schema_table($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:setup');

        $this->assertStringContainsString("NOTICE: table 'schema_migrations' already exists. Nothing to do.", $output);
        $this->assertSame(self::VERSIONS, $this->executed_versions($config));
    }
}
