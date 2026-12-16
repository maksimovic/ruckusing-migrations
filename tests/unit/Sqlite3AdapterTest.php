<?php

/**
 * @category Ruckusing_Tests
 * @package  Ruckusing_Migrations
 * @author   (c) Andrzej Oczkowicz <andrzejoczkowicz % gmail . com>
 */
class Sqlite3AdapterTest extends PHPUnit\Framework\TestCase
{
    /**
     * @var $adapter Ruckusing_Adapter_Sqlite3_Base
     */
    private $adapter;

    protected function setUp(): void
    {
        parent::setUp();
        $ruckusing_config = ruckusing_test_config();

        if (!is_array($ruckusing_config) || !(array_key_exists("db", $ruckusing_config) && array_key_exists("sqlite_test", $ruckusing_config['db']))) {
            $this->markTestSkipped("\n'sqlite_test' DB is not defined in config/database.inc.php\n\n");
        }

        $test_db = $ruckusing_config['db']['sqlite_test'];

        $logger = Ruckusing_Util_Logger::instance(RUCKUSING_BASE . '/tests/logs/test.log');

        $this->adapter = new Ruckusing_Adapter_Sqlite3_Base($test_db, $logger);
        $this->adapter->logger->log("Test run started: " . date('Y-m-d g:ia T'));
        $this->adapter->query('DROP TABLE IF EXISTS test');
        $this->adapter->query('CREATE TABLE test(id int)');
    }

    protected function tearDown(): void
    {
        if ($this->adapter->has_table('users', true)) {
            $this->adapter->drop_table('users');
        }

        if ($this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME, true)) {
            $this->adapter->drop_table(RUCKUSING_TS_SCHEMA_TBL_NAME);
        }

