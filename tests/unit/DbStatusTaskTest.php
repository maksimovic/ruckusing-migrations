<?php

class DbStatusTaskTest extends TaskTestCase
{
    /**
     * @dataProvider databases
     */
    public function test_lists_applied_and_pending_migrations($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate', array('VERSION=20250101000001'));

        $output = $this->execute_task($config, 'db:status');

        $this->assertStringContainsString(
            "===================== APPLIED =======================\n"
            . "\tCreateTaskTestUsers [ 20250101000001 ]\n",
            $output
        );
        $this->assertStringContainsString(
            "===================== NOT APPLIED =======================\n"
            . "\tCreateTaskTestPosts [ 20250101000002 ]\n"
            . "\tCreateTaskTestComments [ 20250101000003 ]\n",
            $output
        );
    }

    /**
     * @dataProvider databases
     */
    public function test_has_no_pending_section_when_up_to_date($database)
    {
        $config = $this->config($database);
        $this->execute_task($config, 'db:migrate');

        $output = $this->execute_task($config, 'db:status');

        $this->assertStringContainsString("\tCreateTaskTestComments [ 20250101000003 ]\n", $output);
        $this->assertStringNotContainsString('NOT APPLIED', $output);
    }
}
