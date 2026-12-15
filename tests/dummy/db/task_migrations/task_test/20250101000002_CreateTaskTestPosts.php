<?php

class CreateTaskTestPosts extends Ruckusing_Migration_Base
{
    public function up()
    {
        $table = $this->create_table('task_test_posts');
        $table->column('name', 'string');
        $table->finish();
    }

    public function down()
    {
        $this->drop_table('task_test_posts');
    }
}
