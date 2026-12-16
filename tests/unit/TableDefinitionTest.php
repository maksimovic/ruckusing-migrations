<?php

class TableDefinitionTest extends PHPUnit\Framework\TestCase
{
    public function test_requires_an_adapter()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ADAPTER);
        $this->expectExceptionMessage('Invalid Adapter instance.');

        new Ruckusing_Adapter_TableDefinition(new stdClass());
    }

    public function test_unknown_methods_are_rejected()
    {
        $definition = new Ruckusing_Adapter_TableDefinition($this->createMock(Ruckusing_Adapter_Sqlite3_Base::class));

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_MIGRATION_METHOD);
        $this->expectExceptionMessage('Method unknown (nope)');

        $definition->nope();
    }

    public function test_a_new_definition_has_no_columns()
    {
        $definition = new Ruckusing_Adapter_TableDefinition($this->createMock(Ruckusing_Adapter_Sqlite3_Base::class));

        $this->assertFalse($definition->included('name'));
        $this->assertSame('', $definition->to_sql());
    }
}
