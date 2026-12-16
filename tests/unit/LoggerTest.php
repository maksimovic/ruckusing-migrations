<?php

class LoggerTest extends PHPUnit\Framework\TestCase
{
    private $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'ruckusing-log');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function test_writes_each_message_on_its_own_line()
    {
        $logger = Ruckusing_Util_Logger::instance($this->file);
        $logger->log('Synthetic message');
        $logger->close();

        $this->assertMatchesRegularExpression('/^\w{3} \d{2} \d{2}:\d{2}:\d{2} \[info\] Synthetic message\n$/', file_get_contents($this->file));
    }

    public function test_a_closed_logger_refuses_to_log()
    {
        $logger = Ruckusing_Util_Logger::instance($this->file);
        $logger->close();

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_LOG);
        $this->expectExceptionMessage("Error: logfile '{$this->file}' not open for writing!");

        $logger->log('Synthetic message');
    }
}
