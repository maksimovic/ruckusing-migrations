<?php

class RuckusScriptTest extends TaskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $config = array(
            'db' => array(
                'development' => array(
                    'type' => 'sqlite',
                    'host' => 'localhost',
                    'port' => '',
                    'database' => $this->work_dir . DIRECTORY_SEPARATOR . 'cli.sqlite3',
                    'user' => '',
                    'password' => '',
                    'directory' => 'cli_test',
                ),
            ),
            'migrations_dir' => array('default' => $this->work_dir . DIRECTORY_SEPARATOR . 'migrations'),
            'db_dir' => $this->work_dir . DIRECTORY_SEPARATOR . 'db',
            'log_dir' => $this->work_dir . DIRECTORY_SEPARATOR . 'logs',
        );
        file_put_contents($this->work_dir . DIRECTORY_SEPARATOR . 'ruckusing.conf.php', '<?php return ' . var_export($config, true) . ';');
    }

    public function test_generates_and_runs_a_migration()
    {
        list($generate_exit_code, $generate_output) = $this->ruckus('db:generate', 'AddCliWidgets');
        $files = glob($this->work_dir . '/migrations/cli_test/*.php');
        list($migrate_exit_code, $migrate_output) = $this->ruckus('db:migrate');
        list($version_exit_code, $version_output) = $this->ruckus('db:version');

        $this->assertSame(0, $generate_exit_code);
        $this->assertCount(1, $files);
        $file = basename($files[0]);
        $this->assertMatchesRegularExpression('/^\d{14}_AddCliWidgets\.php$/', $file);
        $this->assertStringContainsString("Created migration: {$file}", $generate_output);
        $this->assertStringContainsString('class AddCliWidgets extends Ruckusing_Migration_Base', file_get_contents($files[0]));
        $this->assertSame(0, $migrate_exit_code);
        $this->assertStringContainsString('========= AddCliWidgets ========', $migrate_output);
        $this->assertSame(0, $version_exit_code);
        $this->assertStringContainsString('Current version: ' . substr($file, 0, 14), $version_output);
    }

    public function test_a_failed_migration_exits_with_1_and_reports_on_stderr()
    {
        mkdir($this->work_dir . '/migrations/cli_test', 0777, true);
        file_put_contents($this->work_dir . '/migrations/cli_test/20250101000001_QueryMissingTable.php', <<<'PHP'
<?php

class QueryMissingTable extends Ruckusing_Migration_Base
{
    public function up()
    {
        $this->execute('SELECT * FROM cli_test_missing');
    }

    public function down()
    {
    }
}
PHP
        );

        list($exit_code, , $errors) = $this->ruckus('db:migrate');

        $this->assertSame(1, $exit_code);
        $this->assertStringContainsString("QueryMissingTable - Error executing 'query' with:\nSELECT * FROM cli_test_missing;", $errors);
    }

    private function ruckus(...$arguments)
    {
        $process = proc_open(
            array_merge(array(PHP_BINARY, RUCKUSING_BASE . DIRECTORY_SEPARATOR . 'ruckus.php'), $arguments),
            array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes,
            $this->work_dir
        );
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return array(proc_close($process), $output, $errors);
    }
}
