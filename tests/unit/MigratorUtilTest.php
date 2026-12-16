<?php

class MigratorUtilTest extends TaskTestCase
{
    public function test_requires_an_adapter()
    {
        $this->expectRuckusingException(Ruckusing_Exception::INVALID_ADAPTER, 'Adapter must be implement Ruckusing_Adapter_Base!');

        new Ruckusing_Util_Migrator(new stdClass());
    }

    public function test_runnable_migrations_are_remembered_per_direction_and_target()
    {
        $config = $this->config();
        $runner = $this->runner($config);
        $adapter = $runner->get_adapter();
        $adapter->create_schema_version_table();
        $directories = $runner->migrations_directories();
        $migrator = new Ruckusing_Util_Migrator($adapter);

        $first = $migrator->get_runnable_migrations($directories, 'up', self::VERSIONS[1]);
        $adapter->set_current_version(self::VERSIONS[0]);

        $this->assertCount(2, $first);
        $this->assertSame($first, $migrator->get_runnable_migrations($directories, 'up', self::VERSIONS[1]));
        $this->assertCount(1, $migrator->get_runnable_migrations($directories, 'up', self::VERSIONS[1], false));
    }
}
