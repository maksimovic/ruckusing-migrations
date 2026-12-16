<?php

class MigrationBaseTest extends TaskTestCase
{
    /**
     * @dataProvider databases
     */
    public function test_query_methods($database)
    {
        $migration = $this->migration_with_users($database);

        $migration->query("INSERT INTO task_test_users (name) VALUES ('" . $migration->quote_string("O'Brien") . "')");

        $this->assertSame(array('name' => "O'Brien"), $migration->select_one('SELECT name FROM task_test_users'));
        $this->assertSame(array(array('name' => "O'Brien")), $migration->select_all('SELECT name FROM task_test_users'));
    }

    /**
     * @dataProvider databases
     */
    public function test_table_methods($database)
    {
        $config = $this->config($database);
        $migration = $this->migration_with_users($database);

        $migration->add_column('task_test_users', 'email', 'string');
        $migration->rename_table('task_test_users', 'task_test_posts');

        $adapter = $this->adapter($config);
        $this->assertFalse($adapter->table_exists('task_test_users', true));
        $this->assertNotNull($adapter->column_info('task_test_posts', 'email'));
    }

    /**
     * @dataProvider databases
     */
    public function test_column_methods($database)
    {
        if ($database === 'sqlite') {
            $this->markTestSkipped('SQLite does not support renaming, changing or removing columns');
        }
        $config = $this->config($database);
        $migration = $this->migration_with_users($database);
        $migration->add_column('task_test_users', 'age', 'integer');

        $migration->rename_column('task_test_users', 'name', 'full_name');
        $migration->change_column('task_test_users', 'full_name', 'string', array('limit' => 100));
        $migration->remove_column('task_test_users', 'age');

        $adapter = $this->adapter($config);
        $this->assertNull($adapter->column_info('task_test_users', 'name'));
        $this->assertStringContainsString('100', $adapter->column_info('task_test_users', 'full_name')['type']);
        $this->assertNull($adapter->column_info('task_test_users', 'age'));
    }

    /**
     * @dataProvider databases
     */
    public function test_database_methods($database)
    {
        $adapter = $this->adapter($this->config($database));
        $name = 'ruckusing_migration_base_test';
        if ($database !== 'sqlite' && $adapter->database_exists($name)) {
            $adapter->drop_database($name);
        }
        $migration = new Ruckusing_Migration_Base($adapter);

        $this->assertTrue($migration->create_database($name));
        $this->assertTrue($migration->drop_database($name));
    }

    /**
     * @dataProvider databases
     */
    public function test_execute_returns_the_result_of_the_last_statement($database)
    {
        $migration = $this->migration_with_users($database);

        $inserted = $migration->execute("INSERT INTO task_test_users (name) VALUES ('a'); INSERT INTO task_test_users (name) VALUES ('b;c')");
        $selected = $migration->execute("UPDATE task_test_users SET name = name;; SELECT name FROM task_test_users ORDER BY id");
        $deleted = $migration->execute("SELECT name FROM task_test_users; DELETE FROM task_test_users WHERE name = 'a'");

        $this->assertSame($database === 'pgsql' ? true : 2, $inserted);
        $this->assertSame(array(array('name' => 'a'), array('name' => 'b;c')), $selected);
        $this->assertTrue($deleted);
        $this->assertSame(array(array('name' => 'b;c')), $migration->select_all('SELECT name FROM task_test_users'));
        $this->assertNull($migration->execute(' ; '));
    }

    public function test_unknown_methods_are_rejected()
    {
        $migration = new Ruckusing_Migration_Base($this->adapter($this->config()));

        $this->expectRuckusingException(Ruckusing_Exception::INVALID_MIGRATION_METHOD, 'Method unknown (nope)');

        $migration->nope();
    }

    public function test_requires_an_adapter()
    {
        $this->expectRuckusingException(Ruckusing_Exception::INVALID_ADAPTER, 'Adapter must be implement Ruckusing_Adapter_Base!');

        new Ruckusing_Migration_Base(new stdClass());
    }

    private function migration_with_users($database)
    {
        $migration = new Ruckusing_Migration_Base($this->adapter($this->config($database)));
        $users = $migration->create_table('task_test_users');
        $users->column('name', 'string');
        $users->finish();

        return $migration;
    }
}
