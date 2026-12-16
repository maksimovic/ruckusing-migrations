<?php

/**
 * Implementation of PostgresAdapterTest.
 * To run these unit-tests an empty test database needs to be setup in database.inc.php
 * and of course, it has to really exist.
 *
 * @category Ruckusing_Tests
 * @package  Ruckusing_Migrations
 * @author   (c) Cody Caughlan <codycaughlan % gmail . com>
 */
class PostgresAdapterTest extends PHPUnit\Framework\TestCase
{
    /** @var Ruckusing_Adapter_PgSQL_Base */
    protected $adapter;

    /**
     * Setup commands before test case
     */
    protected function setUp(): void
    {
        $ruckusing_config = ruckusing_test_config();

        if (!is_array($ruckusing_config) || !(array_key_exists("db", $ruckusing_config) && array_key_exists("pg_test", $ruckusing_config['db']))) {
            $this->markTestSkipped('Set RUCKUSING_TEST_PGSQL_HOST to run the PostgreSQL tests');
        }

        $test_db = $ruckusing_config['db']['pg_test'];

        //setup our log
        $logger = Ruckusing_Util_Logger::instance(RUCKUSING_BASE . '/tests/logs/test.log');

        $this->adapter = new Ruckusing_Adapter_PgSQL_Base($test_db, $logger);
        $this->adapter->logger->log("Test run started: " . date('Y-m-d g:ia T') );
    }//setUp()

    /**
     * Shutdown commands after test case
     */
    protected function tearDown(): void
    {
        if(!$this->adapter)
          return;
        
        //delete any tables we created
        if ($this->adapter->has_table('users',true)) {
            $this->adapter->drop_table('users');
        }

        if ($this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME,true)) {
            $this->adapter->drop_table(RUCKUSING_TS_SCHEMA_TBL_NAME);
        }

