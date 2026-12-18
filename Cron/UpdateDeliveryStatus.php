<?php

declare(strict_types=1);

namespace Bizway\Messages\Cron;

use Bizway\Messages\Model\DeliveryStatus;

class UpdateDeliveryStatus
{
    public function __construct(private readonly DeliveryStatus $work)
    {
    }

    public function execute(): void
    {
        $this->work->update();
    }
}
