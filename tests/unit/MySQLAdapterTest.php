<?php

/**
 * Implementation of MySQLAdapterTest
 * To run these unit-tests an empty test database needs to be setup in database.inc.php
 * and of course, it has to really exist.
 *
 * @category Ruckusing_Tests
 * @package  Ruckusing_Migrations
 * @author   (c) Cody Caughlan <codycaughlan % gmail . com>
 */
class MySQLAdapterTest extends PHPUnit\Framework\TestCase
{
    /** @var Ruckusing_Adapter_MySQL_Base */
    protected $adapter;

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
    }//setUp()

    /**
     * shutdown commands after test case
     */
    protected function tearDown(): void
    {
        //delete any tables we created
        if ($this->adapter->has_table('users', true)) {
            $this->adapter->drop_table('users');
        }

        if ($this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME, true)) {
            $this->adapter->drop_table(RUCKUSING_TS_SCHEMA_TBL_NAME);
        }

        $db = "test_db";
        //delete any databases we created
        if ($this->adapter->database_exists($db)) {
            $this->adapter->drop_database($db);
        }
    }

    /**
     * test create schema version table
     */
    public function test_create_schema_version_table()
    {
        //force drop, start from a clean slate
        if ($this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME, true)) {
            $this->adapter->drop_table(RUCKUSING_TS_SCHEMA_TBL_NAME);
        }
        $this->adapter->create_schema_version_table();
        $this->assertEquals(true, $this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME, true));
    }

    /**
     * test to ensure table does not exist
     */
    public function test_ensure_table_does_not_exist()
    {
        $this->assertEquals(false, $this->adapter->has_table('unknown_table'));
    }

    /**
     * test to ensure table does exist
     */
    public function test_ensure_table_does_exist()
    {
        //first make sure the table does not exist
        $users = $this->adapter->has_table('users', true);
        $this->assertEquals(false, $users);
        $t1 = new Ruckusing_Adapter_MySQL_TableDefinition($this->adapter, "users", array('options' => 'Engine=InnoDB'));
        $t1->column("name", "string", array('limit' => 20));
        $sql = $t1->finish();

        //now make sure it does exist
        $users = $this->adapter->table_exists('users', true);
        $this->assertEquals(true, $users);
        $this->remove_table('users');
    }

    /**
     * Drop a table
     *
     * @param string $table the table to drop
     */
    private function remove_table($table)
    {
        if ($this->adapter->has_table($table, true)) {
            $this->adapter->drop_table($table);
        }
    }

    /**
     * test database creation
     */
    public function test_database_creation()
    {
        $db = "test_db";
        $this->assertEquals(true, $this->adapter->create_database($db));
        $this->assertEquals(true, $this->adapter->database_exists($db));

        $db = "db_does_not_exist";
        $this->assertEquals(false, $this->adapter->database_exists($db));
    }

    /**
     * test drop database
     */
    public function test_database_droppage()
    {
        $db = "test_db";
        //create it
        $this->assertEquals(true, $this->adapter->create_database($db));
        $this->assertEquals(true, $this->adapter->database_exists($db));

        //drop it
        $this->assertEquals(true, $this->adapter->drop_database($db));
        $this->assertEquals(false, $this->adapter->database_exists($db));
    }

    /**
     * test throwing exception on index too long
     */
    public function test_index_name_too_long_throws_exception()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        try {
            srand();
            $table_name = "users_" . rand(0, 1000000);
            $table = $bm->create_table($table_name, array('id' => false));
            $table->column('somecolumnthatiscrazylong', 'integer');
            $table->column('anothercolumnthatiscrazylongrodeclown', 'integer');
            $sql = $table->finish();
            $bm->add_index($table_name, array('somecolumnthatiscrazylong', 'anothercolumnthatiscrazylongrodeclown'));
        } catch (Ruckusing_Exception $exception) {
            if (Ruckusing_Exception::INVALID_INDEX_NAME == $exception->getCode()) {
                $bm->drop_table($table_name);
                $this->addToAssertionCount(1);

                return;
            }
        }
        $this->fail('Expected to raise & catch Ruckusing_Exception::INVALID_INDEX_NAME');
    }

    /**
     * test custom primary key
     */
    public function test_custom_primary_key_1()
    {
        $t1 = new Ruckusing_Adapter_MySQL_TableDefinition($this->adapter, "users", array('id' => true, 'options' => 'Engine=InnoDB') );
        $t1->column("user_id", "integer", array("primary_key" => true));
        $actual = $t1->finish(true);
        $this->assertStringContainsString('PRIMARY KEY (' . $this->adapter->identifier('user_id') . ',' . $this->adapter->identifier('id') . ')', $actual);
        $this->remove_table('users');
    }

    /**
     * test column definition
     */
    public function test_column_definition()
    {
        $expected = "`age` varchar(255)";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string"));

        $expected = "`age` varchar(32)";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string", array('limit' => 32)));

        $expected = "`age` varchar(32) NOT NULL";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string",
                array('limit' => 32, 'null' => false)));

        $expected = "`age` varchar(32) DEFAULT 'abc' NOT NULL";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string",
                array('limit' => 32, 'default' => 'abc', 'null' => false)));

        $expected = "`age` varchar(32) DEFAULT 'abc'";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string",
                array('limit' => 32, 'default' => 'abc')));

        $expected = "`age` int(11)";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "integer"));

        $expected = "`active` tinyint(1)";
        $this->assertEquals($expected, $this->adapter->column_definition("active", "boolean"));

        $expected = "`weight` bigint(20)";
        $this->assertEquals($expected, $this->adapter->column_definition("weight", "biginteger", array('limit' => 20)));

        $expected = "`weight` mediumint(4)";
        $this->assertEquals($expected, $this->adapter->column_definition("weight", "mediuminteger", array('limit' => 4)));

        $expected = "`weight` tinyint(1)";
        $this->assertEquals($expected, $this->adapter->column_definition("weight", "tinyinteger", array('limit' => 1)));

        $expected = "`age` int(11) AFTER `height`";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "integer", array("after" => "height")));

        $expected = "`adapter` enum('mysql','pgsql','ha\'xor')";
        $this->assertEquals($expected, $this->adapter->column_definition("adapter", "enum", array('values' => array('mysql', 'pgsql', "ha'xor"))));

        $expected = "`age` tinytext";
        $this->assertEquals($expected, $this->adapter->column_definition("age", "tinytext"));

	$expected = "`age` longblob";
	$this->assertEquals($expected, $this->adapter->column_definition("age", "longbinary"));
    }//test_column_definition

    /**
     * test column info
     */
    public function test_column_info()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) );");

        $expected = array();
        $actual = $this->adapter->column_info("users", "name");
        $this->assertEquals('varchar(20)', $actual['type'] );
        $this->assertEquals('name', $actual['field'] );
        $this->remove_table('users');
    }

    /**
     * test rename table
     */
    public function test_rename_table()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) );");
        $this->assertEquals(true, $this->adapter->has_table('users') );
        $this->assertEquals(false, $this->adapter->has_table('users_new') );
        //rename it
        $this->adapter->rename_table('users', 'users_new');
        $this->assertEquals(false, $this->adapter->has_table('users') );
        $this->assertEquals(true, $this->adapter->has_table('users_new') );
        //clean up
        $this->adapter->drop_table('users_new');
    }

    /**
     * test rename column
     */
    public function test_rename_column()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) DEFAULT 'abc' NOT NULL);");

        $before = $this->adapter->column_info("users", "name");
        $this->assertEquals('varchar(20)', $before['type'] );
        $this->assertEquals('name', $before['field'] );

        //rename the name column
        $this->adapter->rename_column('users', 'name', 'new_name');

        $after = $this->adapter->column_info("users", "new_name");
        $this->assertEquals('varchar(20)', $after['type'] );
        $this->assertEquals('new_name', $after['field'] );
        
        // assert that we didnt mess up the NOT NULL and DEFAULT
        $this->assertEquals('NO', $after['null'] );
        $this->assertEquals('abc', $after['default'] );

        $this->remove_table('users');
    }

    /**
     * test add column
     */
    public function test_add_column()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) );");

        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals("name", $col['field']);

        //add column
        $this->adapter->add_column("users", "fav_color", "string", array('limit' => 32));
        $col = $this->adapter->column_info("users", "fav_color");
        $this->assertEquals("fav_color", $col['field']);
        $this->assertEquals('varchar(32)', $col['type'] );

        //add column
        $this->adapter->add_column("users", "latitude", "decimal", array('precision' => 10, 'scale' => 2));
        $col = $this->adapter->column_info("users", "latitude");
        $this->assertEquals("latitude", $col['field']);
        $this->assertEquals('decimal(10,2)', $col['type'] );

        //add column with unsigned parameter
        $this->adapter->add_column("users", "age", "integer", array('unsigned' => true));
        $col = $this->adapter->column_info("users", "age");
        $this->assertEquals("age", $col['field']);
        $this->assertMatchesRegularExpression('/^int(\(11\))? unsigned$/', $col['type']);

        //add column with biginteger datatype
        $this->adapter->add_column("users", "weight", "biginteger", array('limit' => 20));
        $col = $this->adapter->column_info("users", "weight");
        $this->assertEquals("weight", $col['field']);
        $this->assertMatchesRegularExpression('/^bigint(\(20\))?$/', $col['type']);

        // Test that the collate option works
        $this->adapter->add_column('users', 'shortcode', 'string', array('collate' => 'utf8_bin'));
        $col = $this->adapter->column_info('users', 'shortcode');
        $this->assertMatchesRegularExpression('/^utf8(mb3)?_bin$/', $col['collation']);

        // Test that the character option works, default collation of latin1 is latin1_swedish_ci
        // http://dev.mysql.com/doc/refman/5.0/en/charset-mysql.html
        $this->adapter->add_column('users', 'highschool', 'string', array('character' => 'latin1'));
        $col = $this->adapter->column_info('users', 'highschool');
        $this->assertEquals('latin1_swedish_ci', $col['collation']);

        $this->remove_table('users');
    }

    /**
     * test drop column
     */
    public function test_remove_column()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20), age int(3) );");

        //verify it exists
        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals("name", $col['field']);

        //drop it
        $this->adapter->remove_column("users", "name");

        //verify it does not exist
        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals(null, $col);
        $this->remove_table('users');
    }

    /**
     * test change column
     */
    public function test_change_column()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20), age int(3) );");

        //verify its type
        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals('varchar(20)', $col['type'] );
        $this->assertEquals('', $col['default'] );

        //change it, add a default too!
        $this->adapter->change_column("users", "name", "string", array('default' => 'abc', 'limit' => 128));

        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals('varchar(128)', $col['type'] );
        $this->assertEquals('abc', $col['default'] );

        // Test collate option
        $this->adapter->change_column("users", "name", "string", array('default' => 'abc', 'limit' => 128,
                'collate' => 'ascii_bin'));
        $col = $this->adapter->column_info('users', 'name');
        $this->assertEquals('ascii_bin', $col['collation']);

        $this->remove_table('users');
    }

    /**
     * test add index
     */
    public function test_add_index()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20), age int(3), title varchar(20) );");
        $this->adapter->add_index("users", "name");

        $this->assertEquals(true, $this->adapter->has_index("users", "name") );
        $this->assertEquals(false, $this->adapter->has_index("users", "age") );

        $this->adapter->add_index("users", "age", array('unique' => true));
        $this->assertEquals(true, $this->adapter->has_index("users", "age") );

        $this->adapter->add_index("users", "title", array('name' => 'index_on_super_title'));
        $this->assertEquals(true, $this->adapter->has_index("users", "title", array('name' => 'index_on_super_title')));
        $this->remove_table('users');
    }

    /**
     * test add multi column index
     */
    public function test_multi_column_index()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20), age int(3) );");
        $this->adapter->add_index("users", array("name", "age"));

        $this->assertEquals(true, $this->adapter->has_index("users", array("name", "age") ));

        //drop it
        $this->adapter->remove_index("users", array("name", "age"));
        $this->assertEquals(false, $this->adapter->has_index("users", array("name", "age") ));
        $this->remove_table('users');
    }

    /**
     * test drop index with default index name
     */
    public function test_remove_index_with_default_index_name()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20), age int(3) );");
        $this->adapter->add_index("users", "name");

        $this->assertEquals(true, $this->adapter->has_index("users", "name") );

        //drop it
        $this->adapter->remove_index("users", "name");
        $this->assertEquals(false, $this->adapter->has_index("users", "name") );
        $this->remove_table('users');
    }

    /**
     * test drop index with custom index name
     */
    public function test_remove_index_with_custom_index_name()
    {
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20), age int(3) );");
        $this->adapter->add_index("users", "name", array('name' => 'my_special_index'));

        $this->assertEquals(true, $this->adapter->has_index("users", "name", array('name' => 'my_special_index')) );

        //drop it
        $this->adapter->remove_index("users", "name", array('name' => 'my_special_index'));
        $this->assertEquals(false, $this->adapter->has_index("users", "name", array('name' => 'my_special_index')) );
        $this->remove_table('users');
    }

    /**
     * test add timestamps
     */
    public function test_add_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `$table_name` ( name varchar(20) );");

        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals("name", $col['field']);

        //add timestamps
        $bm->add_timestamps($table_name);
        
        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals("created_at", $col['field']);
        $this->assertEquals('datetime', $col['type'] );
        
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals("updated_at", $col['field']);
        $this->assertEquals('timestamp', $col['type'] );

        $this->remove_table($table_name);
    }

    /**
     * test remove timestamps
     */
    public function test_remove_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `$table_name` ( name varchar(20), created_at datetime not null, updated_at datetime not null );");
        
        //verify they exists
        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals("created_at", $col['field']);
        
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals("updated_at", $col['field']);

        //drop them
        $bm->remove_timestamps($table_name);

        //verify they does not exist
        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals(null, $col);
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals(null, $col);
        
        $this->remove_table($table_name);
    }

    /**
     * test add empty colmun names timestamps
     */
    public function test_add_empty_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `$table_name` ( name varchar(20) );");

        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals("name", $col['field']);

        try{
          //add timestamps
          $bm->add_timestamps($table_name, "", "");
        } catch (Ruckusing_Exception $exception) {
            if (Ruckusing_Exception::INVALID_ARGUMENT == $exception->getCode()) {
                $this->remove_table($table_name);
                return;
            }
        }
        $this->fail('Expected to raise & catch Ruckusing_Exception::INVALID_ARGUMENT');
    }

    /**
     * test add named timestamps
     */
    public function test_add_named_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        $created_name = 'created';
        $updated_name = 'updated';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE `$table_name` ( name varchar(20) );");

        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals("name", $col['field']);

        //add timestamps
        $bm->add_timestamps($table_name, $created_name, $updated_name);
        
        $col = $this->adapter->column_info($table_name, $created_name);
        $this->assertEquals($created_name, $col['field']);
        $this->assertEquals('datetime', $col['type'] );
        
        $col = $this->adapter->column_info($table_name, $updated_name);
        $this->assertEquals($updated_name, $col['field']);
        $this->assertEquals('timestamp', $col['type'] );

        $this->remove_table($table_name);
    }
    
    /**
     * test remove named timestamps
     */
    public function test_remove_named_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        $created_name = 'created';
        $updated_name = 'updated';

        //create it
        $this->adapter->execute_ddl("CREATE TABLE `$table_name` ( name varchar(20), `$created_name` datetime not null, `$updated_name` datetime not null );");

        //verify they exists
        $col = $this->adapter->column_info($table_name, $created_name);
        $this->assertEquals($created_name, $col['field']);
        
        $col = $this->adapter->column_info($table_name, $updated_name);
        $this->assertEquals($updated_name, $col['field']);

        //drop them
        $bm->remove_timestamps($table_name, $created_name, $updated_name);

        //verify they does not exist
        $col = $this->adapter->column_info($table_name, $created_name);
        $this->assertEquals(null, $col);
        $col = $this->adapter->column_info($table_name, $updated_name);
        $this->assertEquals(null, $col);
        
        $this->remove_table($table_name);
    }

    /**
     * test string quoting
     */
    public function test_string_quoting()
    {
        $unquoted = "Hello Sam's";
        $quoted = "Hello Sam\'s";
        $this->assertEquals($quoted, $this->adapter->quote_string($unquoted));
    }

    public function test_connecting_without_connection_information()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_CONFIG);
        $this->expectExceptionMessage('Could not extract DB connection information from:');

        new Ruckusing_Adapter_MySQL_Base(null, $this->adapter->logger);
    }

    /**
     * test multiple queries
     */
    public function test_multiple_queries()
    {
        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) );");
        $this->adapter->multi_query("
            INSERT INTO users (name)
            VALUES ('Bill');
            INSERT INTO users (name)
            VALUES ('John')
        ");

        $users = $this->adapter->select_all('SELECT * FROM users');
        $expected = array(
            array('name' => 'Bill'),
            array('name' => 'John'),
        );

        $this->assertEquals($expected, $users);
    }

    /**
     * test multiple calls to the multi_query method
     * 
     * (Once failed with "Commands out of sync; you can't run this command now")
     *
     */
    public function test_multiple_multi_query_calls()
    {
        $this->expectNotToPerformAssertions();

        $this->adapter->multi_query("SELECT VERSION()");
        $this->adapter->multi_query("SELECT VERSION()");
        $this->adapter->multi_query("SELECT VERSION(); SELECT VERSION(); ");
    }

    /**
     * test multiple queries with error in first query
     */
    public function test_multiple_queries_error_in_first_query()
    {
        $this->expectException(Ruckusing_Exception::class);

        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) );");
        $this->adapter->multi_query("
            INSERT INTO users (name2)
            VALUES ('Bill');
            INSERT INTO users (name)
            VALUES ('John')
        ");
    }

    /**
     * test multiple queries with error in second query
     */
    public function test_multiple_queries_error_in_second_query()
    {
        $this->expectException(Ruckusing_Exception::class);

        $this->adapter->execute_ddl("CREATE TABLE `users` ( name varchar(20) );");
        $this->adapter->multi_query("
            INSERT INTO users (name)
            VALUES ('Bill');
            INSERT INTO users (name2)
            VALUES ('John')
        ");
    }

    /**
     * test query with trigger
     */
    public function test_query_trigger()
    {
        $this->adapter->multi_query("
            DROP TABLE IF EXISTS test;
            DROP TABLE IF EXISTS log;

            CREATE TABLE `test` (
                `id` INT( 11 ) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `content` TEXT NOT NULL
            ) ENGINE = MYISAM;

            CREATE TABLE `log` (
                `id` INT( 11 ) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                `msg` VARCHAR( 255 ) NOT NULL,
                `time` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `row_id` INT( 11 ) NOT NULL
            ) ENGINE = MYISAM;

            CREATE TRIGGER `update_test` AFTER INSERT ON `test`
            FOR EACH ROW BEGIN
               INSERT INTO log SET msg = 'insert', row_id = NEW.id;
            END;

            INSERT INTO test (id, content)
                VALUES
                  (2, 'Cup');
        ");

        $log = $this->adapter->select_one('SELECT id, msg, row_id FROM log');
        $expected = array(
            'id' => 1,
            'msg' => 'insert',
            'row_id' => 2,
        );
        $this->assertEquals($expected, $log);

        $this->adapter->drop_table('test');
        $this->adapter->drop_table('log');
    }

    public function missing_arguments()
    {
        return array(
            'rename_table without a name' => array('rename_table', array('', 'people')),
            'rename_table without a new name' => array('rename_table', array('users', '')),
            'add_column without a table' => array('add_column', array('', 'name', 'string')),
            'add_column without a column' => array('add_column', array('users', '', 'string')),
            'add_column without a type' => array('add_column', array('users', 'name', '')),
            'rename_column without a table' => array('rename_column', array('', 'name', 'full_name')),
            'rename_column without a column' => array('rename_column', array('users', '', 'full_name')),
            'rename_column without a new name' => array('rename_column', array('users', 'name', '')),
            'change_column without a table' => array('change_column', array('', 'name', 'string')),
            'change_column without a column' => array('change_column', array('users', '', 'string')),
            'change_column without a type' => array('change_column', array('users', 'name', '')),
            'column_info without a table' => array('column_info', array('', 'name')),
            'column_info without a column' => array('column_info', array('users', '')),
            'add_index without a table' => array('add_index', array('', 'name')),
            'add_index without a column' => array('add_index', array('users', '')),
            'remove_index without a table' => array('remove_index', array('', 'name')),
            'remove_index without a column' => array('remove_index', array('users', '')),
            'add_timestamps without a table' => array('add_timestamps', array('', 'created_at', 'updated_at')),
            'add_timestamps without a created column' => array('add_timestamps', array('users', '', 'updated_at')),
            'add_timestamps without an updated column' => array('add_timestamps', array('users', 'created_at', '')),
            'remove_timestamps without a table' => array('remove_timestamps', array('', 'created_at', 'updated_at')),
            'remove_timestamps without a created column' => array('remove_timestamps', array('users', '', 'updated_at')),
            'remove_timestamps without an updated column' => array('remove_timestamps', array('users', 'created_at', '')),
            'has_index without a table' => array('has_index', array('', 'name')),
            'has_index without a column' => array('has_index', array('users', '')),
        );
    }

    /**
     * @dataProvider missing_arguments
     */
    public function test_missing_arguments_are_rejected($method, $args)
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);

        call_user_func_array(array($this->adapter, $method), $args);
    }

    public function failing_queries()
    {
        return array(
            'select through query' => array('query', 'SELECT * FROM missing_table', "Error executing 'query' with:\nSELECT * FROM missing_table"),
            'insert through query' => array('query', 'INSERT INTO missing_table VALUES (1)', "Error executing 'query' with:\nINSERT INTO missing_table VALUES (1)"),
            'select_one' => array('select_one', 'SELECT * FROM missing_table', "Error executing 'query' with:\nSELECT * FROM missing_table"),
            'select_one without a select' => array('select_one', 'DELETE FROM missing_table', 'Query for select_one() is not one of SELECT or SHOW: DELETE FROM missing_table'),
        );
    }

    /**
     * @dataProvider failing_queries
     */
    public function test_failing_queries_throw($method, $query, $message)
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::QUERY_ERROR);
        $this->expectExceptionMessage($message);

        @$this->adapter->$method($query);
    }

    public function test_change_column_without_a_limit_uses_the_type_default()
    {
        $this->create_users_table();

        $this->adapter->change_column('users', 'name', 'string');

        $this->assertStringContainsString('255', $this->adapter->column_info('users', 'name')['type']);
    }

    public function test_column_info_of_a_missing_table_is_null()
    {
        $this->assertNull(@$this->adapter->column_info('missing_table', 'name'));
    }

    public function test_unknown_column_type_is_rejected()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage("I dont know what column type of 'geometry' maps to for MySQL.");

        $this->adapter->type_to_sql('geometry');
    }

    public function decimal_types()
    {
        return array(
            'default precision' => array(array(), 'decimal(10, 0)'),
            'a scale that is not an integer' => array(array('precision' => 5, 'scale' => '2'), 'decimal(5)'),
        );
    }

    /**
     * @dataProvider decimal_types
     */
    public function test_decimal_types($options, $sql)
    {
        $this->assertSame($sql, $this->adapter->type_to_sql('decimal', $options));
    }

    public function test_integer_and_boolean_defaults()
    {
        $this->assertSame(' DEFAULT 5', $this->adapter->add_column_options('integer', array('default' => 5)));
        $this->assertSame(" DEFAULT '1'", $this->adapter->add_column_options('boolean', array('default' => true)));
    }

    public function test_dropping_a_missing_database_returns_false()
    {
        $this->assertFalse($this->adapter->drop_database('test_db'));
    }

    public function test_connecting_to_an_unreachable_server()
    {
        $config = ruckusing_test_config();

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_CONFIG);
        $this->expectExceptionMessage('Could not connect to the DB, check host / user / password');

        @new Ruckusing_Adapter_MySQL_Base(array_merge($config['db']['mysql_test'], array('port' => 1)), $this->adapter->logger);
    }

    private function create_users_table()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();
    }

    public function test_names_and_quoting()
    {
        $config = ruckusing_test_config();

        $this->assertSame($config['db']['mysql_test']['database'], $this->adapter->get_database_name());
        $this->assertSame('`users`', $this->adapter->quote_table('users'));
        $this->assertSame("Sam\\'s", $this->adapter->quote("Sam's"));
        $this->assertSame('Ruckusing_Adapter_MySQL_Base, version 1.0', (string) $this->adapter);
    }

    public function test_creating_an_existing_database_returns_false()
    {
        $this->assertTrue($this->adapter->create_database('test_db'));
        $this->assertFalse($this->adapter->create_database('test_db'));
    }

    public function test_schema_dump_leaves_out_the_old_schema_info_table()
    {
        $this->adapter->execute_ddl('CREATE TABLE schema_info (version int)');
        $file = tempnam(sys_get_temp_dir(), 'ruckusing-schema');

        try {
            $this->adapter->schema($file);
            $this->assertStringNotContainsString('schema_info', file_get_contents($file));
        } finally {
            unlink($file);
            $this->adapter->drop_table('schema_info');
        }
    }

    public function test_indexes_leave_out_the_primary_key()
    {
        $this->create_users_table();
        $this->adapter->add_index('users', 'name');

        $this->assertSame(array(array('name' => 'idx_users_name', 'unique' => false)), $this->adapter->indexes('users'));
    }

    public function test_other_statements_return_true()
    {
        $this->create_users_table();
        $this->adapter->query("INSERT INTO users (name) VALUES ('Taco')");

        $this->assertTrue($this->adapter->query("UPDATE users SET name = 'Burrito'"));
        $this->assertTrue($this->adapter->query('SET @ruckusing_test = 1'));
        $this->assertTrue($this->adapter->query('DO 1'));
    }

    public function float_types()
    {
        return array(
            'no precision' => array(array(), 'float'),
            'precision' => array(array('precision' => 5), 'float(5)'),
            'precision and scale' => array(array('precision' => 5, 'scale' => 2), 'float(5, 2)'),
        );
    }

    /**
     * @dataProvider float_types
     */
    public function test_float_types($options, $sql)
    {
        $this->assertSame($sql, $this->adapter->type_to_sql('float', $options));
    }

    public function test_float_scale_needs_a_precision()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage('Error adding float column: precision cannot be empty if scale is specified');

        $this->adapter->type_to_sql('float', array('scale' => 2));
    }

    public function test_nullable_timestamp()
    {
        $this->assertSame(' NULL', $this->adapter->add_column_options('timestamp', array('null' => true)));
    }

    public function test_function_call_defaults_are_rejected()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage('MySQL does not support function calls as default values, constants only.');

        $this->adapter->add_column_options('datetime', array('default' => 'NOW()'));
    }

    public function connection_failures()
    {
        return array(
            'missing database' => array(array('database' => 'ruckusing_missing_db'), 'Could not select the DB ruckusing_missing_db'),
            'unknown charset' => array(array('charset' => 'no_such_charset'), 'Could not set charset no_such_charset'),
        );
    }

    /**
     * @dataProvider connection_failures
     */
    public function test_connection_failures_are_reported($settings, $message)
    {
        $config = ruckusing_test_config();

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_CONFIG);
        $this->expectExceptionMessage($message);

        @new Ruckusing_Adapter_MySQL_Base(array_merge($config['db']['mysql_test'], $settings), $this->adapter->logger);
    }

    public function own_report_mode_failures()
    {
        return array(
            'unreachable server' => array(array('port' => 1)),
            'missing database' => array(array('database' => 'ruckusing_missing_db')),
        );
    }

    /**
     * @dataProvider own_report_mode_failures
     */
    public function test_mysqli_exceptions_reach_an_application_with_its_own_report_mode($settings)
    {
        $config = ruckusing_test_config();
        $report_mode = (new mysqli_driver())->report_mode;
        mysqli_report(MYSQLI_REPORT_ALL);

        try {
            $this->expectException(mysqli_sql_exception::class);

            new Ruckusing_Adapter_MySQL_Base(array_merge($config['db']['mysql_test'], $settings), $this->adapter->logger);
        } finally {
            mysqli_report($report_mode);
        }
    }

    public function test_ssl_settings_encrypt_the_connection()
    {
        if (!$this->server_has_ssl()) {
            $this->markTestSkipped('The MySQL test server has SSL turned off');
        }
        $config = ruckusing_test_config();

        $adapter = new Ruckusing_Adapter_MySQL_Base(array_merge($config['db']['mysql_test'], array('ssl_enabled' => true)), $this->adapter->logger);
        $status = $adapter->select_one("SHOW SESSION STATUS LIKE 'Ssl_cipher'");

        $this->assertNotSame('', $status['Value']);
    }

    public function test_ssl_settings_fail_against_a_server_without_ssl()
    {
        if ($this->server_has_ssl()) {
            $this->markTestSkipped('The MySQL test server has SSL turned on');
        }
        $config = ruckusing_test_config();

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_CONFIG);
        $this->expectExceptionMessage('Could not connect to the DB, check host / user / password');

        @new Ruckusing_Adapter_MySQL_Base(array_merge($config['db']['mysql_test'], array('ssl_enabled' => true)), $this->adapter->logger);
    }

    private function server_has_ssl()
    {
        $have_ssl = $this->adapter->select_one("SHOW VARIABLES LIKE 'have_ssl'");

        // MySQL 8.4 dropped have_ssl; SSL is on there unless configured off
        return $have_ssl === null || $have_ssl['Value'] === 'YES';
    }

    public function test_json_column()
    {
        $version = $this->adapter->select_one('SELECT VERSION() AS version');
        if (version_compare($version['version'], '5.7.8', '<')) {
            $this->markTestSkipped('MySQL has the json type from 5.7.8');
        }
        $this->create_users_table();

        $this->adapter->add_column('users', 'settings', 'json');

        $column = $this->adapter->column_info('users', 'settings');
        $this->assertSame('json', $column['type']);
    }

    public function test_schema_dump_lists_views_after_tables()
    {
        $this->create_users_table();
        $this->adapter->execute_ddl('CREATE VIEW users_view AS SELECT name FROM users');
        $file = tempnam(sys_get_temp_dir(), 'ruckusing-schema');

        try {
            $this->adapter->schema($file);
            $schema = file_get_contents($file);

            $this->assertStringContainsString('CREATE TABLE `users`', $schema);
            $this->assertMatchesRegularExpression('/VIEW `users_view` AS select/i', $schema);
            $this->assertGreaterThan(strpos($schema, 'CREATE TABLE `users`'), strpos($schema, 'users_view'));
        } finally {
            unlink($file);
            $this->adapter->execute_ddl('DROP VIEW users_view');
        }
    }

    public function test_enum_needs_values()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage('Error adding enum column: there must be at least one value defined');

        $this->adapter->type_to_sql('enum');
    }

    public function test_connects_to_port_3306_when_none_is_set()
    {
        $config = ruckusing_test_config();
        $settings = $config['db']['mysql_test'];
        if ((int) $settings['port'] !== 3306) {
            $this->markTestSkipped('The MySQL test server is not on port 3306');
        }
        unset($settings['port']);

        $adapter = new Ruckusing_Adapter_MySQL_Base($settings, $this->adapter->logger);

        $this->assertSame(array('one' => '1'), $adapter->select_one('SELECT 1 AS one'));
    }

    public function test_a_lost_connection_is_reported()
    {
        $config = ruckusing_test_config();
        $adapter = new Ruckusing_Adapter_MySQL_Base($config['db']['mysql_test'], $this->adapter->logger);
        $connection = $adapter->select_one('SELECT CONNECTION_ID() AS id');
        $this->adapter->execute('KILL ' . (int) $connection['id']);

        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::QUERY_ERROR);
        $this->expectExceptionMessage("Error executing 'query' with:\nSHOW TABLES");

        @$adapter->table_exists('users', true);
    }
}