        $this->adapter->query('DROP TABLE IF EXISTS test');
        parent::tearDown();
    }

    public function test_select_one()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $id1 = $this->adapter->query(sprintf("INSERT INTO users (name, age) VALUES ('%s', %d)", 'Taco', 32));
        $this->assertEquals(1, $id1);

        $result = $this->adapter->select_one(sprintf("SELECT * FROM users WHERE name = '%s'", 'Taco'));
        $this->assertEquals(true, is_array($result));
        $this->assertEquals('Taco', $result['name']);
        $this->assertEquals(32, $result['age']);

        $this->adapter->drop_table('users');
    }

    public function test_query_create()
    {
        $this->adapter->query('INSERT INTO test(id) VALUES(1)');

        $id = $this->adapter->query('SELECT id FROM test LIMIT 1');
        $this->assertEquals(1, $id[0]['id']);
    }

    public function test_convert_native_types()
    {
        $sql = $this->adapter->type_to_sql('string');

        $this->assertEquals('varchar(255)', $sql);
    }

    public function test_convert_native_types_limit()
    {
        $sql = $this->adapter->type_to_sql('string', array('limit' => 50));

        $this->assertEquals('varchar(50)', $sql);
    }

    public function test_table_exists()
    {
        $this->assertTrue($this->adapter->table_exists('test'));
        $this->assertFalse($this->adapter->table_exists('not_existing_table'));
    }

    public function test_rename_existing_table()
    {
        $this->adapter->query('DROP TABLE IF EXISTS test1234');

        $this->assertTrue($this->adapter->rename_table('test', 'test1234'));

        $this->assertFalse($this->adapter->table_exists('test'));
        $this->assertTrue($this->adapter->table_exists('test1234'));

        $this->adapter->query('DROP TABLE IF EXISTS test1234');
    }

    public function test_add_new_column()
    {
        $this->assertTrue($this->adapter->add_column('test', 'name', 'string', array('limit' => 10)));
        $this->assertEquals(array(
            'name' => 'name',
            'type' => 'varchar(10)',
            'field' => 'name',
            'null' => 1,
            'default' => null
        ), $this->adapter->column_info('test', 'name'));
    }

    public function test_can_list_indexes()
    {
        $this->adapter->execute_ddl('DROP TABLE IF EXISTS "animals"');
        $this->adapter->execute_ddl("CREATE TABLE animals (id integer primary key, name varchar(32))");
        $this->adapter->execute_ddl("CREATE INDEX idx_animals_on_name ON animals(name)");
        $indexes = $this->adapter->indexes('animals');
        $length = count($indexes);
        $this->assertEquals(1, $length);
        $this->adapter->execute_ddl('DROP TABLE IF EXISTS "animals"');
    }

    public function test_create_schema_version_table()
    {
        //force drop, start from a clean slate
        if ($this->adapter->table_exists(RUCKUSING_TS_SCHEMA_TBL_NAME, true)) {
            $this->adapter->drop_table(RUCKUSING_TS_SCHEMA_TBL_NAME);
        }
        $this->adapter->create_schema_version_table();
        $this->assertEquals(true, $this->adapter->table_exists(RUCKUSING_TS_SCHEMA_TBL_NAME, true));
    }

    public function test_can_dump_schema()
    {
        $this->adapter->execute_ddl('DROP TABLE IF EXISTS "animals"');
        $this->adapter->execute_ddl("CREATE TABLE animals (id serial primary key, name varchar(32))");
        $this->adapter->execute_ddl("CREATE INDEX idx_animals_on_name ON animals(name)");
        $file = RUCKUSING_BASE . '/tests/logs/schema.txt';
        $this->adapter->schema($file);
        $this->assertFileExists($file);
        if (file_exists($file)) {
            unlink($file);
        }
        $this->adapter->execute_ddl('DROP TABLE IF EXISTS "animals"');
    }

    public function test_ensure_table_does_not_exist()
    {
        $this->assertEquals(false, $this->adapter->has_table('unknown_table'));
    }

    public function test_ensure_table_does_exist()
    {
        //first make sure the table does not exist
        $users = $this->adapter->has_table('users', true);
        $this->assertEquals(false, $users);
        $t1 = new Ruckusing_Adapter_Sqlite3_TableDefinition($this->adapter, "users");
        $t1->column("email", "string", array('limit' => 20));
        $sql = $t1->finish();

        $users = $this->adapter->table_exists('users', true);
        $this->assertEquals(true, $users);
        $this->drop_table('users');
    }

    private function drop_table($table)
    {
        if ($this->adapter->has_table($table, true)) {
            $this->adapter->drop_table($table);
        }
    }

    public function test_database_creation()
    {
        $this->markTestSkipped('In sqlite create database is unsupported - http://www.sqlite.org');
    }

    /**
     * test index name too long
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

    public function test_custom_primary_key_1()
    {
        $this->drop_table('users');
        $t1 = new Ruckusing_Adapter_Sqlite3_TableDefinition($this->adapter, "users", array('id' => true));
        $t1->column("user_id", "integer", array("primary_key" => true));
        $sql = $t1->finish(true);
        $this->assertStringContainsString('PRIMARY KEY (' . $this->adapter->identifier('user_id') . ',' . $this->adapter->identifier('id') . ')', $sql);
        $this->drop_table('users');
    }

    public function test_column_definition()
    {
        $expected = '"age" varchar(255)';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string"));

        $expected = '"age" varchar(32)';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string", array('limit' => 32)));

        $expected = '"age" varchar(32) NOT NULL';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string", array('limit' => 32, 'null' => false)));

        $expected = '"age" varchar(32) DEFAULT \'abc\' NOT NULL';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string", array('limit' => 32, 'default' => 'abc', 'null' => false)));

        $expected = '"age" varchar(32) DEFAULT \'abc\'';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "string", array('limit' => 32, 'default' => 'abc')));

        $expected = '"age" integer';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "integer"));

        $expected = '"age" integer';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "mediuminteger"));

        $expected = '"weight" smallint(1)';
        $this->assertEquals($expected, $this->adapter->column_definition("weight", "tinyinteger", array('limit' => 1)));

        $expected = '"active" boolean';
        $this->assertEquals($expected, $this->adapter->column_definition("active", "boolean"));

        $expected = '"weight" bigint';
        $this->assertEquals($expected, $this->adapter->column_definition("weight", "biginteger"));

        $expected = '"age" text';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "tinytext"));

        $expected = '"age" blob';
        $this->assertEquals($expected, $this->adapter->column_definition("age", "longbinary"));

    }

    public function test_column_info()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $actual = $this->adapter->column_info("users", "name");
        $this->assertEquals('varchar(20)', $actual['type']);
        $this->assertEquals('name', $actual['field']);
        $this->drop_table('users');
    }

    public function test_rename_table()
    {
        $this->adapter->drop_table('users');
        $this->adapter->drop_table('users_new');
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $this->assertTrue($this->adapter->has_table('users'));
        $this->assertFalse($this->adapter->has_table('users_new'));
        //rename it
        $this->adapter->rename_table('users', 'users_new');
        $this->assertFalse($this->adapter->has_table('users'));
        $this->assertTrue($this->adapter->has_table('users_new'));
        //clean up
        $this->adapter->drop_table('users');
        $this->adapter->drop_table('users_new');
    }

    public function test_rename_column()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_add_column()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals("name", $col['field']);

        //add column
        $this->adapter->add_column("users", "fav_color", "string", array('limit' => 32));
        $col = $this->adapter->column_info("users", "fav_color");
        $this->assertEquals("fav_color", $col['field']);
        $this->assertEquals('varchar(32)', $col['type']);

        //add column
        $this->adapter->add_column("users", "latitude", "decimal", array('precision' => 10, 'scale' => 2));
        $col = $this->adapter->column_info("users", "latitude");
        $this->assertEquals("latitude", $col['field']);
        $this->assertEquals('decimal', $col['type']);

        //add column with unsigned parameter
        $this->adapter->add_column("users", "age", "integer", array('limit' => 2)); // the limit will be ignored
        $col = $this->adapter->column_info("users", "age");
        $this->assertEquals("age", $col['field']);
        $this->assertEquals('integer(2)', $col['type']);

        //add column with biginteger datatype
        $this->adapter->add_column("users", "weight", "biginteger");
        $col = $this->adapter->column_info("users", "weight");
        $this->assertEquals("weight", $col['field']);
        $this->assertEquals('bigint', $col['type']);
        $this->drop_table('users');
    }

    public function test_remove_column()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_change_column()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_add_index()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('title', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $this->adapter->add_index("users", "name");

        $this->assertEquals(true, $this->adapter->has_index("users", "name"));
        $this->assertEquals(false, $this->adapter->has_index("users", "age"));

        $this->adapter->add_index("users", "age", array('unique' => true));
        $this->assertEquals(true, $this->adapter->has_index("users", "age"));

        $this->adapter->add_index("users", "title", array('name' => 'index_on_super_title'));
        $this->assertEquals(true, $this->adapter->has_index("users", "title", array('name' => 'index_on_super_title')));
        $this->adapter->remove_index("users", array("name", "age"), array('name' => 'index_on_super_title'));
        $this->assertEquals(false, $this->adapter->has_index("users", "title", array('name' => 'index_on_super_title')));

        $this->drop_table('users');
    }

    public function test_multi_column_index()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();
        $this->adapter->add_index("users", array("name", "age"));

        $this->assertEquals(true, $this->adapter->has_index("users", array("name", "age")));

        //drop it
        $this->adapter->remove_index("users", array("name", "age"));
        $this->assertEquals(false, $this->adapter->has_index("users", array("name", "age")));
        $this->drop_table('users');
    }

    public function test_remove_index_with_default_index_name()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        //$this->adapter->execute_ddl("CREATE TABLE users ( name varchar(20), age int(3) );");
        $this->adapter->add_index("users", "name");

        $this->assertEquals(true, $this->adapter->has_index("users", "name"));

        //drop it
        $this->adapter->remove_index("users", "name");
        $this->assertEquals(false, $this->adapter->has_index("users", "name"));
        $this->drop_table('users');
    }

    public function test_remove_index_with_custom_index_name()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $this->adapter->add_index("users", "name", array('name' => 'my_special_index'));

        $this->assertTrue($this->adapter->has_index("users", "name", array('name' => 'my_special_index')));

        //drop it
        $this->adapter->remove_index("users", "name", array('name' => 'my_special_index'));
        $this->assertFalse($this->adapter->has_index("users", "name", array('name' => 'my_special_index')));
        $this->drop_table('users');
    }

    public function test_add_timestamps()
    {
      $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_remove_timestamps()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_add_empty_timestamps()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_add_named_timestamps()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_remove_named_timestamps()
    {
        $this->markTestSkipped('In sqlite alter columns operations are unsupported - http://www.sqlite.org/omitted.html');
    }

    public function test_select_all_and_returning()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $id1 = $this->adapter->query(sprintf("INSERT INTO users (name, age) VALUES ('%s', %d)", 'Taco', 32));
        $this->assertEquals(1, $id1);
        $id2 = $this->adapter->query(sprintf("INSERT INTO users (name, age) VALUES ('%s', %d)", 'Bumblebee', 76));
        $this->assertEquals(2, $id2);
        $results = $this->adapter->select_all('SELECT * FROM users ORDER BY name ASC');
        $this->assertEquals(2, count($results));
        $first = $results[0];
        $this->assertEquals('Bumblebee', $first['name']);
        $this->assertEquals(76, $first['age']);
        $second = $results[1];
        $this->assertEquals('Taco', $second['name']);
        $this->assertEquals(32, $second['age']);

        $this->drop_table('users');
    }

    public function test_multiple_queries()
    {
        $this->adapter->execute_ddl("CREATE TABLE users ( name varchar(20) );");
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
     */
    public function test_multiple_queries_error_in_second_query()
    {
        $this->expectException(Ruckusing_Exception::class);

        $this->adapter->execute_ddl("CREATE TABLE users ( name varchar(20) );");
        @$this->adapter->multi_query("
            INSERT INTO users (name)
            VALUES ('Bill');
            INSERT INTO users (name2)
            VALUES ('John')
        ");
    }

    public function connection_failures()
    {
        return array(
            'no settings' => array(null, 'Could not extract DB connection information from:'),
            'a file that cannot be opened' => array(
                array('type' => 'sqlite', 'database' => '/nonexistent-ruckusing-dir/test.sqlite3', 'host' => 'localhost'),
                'Could not connect to the DB, check database name.'
            ),
        );
    }

    /**
     * @dataProvider connection_failures
     */
    public function test_connection_failures_are_reported($dsn, $message)
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_CONFIG);
        $this->expectExceptionMessage($message);

        new Ruckusing_Adapter_Sqlite3_Base($dsn, $this->adapter->logger);
    }

    public function test_database_name_and_quoting()
    {
        $config = ruckusing_test_config();

        $this->assertSame($config['db']['sqlite_test']['database'], $this->adapter->get_database_name());
        $this->assertSame("'Sam's'", $this->adapter->quote("Sam's"));
        $this->assertSame("Sam''s", $this->adapter->quote_string("Sam's"));
    }

    public function test_adapter_accessors()
    {
        $this->adapter->set_db('other_db');

        $this->assertSame('other_db', $this->adapter->get_db());
        $this->assertSame($this->adapter->logger, $this->adapter->get_logger(null));
    }

    public function test_logger_must_be_a_ruckusing_logger()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage('Logger parameter must be instance of Ruckusing_Util_Logger');

        $this->adapter->set_logger(new stdClass());
    }

    public function test_update_query_returns_true()
    {
        $this->adapter->query('INSERT INTO test(id) VALUES(1)');

        $this->assertTrue($this->adapter->query('UPDATE test SET id = 2'));
        $this->assertSame(array('id' => 2), $this->adapter->select_one('SELECT id FROM test'));
    }

    public function failing_queries()
    {
        return array(
            'query' => array('query', 'SELECT * FROM missing_table', "Error executing 'query' with:\nSELECT * FROM missing_table"),
            'select_one' => array('select_one', 'SELECT * FROM missing_table', "Error executing 'query' with:\nSELECT * FROM missing_table"),
            'select_one without a select' => array('select_one', 'DELETE FROM test', 'Query for select_one() is not one of SELECT or SHOW: DELETE FROM test'),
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

    public function unsupported_features()
    {
        return array(
            'create_database' => array('create_database', array('other_db'), true),
            'database_exists' => array('database_exists', array('other_db'), true),
            'drop_database' => array('drop_database', array('other_db'), true),
            'rename_column' => array('rename_column', array('test', 'id', 'key'), true),
            'remove_column' => array('remove_column', array('test', 'id'), null),
            'change_column' => array('change_column', array('test', 'id', 'string'), null),
            'add_timestamps' => array('add_timestamps', array('test', 'created_at', 'updated_at'), null),
            'remove_timestamps' => array('remove_timestamps', array('test', 'created_at', 'updated_at'), null),
        );
    }

    /**
     * @dataProvider unsupported_features
     */
    public function test_unsupported_features_are_logged($method, $args, $result)
    {
        $log = tempnam(sys_get_temp_dir(), 'ruckusing-sqlite-log');
        $logger = $this->adapter->logger;
        $this->adapter->set_logger(Ruckusing_Util_Logger::instance($log));

        try {
            $this->assertSame($result, call_user_func_array(array($this->adapter, $method), $args));
            $this->adapter->logger->close();
            $this->assertStringContainsString("WARNING: Unsupported SQLite3 feature: {$method}", file_get_contents($log));
        } finally {
            $this->adapter->set_logger($logger);
            unlink($log);
        }
    }

    public function missing_arguments()
    {
        return array(
            'rename_table without a name' => array('rename_table', array('', 'users')),
            'rename_table without a new name' => array('rename_table', array('test', '')),
            'add_column without a table' => array('add_column', array('', 'name', 'string')),
            'add_column without a column' => array('add_column', array('test', '', 'string')),
            'add_column without a type' => array('add_column', array('test', 'name', '')),
            'remove_index without a table' => array('remove_index', array('', 'id')),
            'remove_index without a column' => array('remove_index', array('test', '')),
            'add_index without a table' => array('add_index', array('', 'id')),
            'add_index without a column' => array('add_index', array('test', '')),
            'column_info without a table' => array('column_info', array('', 'id')),
            'column_info without a column' => array('column_info', array('test', '')),
            'has_index without a table' => array('has_index', array('', 'id')),
            'has_index without a column' => array('has_index', array('test', '')),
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

    public function column_options()
    {
        return array(
            'integer default' => array(array('default' => 5), ' DEFAULT 5'),
            'boolean default' => array(array('default' => true), " DEFAULT '1'"),
            'extra' => array(array('extra' => 'COLLATE NOCASE'), ' COLLATE NOCASE'),
            'not an array' => array('none', ''),
        );
    }

    /**
     * @dataProvider column_options
     */
    public function test_column_options($options, $sql)
    {
        $this->assertSame($sql, $this->adapter->add_column_options('string', $options));
    }

    public function test_unknown_column_type_is_rejected()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_ARGUMENT);
        $this->expectExceptionMessage("Error: I don't know what column type of 'geometry' maps to for SQLite3.");

        $this->adapter->type_to_sql('geometry');
    }

    public function test_column_info_of_an_unreadable_table_is_null()
    {
        $this->assertNull(@$this->adapter->column_info('missing table', 'id'));
    }
}
