<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Magento\Framework\App\Area;
use Magento\Framework\Phrase;
use Magento\Store\Model\App\Emulation;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Status\HistoryFactory;

/**
 * A private note in the order's history. Saved on its own, so the order itself is not saved again.
 */
class OrderNote
{
    public function __construct(
        private readonly HistoryFactory $notes,
        private readonly OrderStatusHistoryRepositoryInterface $repository,
        private readonly Emulation $emulation
    ) {
    }

    /**
     * In the language of the order's store, since the jobs that write it run without one.
     *
     * @param Order $order
     * @param callable(Order): Phrase $text
     */
    public function add(Order $order, callable $text): void
    {
        $this->emulation->startEnvironmentEmulation((int)$order->getStoreId(), Area::AREA_FRONTEND, true);
        try {
            $comment = (string)$text($order);
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
        $note = $this->notes->create();
        $note->setParentId($order->getEntityId());
        $note->setEntityName('order');
        $note->setStatus($order->getStatus());
        $note->setComment($comment);
        $note->setIsCustomerNotified(0);
        $note->setIsVisibleOnFront(0);
        $this->repository->save($note);
    }
}
