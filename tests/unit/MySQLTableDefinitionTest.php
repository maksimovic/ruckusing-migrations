<?php

/**
 * Implementation of MySQLTableDefinitionTest
 * To run these unit-tests an empty test database needs to be setup in database.inc.php
 * and of course, it has to really exist.
 *
 * @category Ruckusing_Tests
 * @package  Ruckusing_Migrations
 * @author   (c) Cody Caughlan <codycaughlan % gmail . com>
 */
class MySQLTableDefinitionTest extends PHPUnit\Framework\TestCase
{
    private $adapter;

    /**
     * Setup commands before test case
     */
    protected function setUp(): void
    {
        $ruckusing_config = ruckusing_test_config();

        if (!is_array($ruckusing_config) || !(array_key_exists("db", $ruckusing_config) && array_key_exists("mysql_test", $ruckusing_config['db']))) {
            $this->markTestSkipped('Set RUCKUSING_TEST_MYSQL_HOST to run the MySQL tests');
        }

        $test_db = $ruckusing_config['db']['mysql_test'];
        //setup our log
        $logger = Ruckusing_Util_Logger::instance(RUCKUSING_BASE . '/tests/logs/test.log');

        $this->adapter = new Ruckusing_Adapter_MySQL_Base($test_db, $logger);
        $this->adapter->logger->log("Test run started: " . date('Y-m-d g:ia T') );
    }

    /**
     * shutdown commands after test case
     */
    protected function tearDown(): void
    {
        //delete any tables we created
        if ($this->adapter->has_table('users',true)) {
            $this->adapter->drop_table('users');
        }
    }

    /**
     * test column definition
     */
    public function test_column_definition()
    {
        $c = new Ruckusing_Adapter_ColumnDefinition($this->adapter, "last_name", "string", array('limit' => 32));
        $this->assertEquals("`last_name` varchar(32)", trim($c));

        $c = new Ruckusing_Adapter_ColumnDefinition($this->adapter, "last_name", "string", array('null' => false));
        $this->assertEquals("`last_name` varchar(255) NOT NULL", trim($c));

        $c = new Ruckusing_Adapter_ColumnDefinition($this->adapter, "last_name", "string", array('default' => 'abc', 'null' => false));
        $this->assertEquals("`last_name` varchar(255) DEFAULT 'abc' NOT NULL", trim($c));

        $c = new Ruckusing_Adapter_ColumnDefinition($this->adapter, "created_at", "datetime", array('null' => false));
        $this->assertEquals("`created_at` datetime NOT NULL", trim($c));

        $c = new Ruckusing_Adapter_ColumnDefinition($this->adapter, "id", "integer", array("primary_key" => true, "unsigned" => true));
        $this->assertEquals("`id` int(11) UNSIGNED", trim($c));
    }

    /**
     * test column definition with limit
     */
    public function test_column_definition_with_limit()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $table = $bm->create_table($table_name);
        $table->column('username', 'string', array('limit' => 17));
        $table->finish();

