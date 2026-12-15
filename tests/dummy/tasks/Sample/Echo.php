<?php

class Task_Sample_Echo extends Ruckusing_Task_Base implements Ruckusing_Task_Interface
{
    public function execute($args)
    {
        return 'Sample echo: ' . json_encode($args);
    }

    public function help()
    {
        return 'Task: sample:echo';
    }
}
