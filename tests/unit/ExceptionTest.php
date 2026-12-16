<?php

class ExceptionTest extends PHPUnit\Framework\TestCase
{
    public function test_string_form_names_the_file_and_line()
    {
        $exception = new Ruckusing_Exception('Synthetic failure', Ruckusing_Exception::QUERY_ERROR);

        $this->assertSame("\nExceptionTest.php(" . (__LINE__ - 2) . ") : Synthetic failure\n", (string) $exception);
    }

    public function recoverable_errors()
    {
        return array(
            'warning' => array(E_WARNING),
            'notice' => array(E_NOTICE),
            'deprecation' => array(E_DEPRECATED),
            'user notice' => array(E_USER_NOTICE),
            'user deprecation' => array(E_USER_DEPRECATED),
        );
    }

    public function stopping_errors()
    {
        return array(
            'user warning' => array(E_USER_WARNING),
            'user error' => array(E_USER_ERROR),
        );
    }

    /**
     * @dataProvider recoverable_errors
     */
    public function test_error_handler_reports_and_continues_after($code)
    {
        list($exit_code, $output, $errors) = $this->run_php(
            "Ruckusing_Exception::errorHandler({$code}, 'Synthetic message', '/app/migration.php', 12); echo 'continued';"
        );

        $this->assertSame(0, $exit_code);
        $this->assertSame('continued', $output);
        $this->assertSame("\nmigration.php(12) : Synthetic message\n\n", $errors);
    }

    /**
     * @dataProvider stopping_errors
     */
    public function test_error_handler_stops_on_other_errors($code)
    {
        list($exit_code, $output, $errors) = $this->run_php(
            "Ruckusing_Exception::errorHandler({$code}, 'Synthetic message', '/app/migration.php', 12); echo 'continued';"
        );

        $this->assertSame(1, $exit_code);
        $this->assertSame('', $output);
        $this->assertSame("\nmigration.php(12) : Synthetic message\n\n", $errors);
    }

    public function test_exception_handler_reports_and_stops()
    {
        list($exit_code, $output, $errors) = $this->run_php(
            "Ruckusing_Exception::exceptionHandler(new Exception('Synthetic failure')); echo 'continued';"
        );

        $this->assertSame(1, $exit_code);
        $this->assertSame('', $output);
        $this->assertSame("\nCommand line code(1) : Synthetic failure\n\n", $errors);
    }

    private function run_php($code)
    {
        $require = 'require ' . var_export(RUCKUSING_BASE . '/lib/Ruckusing/Exception.php', true) . '; ';
        $process = proc_open(
            array(PHP_BINARY, '-d', 'display_errors=stderr', '-r', $require . $code),
            array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
            $pipes
        );
        $output = stream_get_contents($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return array(proc_close($process), $output, $errors);
    }
}