        $username_actual = $this->adapter->column_info($table_name, "username");
        $this->assertEquals('varchar(17)', $username_actual['type']);
        $bm->drop_table($table_name);
    }

    /**
     * test column definition with not null
     */
    public function test_column_definition_with_not_null()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $table = $bm->create_table($table_name);
        $table->column('username', 'string', array('limit' => 17, 'null' => false));
        $table->finish();

        $username_actual = $this->adapter->column_info($table_name, "username");
        $this->assertEquals('varchar(17)', $username_actual['type']);
        $this->assertEquals('NO', $username_actual['null']);
        $bm->drop_table($table_name);
    }

    /**
     * test column definition with default value
     */
    public function test_column_definition_with_default_value()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $table = $bm->create_table($table_name);
        $table->column('username', 'string', array('limit' => 17, 'default' => 'thor'));
        $table->finish();

        $username_actual = $this->adapter->column_info($table_name, "username");
        $this->assertEquals('varchar(17)', $username_actual['type']);
        $this->assertEquals('thor', $username_actual['default']);
        $bm->drop_table($table_name);
    }

    /**
     * test timestamp definition with default value
     */
    public function test_timestamps_with_default_value()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $table = $bm->create_table($table_name);
        $table->timestamps();
        $table->finish();

        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals('created_at', $col['field']);
        $this->assertEquals('datetime', $col['type']);
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals('updated_at', $col['field']);
        $this->assertEquals('timestamp', $col['type']);
        $bm->drop_table($table_name);
    }

    /**
     * test timestamp definition with defined value
     */
    public function test_timestamps_with_defined_value()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $created = "created";
        $updated = "updated";
        $table = $bm->create_table($table_name);
        $table->timestamps($created, $updated);
        $table->finish();

        $col = $this->adapter->column_info($table_name, $created);
        $this->assertEquals($created, $col['field']);
        $this->assertEquals('datetime', $col['type']);
        $col = $this->adapter->column_info($table_name, $updated);
        $this->assertEquals($updated, $col['field']);
        $this->assertEquals('timestamp', $col['type']);
        $bm->drop_table($table_name);
    }

    /**
     * test multiple primary keys
     */
    public function test_multiple_primary_keys()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $table = $bm->create_table($table_name, array('id' => false));
        $table->column('user_id', 'integer', array('unsigned' => true, 'primary_key' => true));
        $table->column('username', 'string', array('primary_key' => true));
        $table->finish();

        $user_id_actual = $this->adapter->column_info($table_name, "user_id");
        $username_actual = $this->adapter->column_info($table_name, "username");
        $this->assertEquals('PRI', $user_id_actual['key']);
        $this->assertEquals('PRI', $username_actual['key']);

        //make sure there is NO 'id' column
        $id_actual = $this->adapter->column_info($table_name, "id");
        $this->assertEquals(NULL, $id_actual);
        $bm->drop_table($table_name);
    }

    /**
     * test custom primary key with auto-increment
     */
    public function test_custom_primary_key_with_auto_increment()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $ts = time();
        $table_name = "users_$ts";
        $table = $bm->create_table($table_name, array('id' => false));
        $table->column('user_id', 'integer', array('unsigned' => true, 'primary_key' => true, 'auto_increment' => true));
        $sql = $table->finish();

        $user_id_actual = $this->adapter->column_info($table_name, "user_id");
        $this->assertEquals('PRI', $user_id_actual['key']);
        $this->assertEquals('auto_increment', $user_id_actual['extra']);

        //make sure there is NO 'id' column
        $id_actual = $this->adapter->column_info($table_name, "id");
        $this->assertEquals(NULL, $id_actual);
        $bm->drop_table($table_name);
    }

    /**
     * test that we can generate a table w/o a primary key
     */
    public function test_generate_table_without_primary_key()
    {
        $t1 = new Ruckusing_Adapter_MySQL_TableDefinition($this->adapter, "users", array('id' => false, 'options' => 'Engine=InnoDB') );
        $t1->column("first_name", "string");
        $t1->column("last_name", "string", array('limit' => 32));
        $actual = $t1->finish();

        $col = $this->adapter->column_info("users", "id");
        $this->assertEquals(null, $col);
    }

    public function test_rejects_another_adapter()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ADAPTER);
        $this->expectExceptionMessage('Invalid MySQL Adapter instance.');

        new Ruckusing_Adapter_MySQL_TableDefinition($this->createMock(Ruckusing_Adapter_Sqlite3_Base::class), 'users');
    }

    public function test_rejects_an_empty_name()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage("Invalid 'name' parameter");

        new Ruckusing_Adapter_MySQL_TableDefinition($this->adapter, '');
    }

    public function test_a_named_id_joins_the_primary_key()
    {
        $table = $this->adapter->create_table('users', array('id' => 'user_id'));
        $table->column('name', 'string');

        $this->assertStringContainsString('PRIMARY KEY (`user_id`,`id`)', $table->finish(true));
    }

    public function test_the_connection_charset_is_the_table_default()
    {
        $config = ruckusing_test_config();
        $adapter = new Ruckusing_Adapter_MySQL_Base(array_merge($config['db']['mysql_test'], array('charset' => 'utf8mb4')), $this->adapter->logger);

        $table = $adapter->create_table('users');
        $table->column('name', 'string');

        $this->assertStringEndsWith(' DEFAULT CHARSET=utf8mb4;', $table->finish(true));
    }

    public function test_temporary_tables()
    {
        $table = $this->adapter->create_table('users', array('temporary' => true));
        $table->column('name', 'string');

        $this->assertStringStartsWith('CREATE TEMPORARY TABLE `users`', $table->finish(true));
    }

    public function test_force_replaces_an_existing_table()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string');
        $table->finish();

        $table = $this->adapter->create_table('users', array('force' => true));
        $table->column('email', 'string');
        $table->finish();

        $this->assertNull($this->adapter->column_info('users', 'name'));
        $this->assertNotNull($this->adapter->column_info('users', 'email'));
    }

    public function test_a_repeated_column_is_rejected_by_the_database()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string');
        $table->column('name', 'string');

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::QUERY_ERROR);

        @$table->finish();
    }
}
