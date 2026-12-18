<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Bizway\Messages\Model\Api\Client;
use Bizway\Messages\Model\Api\Response;
use Bizway\Messages\Model\ResourceModel\Message;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Sends what is in the queue.
 */
class Sender
{
    private const LOCK = 'bizway_messages_send';
    private const BATCH = 100;
    private const MAX_RUN = 50;
    private const GIVE_UP_AFTER = 86400;
    private const LONGEST_PAUSE = 3600;

    public function __construct(
        private readonly Message $messages,
        private readonly Config $config,
        private readonly Client $api,
        private readonly MessageBuilder $builder,
        private readonly PhoneNumber $phones,
        private readonly Reason $reasons,
        private readonly OrderNote $notes,
        private readonly OrderRepositoryInterface $orders,
        private readonly LockManagerInterface $lock,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    public function run(): void
    {
        if ($this->config->isCopy() || !$this->lock->lock(self::LOCK, 0)) {
            return;
        }
        try {
            $this->giveUpOld();
            $this->sendDue();
        } finally {
            $this->lock->unlock(self::LOCK);
        }
    }

    private function giveUpOld(): void
    {
        foreach ($this->messages->overdue(self::GIVE_UP_AFTER, self::BATCH) as $row) {
            $this->messages->change((int)$row['message_id'], ['state' => State::EXPIRED]);
            $this->note($row, fn() => __('WhatsApp message not sent after 24 hours. %1', $this->reasons->text($row['reason'] ?: Reason::NO_ANSWER)));
        }
    }

    private function sendDue(): void
    {
        $until = time() + self::MAX_RUN;
        $paused = [];
        foreach ($this->messages->due(self::BATCH) as $row) {
            $storeId = (int)$row['store_id'];
            if (time() >= $until) {
                return;
            }
            // A problem with the key or the connection is the same for every message: one try a minute is enough.
            $apiKey = $this->config->apiKey($storeId);
            if (isset($paused[$apiKey]) || !$this->config->isEnabled($storeId)) {
                continue;
            }
            try {
                if (!$this->send($row, $apiKey)) {
                    $paused[$apiKey] = true;
                }
            } catch (\Throwable $e) {
                $this->logger->error('Message ' . $row['message_id'] . ': ' . $e->getMessage(), ['exception' => $e]);
                $this->fail($row, Reason::INTERNAL);
            }
        }
    }

    /** Returns false when the next messages would meet the same problem. */
    private function send(array $row, string $apiKey): bool
    {
        // Built once: a repeat with the same key must be the same request.
        $request = $row['request'] ? $this->json->unserialize($row['request']) : $this->prepare($row);
        if ($request === null) {
            return true;
        }
        $answer = $this->api->send($apiKey, $request['type'], $request['body'], $row['idempotency_key']);
        if ($answer->isOk() && is_string($answer->body['id'] ?? null)) {
            $this->messages->change((int)$row['message_id'], [
                'state' => State::ACCEPTED,
                'reason' => null,
                'request' => null,
                'api_message_id' => $answer->body['id'],
                'attempts' => $row['attempts'] + 1,
                'sent_at' => $this->messages->time(),
            ]);
            $this->note($row, fn(Order $order) => __(
                'WhatsApp message sent for the status "%1".',
                $order->getConfig()->getStatusLabel($row['order_status']) ?: $row['order_status']
            ));
            return true;
        }
        if (!$this->isTemporary($answer)) {
            $this->fail($row, $answer->code() ?: 'HTTP_' . $answer->status);
            return true;
        }
        $pause = $answer->retryAfter ?? 60 * 2 ** min((int)$row['attempts'], 6);
        $this->messages->change((int)$row['message_id'], [
            'reason' => $answer->code() ?: Reason::NO_ANSWER,
            'attempts' => $row['attempts'] + 1,
            'next_attempt_at' => $this->messages->time(max(60, min($pause, self::LONGEST_PAUSE))),
        ]);
        return false;
    }

    private function prepare(array $row): ?array
    {
        $storeId = (int)$row['store_id'];
        /** @var Order $order */
        $order = $this->orders->get((int)$row['order_id']);
        $number = $this->config->number($storeId);
        $chosen = $this->config->messageFor($storeId, $row['order_status']);
        $message = $chosen ? $this->builder->build($order, $chosen, $number['official']) : null;
        if ($message === null) {
            $this->fail($row, Reason::NOT_CONFIGURED);
            return null;
        }
        $phone = $this->phone($order, $this->config->phoneField($storeId));
        if ($phone === null) {
            $this->fail($row, Reason::NO_PHONE);
            return null;
        }
        $request = ['type' => $message['type'], 'body' => ['sessionId' => $number['id'], 'to' => $phone] + $message['fields']];
        $this->messages->change((int)$row['message_id'], [
            'request' => $this->json->serialize($request),
            'phone' => $this->phones->mask($phone),
        ]);
        return $request;
    }

    private function phone(Order $order, string $field): ?string
    {
        foreach ([$order->getShippingAddress(), $order->getBillingAddress()] as $address) {
            foreach (array_unique([$field, 'telephone']) as $name) {
                $phone = $address ? $this->phones->normalize((string)$address->getData($name), (string)$address->getCountryId()) : null;
                if ($phone !== null) {
                    return $phone;
                }
            }
        }
        return null;
    }

    /** What the store or we can put right within the day: no answer, limits, and problems with the key, account or number. */
    private function isTemporary(Response $answer): bool
    {
        return match (true) {
            $answer->isOk(), $answer->status === 0, $answer->status >= 500 => true,
            $answer->code() === 'PLAN_MESSAGE_LIMIT_REACHED' => false,
            default => in_array($answer->status, [401, 403, 408, 409, 429], true),
        };
    }

    private function fail(array $row, string $reason): void
    {
        $this->messages->change((int)$row['message_id'], ['state' => State::FAILED, 'reason' => $reason, 'request' => null]);
        $this->note($row, fn() => __('WhatsApp message not sent. %1', $this->reasons->text($reason)));
    }

    /** The note is a courtesy: without it the message is still in the list. */
    private function note(array $row, callable $text): void
    {
        try {
            $this->notes->add($this->orders->get((int)$row['order_id']), $text);
        } catch (\Throwable $e) {
            $this->logger->warning('Note of message ' . $row['message_id'] . ': ' . $e->getMessage());
        }
    }
}
