<?php

class ColumnDefinitionTest extends PHPUnit\Framework\TestCase
{
    public function invalid_definitions()
    {
        return array(
            'no adapter' => array(false, 'name', 'string', Ruckusing_Exception::INVALID_ADAPTER, 'Invalid Adapter instance.'),
            'empty name' => array(true, '', 'string', Ruckusing_Exception::INVALID_ARGUMENT, "Invalid 'name' parameter"),
            'name that is not a string' => array(true, 5, 'string', Ruckusing_Exception::INVALID_ARGUMENT, "Invalid 'name' parameter"),
            'empty type' => array(true, 'name', '', Ruckusing_Exception::INVALID_ARGUMENT, "Invalid 'type' parameter"),
        );
    }

    /**
     * @dataProvider invalid_definitions
     */
    public function test_invalid_definitions_are_rejected($with_adapter, $name, $type, $code, $message)
    {
        $adapter = $with_adapter ? $this->createMock(Ruckusing_Adapter_Sqlite3_Base::class) : new stdClass();

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode($code);
        $this->expectExceptionMessage($message);

        new Ruckusing_Adapter_ColumnDefinition($adapter, $name, $type);
    }
}
