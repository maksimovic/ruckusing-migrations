<?php

class DbVersionTaskTest extends TaskTestCase
{
    /**
     * @dataProvider databases
     */
    public function test_reports_a_missing_schema_table($database)
    {
        $output = $this->execute_task($this->config($database), 'db:version');

        $this->assertStringContainsString(
            "Schema version table (schema_migrations) does not exist. Do you need to run 'db:setup'?",
            $output
        );
    }

    /**
     * @dataProvider databases
     */
    public function test_reports_that_nothing_ran($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:setup');

        $output = $this->execute_task($config, 'db:version');

        $this->assertStringContainsString('No migrations have been executed.', $output);
    }

    /**
     * @dataProvider databases
     */
    public function test_reports_the_latest_version($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:version');

        $this->assertStringContainsString('Current version: 20250101000003', $output);
    }
}
