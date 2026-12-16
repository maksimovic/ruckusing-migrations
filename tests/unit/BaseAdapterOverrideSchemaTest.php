<?php

/**
 * Sometimes we need to have parallel migrations: many schema versions tables
 * and own tables (with prefixes).
 *
 * By default we use single-way mode using RUCKUSING_TS_SCHEMA_TBL_NAME constant.
 * When we want to override this and has many parallel migrations,
 * we use DSN's schema_version_table_name param, that will override constant.
 *
 *
 * @category Ruckusing_Tests
 * @package  Ruckusing_Migrations
 * @author   (c) Alexander Ustimenko < a % ustimen . co >
*/
class BaseAdapterOverrideSchemaTest extends PHPUnit\Framework\TestCase
{

    private $config;

    protected function setUp(): void
    {
        $this->config = ruckusing_test_config();

        if (!is_array($this->config) || !(array_key_exists('db', $this->config) && array_key_exists('mysql_test', $this->config['db']))) {
            $this->markTestSkipped('Set RUCKUSING_TEST_MYSQL_HOST to run the MySQL tests');
        }

        $this->config['db']['mysql_test']['directory'] = 'multi_schema_test_dir';
        $this->drop_prefixed_tables();
    }

    protected function tearDown(): void
    {
        if (isset($this->config['db']['mysql_test'])) {
            $this->drop_prefixed_tables();
        }
    }

    /**
     * @dataProvider prefixProvider
     * @param string $prefix
     */
    public function testOverrideVersionsTableByPrefix($prefix)
    {
        $this->config['db']['mysql_test']['prefix'] = $prefix;
        $this->config['db']['mysql_test']['schema_version_table_name'] = $prefix . 'schema_migrations';

        $runner  = ruckusing_test_runner($this->config, array(__FILE__, 'ENV=mysql_test', 'db:migrate'));
        $output  = $runner->execute();
        /* @var $adapter Ruckusing_Adapter_MySQL_Base */
        $adapter = $runner->get_adapter();

        $this->assertStringContainsString('Creating schema version table: ' . $prefix . 'schema_migrations', $output);
        $this->assertStringContainsString('CreatePrefixedTable', $output);

        $this->assertTrue($adapter->table_exists($prefix . 'schema_migrations', true));
        $this->assertTrue($adapter->table_exists($prefix . 'some_table', true));

        return $prefix;
    }

    /**
     * @dataProvider prefixProvider
     * @param string $prefix
     */
    public function testRevertPrefixedTables($prefix)
    {
        $this->config['db']['mysql_test']['prefix'] = $prefix;
        $this->config['db']['mysql_test']['schema_version_table_name'] = $prefix . 'schema_migrations';
        ruckusing_test_runner($this->config, array(__FILE__, 'ENV=mysql_test', 'db:migrate'))->execute();

        $runner  = ruckusing_test_runner($this->config, array(__FILE__, 'ENV=mysql_test', 'db:migrate', 'VERSION=0'));
        $output  = $runner->execute();
        /* @var $adapter Ruckusing_Adapter_MySQL_Base */
        $adapter = $runner->get_adapter();
        $runner->logger = null;
        $runner->initialize_logger();
        $adapter->logger = $runner->logger;
        $adapter->drop_table($adapter->get_schema_version_table_name());

        $this->assertFalse($adapter->table_exists($prefix . 'schema_migrations', true));
        $this->assertFalse($adapter->table_exists($prefix . 'some_table', true));
    }

    public function prefixProvider()
    {
        return array(
            array('prefix1_'),
            array('prefix2_'),
        );
    }

    private function drop_prefixed_tables()
    {
        $adapter = new Ruckusing_Adapter_MySQL_Base($this->config['db']['mysql_test'], Ruckusing_Util_Logger::instance(RUCKUSING_BASE . '/tests/logs/test.log'));
        foreach ($this->prefixProvider() as $row) {
            foreach (array('some_table', 'schema_migrations') as $table) {
                if ($adapter->has_table($row[0] . $table, true)) {
                    $adapter->drop_table($row[0] . $table);
                }
            }
        }
    }
}
