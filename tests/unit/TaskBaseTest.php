<?php

class TaskBaseTest extends PHPUnit\Framework\TestCase
{
    public function test_keeps_its_adapter()
    {
        $adapter = $this->createMock(Ruckusing_Adapter_Sqlite3_Base::class);
        $task = new Ruckusing_Task_Base($adapter);

        $this->assertSame($adapter, $task->get_adapter());
        $this->assertSame($task, $task->setMigrationsDirectory('/app/migrations'));
    }

    public function test_requires_an_adapter()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ADAPTER);
        $this->expectExceptionMessage('Adapter must be implement Ruckusing_Adapter_Base!');

        new Ruckusing_Task_Base(new stdClass());
    }

    public function test_requires_a_framework_runner()
    {
        $task = new Ruckusing_Task_Base($this->createMock(Ruckusing_Adapter_Sqlite3_Base::class));

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_FRAMEWORK);
        $this->expectExceptionMessage('Framework must be instance of Ruckusing_FrameworkRunner!');

        $task->set_framework(new stdClass());
    }
}