        $db = "test_db";
        //delete any databases we created
        if ($this->adapter->database_exists($db)) {
            $this->adapter->drop_database($db);
        }
    }

    /**
     * test if we can list indexes
     */
    public function test_can_list_indexes()
    {
        $this->adapter->execute_ddl('DROP TABLE IF EXISTS "animals"');
        $this->adapter->execute_ddl("CREATE TABLE animals (id serial primary key, name varchar(32))");
        $this->adapter->execute_ddl("CREATE INDEX idx_animals_on_name ON animals(name)");
        $indexes = $this->adapter->indexes('animals');
        $length = count($indexes);
        $this->assertEquals(1, $length);
        $this->adapter->execute_ddl('DROP TABLE IF EXISTS "animals"');
    }

    /**
     * test create schema version table
     */
    public function test_create_schema_version_table()
    {
        //force drop, start from a clean slate
        if ($this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME,true)) {
            $this->adapter->drop_table(RUCKUSING_TS_SCHEMA_TBL_NAME);
        }
        $this->adapter->create_schema_version_table();
        $this->assertEquals(true, $this->adapter->has_table(RUCKUSING_TS_SCHEMA_TBL_NAME,true) );
    }

    /**
     * test if we can dump the current schema
     */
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

    /**
     * test to ensure table does not exist
     */
    public function test_ensure_table_does_not_exist()
    {
        $this->assertEquals(false, $this->adapter->has_table('unknown_table') );
    }

    /**
     * test to ensure table does exist
     */
    public function test_ensure_table_does_exist()
    {
        //first make sure the table does not exist
        $users = $this->adapter->has_table('users', true);
        $this->assertEquals(false, $users);
        $t1 = new Ruckusing_Adapter_PgSQL_TableDefinition($this->adapter, "users");
        $t1->column("email", "string", array('limit' => 20));
        $sql = $t1->finish();

        $users = $this->adapter->table_exists('users', true);
        $this->assertEquals(true, $users);
        $this->drop_table('users');
    }

    /**
     * test dropping table
     */
    private function drop_table($table)
    {
        if ($this->adapter->has_table($table,true)) {
            $this->adapter->drop_table($table);
        }
    }

    /**
     * test db creation
     */
    public function test_database_creation()
    {
        $db = "test_db";
        $this->assertEquals(true, $this->adapter->create_database($db) );
        $this->assertEquals(true, $this->adapter->database_exists($db) );

        $db = "db_does_not_exist";
        $this->assertEquals(false, $this->adapter->database_exists($db) );
    }

    /**
     * test dropping database
     */
    public function test_database_droppage()
    {
        $db = "test_db";
        //create it
        $this->assertEquals(true, $this->adapter->create_database($db) );
        $this->assertEquals(true, $this->adapter->database_exists($db) );

        //drop it
        $this->assertEquals(true, $this->adapter->drop_database($db) );
        $this->assertEquals(false, $this->adapter->database_exists($db) );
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

    /**
     * test custom primary key 1
     */
    public function test_custom_primary_key_1()
    {
        $this->drop_table('users');
        $t1 = new Ruckusing_Adapter_PgSQL_TableDefinition($this->adapter, "users", array('id' => true) );
        $t1->column("user_id", "integer", array("primary_key" => true));
        $table_create_sql = $t1->finish(true);
        $this->assertStringContainsString('PRIMARY KEY (' . $this->adapter->identifier('user_id') . ',' . $this->adapter->identifier('id') . ')', $table_create_sql);
        $this->drop_table('users');
    }

    /**
     * test column definition
     */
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

	$expected = '"age" bytea';
	$this->assertEquals($expected, $this->adapter->column_definition("age", "longbinary"));

    }

    /**
     * test column info
     */
    public function test_column_info()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $expected = array();
        $actual = $this->adapter->column_info("users", "name");
        $this->assertEquals('character varying(20)', $actual['type'] );
        $this->assertEquals('name', $actual['field'] );
        $this->drop_table('users');
    }

    /**
     * test renaming table
     */
    public function test_rename_table()
    {
        $this->adapter->drop_table('users');
        $this->adapter->drop_table('users_new');
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $this->assertEquals(true, $this->adapter->has_table('users') );
        $this->assertEquals(false, $this->adapter->has_table('users_new') );
        //rename it
        $this->adapter->rename_table('users', 'users_new');
        $this->assertEquals(false, $this->adapter->has_table('users') );
        $this->assertEquals(true, $this->adapter->has_table('users_new') );
        //clean up
        $this->adapter->drop_table('users');
        $this->adapter->drop_table('users_new');
    }

    /**
     * test renaming column
     */
    public function test_rename_column()
    {
        $this->adapter->drop_table('users');
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $before = $this->adapter->column_info("users", "name");
        $this->assertEquals('character varying(20)', $before['type'] );
        $this->assertEquals('name', $before['field'] );

        //rename the name column
        $this->adapter->rename_column('users', 'name', 'new_name');

        $after = $this->adapter->column_info("users", "new_name");
        $this->assertEquals('character varying(20)', $after['type'] );
        $this->assertEquals('new_name', $after['field'] );
        $this->drop_table('users');
    }

    /**
     * test adding column
     */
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
        $this->assertEquals('character varying(32)', $col['type'] );

        //add column
        $this->adapter->add_column("users", "latitude", "decimal", array('precision' => 10, 'scale' => 2));
        $col = $this->adapter->column_info("users", "latitude");
        $this->assertEquals("latitude", $col['field']);
        $this->assertEquals('numeric(10,2)', $col['type'] );

        //add column with unsigned parameter
        $this->adapter->add_column("users", "age", "integer", array('limit' => 2)); // the limit will be ignored
        $col = $this->adapter->column_info("users", "age");
        $this->assertEquals("age", $col['field']);
        $this->assertEquals('integer', $col['type'] );

        //add column with biginteger datatype
        $this->adapter->add_column("users", "weight", "biginteger");
        $col = $this->adapter->column_info("users", "weight");
        $this->assertEquals("weight", $col['field']);
        $this->assertEquals('bigint', $col['type'] );
        $this->drop_table('users');
    }

    /**
     * test dropping column
     */
    public function test_remove_column()
    {
        $this->drop_table('users');
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        //verify it exists
        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals("name", $col['field']);

        //drop it
        $this->adapter->remove_column("users", "name");

        //verify it does not exist
        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals(null, $col);
        $this->drop_table('users');
    }

    /**
     * test changing column
     */
    public function test_change_column()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        //verify its type
        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals('character varying(20)', $col['type'] );
        $this->assertEquals('', $col['default'] );

        //change it, add a default too!
        $this->adapter->change_column("users", "name", "string", array('default' => 'abc', 'limit' => 128));

        $col = $this->adapter->column_info("users", "name");
        $this->assertEquals('character varying(128)', $col['type'] );
        $this->assertEquals("'abc'::character varying", $col['default'] );
        $this->drop_table('users');
    }

    /**
     * test adding index
     */
    public function test_add_index()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('title', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $this->adapter->add_index("users", "name");

        $this->assertEquals(true, $this->adapter->has_index("users", "name") );
        $this->assertEquals(false, $this->adapter->has_index("users", "age") );

        $this->adapter->add_index("users", "age", array('unique' => true));
        $this->assertEquals(true, $this->adapter->has_index("users", "age") );

        $this->adapter->add_index("users", "title", array('name' => 'index_on_super_title'));
        $this->assertEquals(true, $this->adapter->has_index("users", "title", array('name' => 'index_on_super_title')));
        $this->adapter->remove_index("users", array("name", "age"), array('name' => 'index_on_super_title'));
        $this->assertEquals(false, $this->adapter->has_index("users", "title", array('name' => 'index_on_super_title')));

        $this->drop_table('users');
    }

    /**
     * test multi column index
     */
    public function test_multi_column_index()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();
        $this->adapter->add_index("users", array("name", "age"));

        $this->assertEquals(true, $this->adapter->has_index("users", array("name", "age") ));

        //drop it
        $this->adapter->remove_index("users", array("name", "age"));
        $this->assertEquals(false, $this->adapter->has_index("users", array("name", "age") ));
        $this->drop_table('users');
    }

    /**
     * test remove index with default index name
     */
    public function test_remove_index_with_default_index_name()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        //$this->adapter->execute_ddl("CREATE TABLE users ( name varchar(20), age int(3) );");
        $this->adapter->add_index("users", "name");

        $this->assertEquals(true, $this->adapter->has_index("users", "name") );

        //drop it
        $this->adapter->remove_index("users", "name");
        $this->assertEquals(false, $this->adapter->has_index("users", "name") );
        $this->drop_table('users');
    }

    /**
     * test remove index with custom index name
     */
    public function test_remove_index_with_custom_index_name()
    {
        //create it
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $this->adapter->add_index("users", "name", array('name' => 'my_special_index'));

        $this->assertEquals(true, $this->adapter->has_index("users", "name", array('name' => 'my_special_index')) );

        //drop it
        $this->adapter->remove_index("users", "name", array('name' => 'my_special_index'));
        $this->assertEquals(false, $this->adapter->has_index("users", "name", array('name' => 'my_special_index')) );
        $this->drop_table('users');
    }

    /**
     * test add timestamps
     */
    public function test_add_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE $table_name ( name varchar(20) );");

        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals("name", $col['field']);

        //add timestamps
        $bm->add_timestamps($table_name);
        
        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals("created_at", $col['field']);
        $this->assertEquals('timestamp without time zone', $col['type'] );
        
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals("updated_at", $col['field']);
        $this->assertEquals('timestamp without time zone', $col['type'] );

        $this->drop_table($table_name);
    }

    /**
     * test remove timestamps
     */
    public function test_remove_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE $table_name ( name varchar(20), created_at timestamp not null, updated_at timestamp not null );");
        
        //verify they exists
        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals("created_at", $col['field']);
        
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals("updated_at", $col['field']);

        //drop them
        $bm->remove_timestamps($table_name);

        //verify they does not exist
        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals('name', $col['field']);
        $col = $this->adapter->column_info($table_name, "created_at");
        $this->assertEquals(null, $col);
        $col = $this->adapter->column_info($table_name, "updated_at");
        $this->assertEquals(null, $col);
        
        $this->drop_table($table_name);
    }

    /**
     * test add empty colmun names timestamps
     */
    public function test_add_empty_timestamps()
    {
        $bm = new Ruckusing_Migration_Base($this->adapter);
        $table_name = 'users';
        
        //create it
        $this->adapter->execute_ddl("CREATE TABLE $table_name ( name varchar(20) );");

        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals("name", $col['field']);

        try{
          //add timestamps
          $bm->add_timestamps($table_name, "", "");
        } catch (Ruckusing_Exception $exception) {
            if (Ruckusing_Exception::INVALID_ARGUMENT == $exception->getCode()) {
                $this->drop_table($table_name);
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
        $this->adapter->execute_ddl("CREATE TABLE $table_name ( name varchar(20) );");

        $col = $this->adapter->column_info($table_name, "name");
        $this->assertEquals("name", $col['field']);

        //add timestamps
        $bm->add_timestamps($table_name, $created_name, $updated_name);
        
        $col = $this->adapter->column_info($table_name, $created_name);
        $this->assertEquals($created_name, $col['field']);
        $this->assertEquals('timestamp without time zone', $col['type'] );
        
        $col = $this->adapter->column_info($table_name, $updated_name);
        $this->assertEquals($updated_name, $col['field']);
        $this->assertEquals('timestamp without time zone', $col['type'] );

        $this->drop_table($table_name);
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
        $this->adapter->execute_ddl("CREATE TABLE $table_name ( name varchar(20), $created_name timestamp not null, $updated_name timestamp not null );");

        //verify they exists
        $col = $this->adapter->column_info($table_name, $created_name);
        $this->assertEquals($created_name, $col['field']);
        
        $col = $this->adapter->column_info($table_name, $updated_name);
        $this->assertEquals($updated_name, $col['field']);

        //drop them
        $bm->remove_timestamps($table_name, $created_name, $updated_name);

        //verify they does not exist
        $col = $this->adapter->column_info($table_name, $created_name);
        fwrite(STDERR, print_r($col, TRUE));
        $this->assertEquals(null, $col);
        $col = $this->adapter->column_info($table_name, $updated_name);
        fwrite(STDERR, print_r($col, TRUE));
        $this->assertEquals(null, $col);
        
        $this->drop_table($table_name);
    }

    /**
     * test select all and returning
     */
    public function test_select_all_and_returning()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $id1 = $this->adapter->query(sprintf("INSERT INTO users (name, age) VALUES ('%s', %d) RETURNING \"id\"", 'Taco', 32));
        $this->assertEquals(1, $id1);
        $id2 = $this->adapter->query(sprintf("INSERT INTO users (name, age) VALUES ('%s', %d) RETURNING \"id\"", 'Bumblebee', 76));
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

    /**
     * test select one
     */
    public function test_select_one()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->column('age', 'integer');
        $table->finish();

        $id1 = $this->adapter->query(sprintf("INSERT INTO users (name, age) VALUES ('%s', %d) RETURNING \"id\"", 'Taco', 32));
        $this->assertEquals(1, $id1);

        $result = $this->adapter->select_one(sprintf("SELECT * FROM users WHERE name = '%s'", 'Taco'));
        $this->assertEquals(true, is_array($result));
        $this->assertEquals('Taco', $result['name']);
        $this->assertEquals(32, $result['age']);

        $this->drop_table('users');
    }

    public function test_quote_string()
    {
        $this->assertSame("Hello Sam''s", $this->adapter->quote_string("Hello Sam's"));
    }

    /**
     * test multiple queries
     */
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
     * test multiple queries with error in second query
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
        $this->expectExceptionMessage("I dont know what column type of 'geometry' maps to for Postgres.");

        $this->adapter->type_to_sql('geometry');
    }

    public function test_money_column()
    {
        $table = $this->adapter->create_table('users');
        $table->column('name', 'string', array('limit' => 20));
        $table->finish();

        $this->adapter->add_column('users', 'balance', 'money');

        $column = $this->adapter->column_info('users', 'balance');
        $this->assertSame('money', $column['type']);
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

        @new Ruckusing_Adapter_PgSQL_Base(array_merge($config['db']['pg_test'], array('port' => 1)), $this->adapter->logger);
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

        $this->assertSame($config['db']['pg_test']['database'], $this->adapter->get_database_name());
        $this->assertSame("'1.5'", $this->adapter->quote(1.5));
        $this->assertSame("'5'", $this->adapter->quote(5));
        $this->assertSame("'text'", $this->adapter->quote('text'));
        $this->assertSame('Ruckusing_Adapter_PgSQL_Base, version 1.0', (string) $this->adapter);
    }

    public function test_a_table_without_a_serial_key_has_no_primary_key_sequence()
    {
        $table = $this->adapter->create_table('users', array('id' => false));
        $table->column('name', 'string');
        $table->finish();

        $this->assertSame(array(), $this->adapter->pk_and_sequence_for('users'));
    }

    public function test_create_database_with_options_inside_a_transaction()
    {
        $config = ruckusing_test_config();
        $this->adapter->start_transaction();

        $created = $this->adapter->create_database('test_db', array(
            'owner' => $config['db']['pg_test']['user'],
            'template' => 'template0',
            'tablespace' => 'pg_default',
            'connection_limit' => 5,
        ));
        $this->adapter->commit_transaction();

        $this->assertTrue($created);
        $this->assertTrue($this->adapter->database_exists('test_db'));
    }

    public function test_change_column_to_not_null_fills_existing_nulls_with_the_default()
    {
        $this->create_users_table();
        $this->adapter->query('INSERT INTO users (name) VALUES (NULL)');

        $this->adapter->change_column('users', 'name', 'string', array('null' => false, 'default' => 'unknown'));

        $this->assertSame(array('name' => 'unknown'), $this->adapter->select_one('SELECT name FROM users'));
        $this->assertFalse($this->adapter->column_info('users', 'name')['null']);

        $this->adapter->change_column('users', 'name', 'string', array('null' => true));

        $this->assertTrue($this->adapter->column_info('users', 'name')['null']);
    }

    public function test_other_statements()
    {
        $this->create_users_table();
        $this->adapter->query("INSERT INTO users (name) VALUES ('Taco')");

        $this->assertTrue($this->adapter->query("UPDATE users SET name = 'Burrito'"));
        $this->assertSame(array(array('standard_conforming_strings' => 'on')), $this->adapter->query('SHOW standard_conforming_strings'));
        $this->assertTrue($this->adapter->query('SET client_min_messages TO notice'));
        $this->assertTrue($this->adapter->query('LISTEN ruckusing_test'));
    }

    public function test_connecting_without_connection_information()
    {
        $this->expectException(Ruckusing_Exception::class);
        $this->expectExceptionCode(Ruckusing_Exception::INVALID_CONFIG);
        $this->expectExceptionMessage('Could not extract DB connection information from:');

        new Ruckusing_Adapter_PgSQL_Base(null, $this->adapter->logger);
    }
}
