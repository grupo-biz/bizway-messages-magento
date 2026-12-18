<?php

declare(strict_types=1);

namespace Bizway\Messages\Cron;

use Bizway\Messages\Model\Sender;

class Send
{
    public function __construct(private readonly Sender $work)
    {
    }

    public function execute(): void
    {
        $this->work->run();
    }
}
