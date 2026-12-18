<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Bizway\Messages\Model\Api\Client;
use Bizway\Messages\Model\ResourceModel\Message;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Asks what happened to the messages of the last day.
 */
class DeliveryStatus
{
    private const FOLLOW_FOR = 86400;
    private const PER_REQUEST = 100;
    private const STATES = [State::SENT, State::DELIVERED, State::READ, State::FAILED];

    public function __construct(
        private readonly Message $messages,
        private readonly Config $config,
        private readonly Client $api,
        private readonly Reason $reasons,
        private readonly OrderNote $notes,
        private readonly OrderRepositoryInterface $orders,
        private readonly LoggerInterface $logger
    ) {
    }

    public function update(): void
    {
        if ($this->config->isCopy()) {
            return;
        }
        $byKey = [];
        foreach ($this->messages->onTheirWay(self::FOLLOW_FOR) as $row) {
            $byKey[$this->config->apiKey((int)$row['store_id'])][$row['api_message_id']] = $row;
        }
        unset($byKey['']);
        foreach ($byKey as $apiKey => $rows) {
            foreach (array_chunk($rows, self::PER_REQUEST, true) as $chunk) {
                $answer = $this->api->messages((string)$apiKey, array_map('strval', array_keys($chunk)));
                if (!$answer->isOk()) {
                    break;
                }
                foreach ($answer->body as $message) {
                    $this->apply($chunk[$message['id'] ?? ''] ?? null, $message);
                }
            }
        }
    }

    private function apply(?array $row, array $message): void
    {
        $state = $message['status'] ?? '';
        if ($row === null || $state === $row['state'] || !in_array($state, self::STATES, true)) {
            return;
        }
        $reason = $state === State::FAILED ? substr((string)($message['errorCode'] ?? 'SEND_REJECTED'), 0, 64) : null;
        $this->messages->change((int)$row['message_id'], ['state' => $state, 'reason' => $reason]);
        if ($reason !== null) {
            try {
                $this->notes->add($this->orders->get((int)$row['order_id']), fn() => __('WhatsApp message not delivered. %1', $this->reasons->text($reason)));
            } catch (\Throwable $e) {
                $this->logger->warning('Note of message ' . $row['message_id'] . ': ' . $e->getMessage());
            }
        }
    }
}
