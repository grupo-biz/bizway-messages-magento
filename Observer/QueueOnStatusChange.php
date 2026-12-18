<?php

declare(strict_types=1);

namespace Bizway\Messages\Observer;

use Bizway\Messages\Model\Config;
use Bizway\Messages\Model\Consent;
use Bizway\Messages\Model\Reason;
use Bizway\Messages\Model\ResourceModel\Message;
use Bizway\Messages\Model\State;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Only writes one line. Nothing here may stop or slow down an order.
 */
class QueueOnStatusChange implements ObserverInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Consent $consent,
        private readonly Message $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        try {
            /** @var Order $order */
            $order = $observer->getEvent()->getData('order');
            $status = (string)$order->getStatus();
            $storeId = (int)$order->getStoreId();
            if ($status === '' || $status === $order->getOrigData('status')
                || !$this->config->isEnabled($storeId) || !$this->config->messageFor($storeId, $status)
            ) {
                return;
            }
            $agreed = !$this->config->asksConsent($storeId) || $this->consent->has((int)$order->getQuoteId());
            $this->messages->add(
                (int)$order->getEntityId(),
                $order->getIncrementId(),
                $storeId,
                $status,
                $agreed ? State::WAITING : State::SKIPPED,
                $agreed ? null : Reason::NO_CONSENT
            );
        } catch (\Throwable $e) {
            $this->logger->error('Order not queued: ' . $e->getMessage(), ['exception' => $e]);
        }
    }
}
