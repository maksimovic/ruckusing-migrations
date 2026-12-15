<?php

class FailTaskTest extends Ruckusing_Migration_Base
{
    public function up()
    {
        throw new Ruckusing_Exception('Synthetic migration failure', Ruckusing_Exception::QUERY_ERROR);
    }

    public function down()
    {
    }
}
