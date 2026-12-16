<?php

class TaskManagerRegistrationTest extends PHPUnit\Framework\TestCase
{
    public function test_requires_an_adapter()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ADAPTER);
        $this->expectExceptionMessage('Adapter must be implement Ruckusing_Adapter_Base!');

        new Ruckusing_Task_Manager(new stdClass());
    }

    public function test_unknown_task_is_rejected()
    {
        $manager = new Ruckusing_Task_Manager($this->createMock(Ruckusing_Adapter_Sqlite3_Base::class));

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage("Task 'db:nope' is not registered.");

        $manager->get_task('db:nope');
    }

    public function test_task_must_implement_the_task_interface()
    {
        $manager = new Ruckusing_Task_Manager($this->createMock(Ruckusing_Adapter_Sqlite3_Base::class));

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage('Task (sample:plain) does not implement Ruckusing_Task_Interface');

        $manager->register_task('sample:plain', new stdClass());
    }
}
