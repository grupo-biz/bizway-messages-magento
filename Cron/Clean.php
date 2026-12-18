<?php

declare(strict_types=1);

namespace Bizway\Messages\Cron;

use Bizway\Messages\Model\ResourceModel\Message;

class Clean
{
    private const KEEP_DAYS = 90;

    public function __construct(private readonly Message $messages)
    {
    }

    public function execute(): void
    {
        $this->messages->clean(self::KEEP_DAYS);
    }
}
