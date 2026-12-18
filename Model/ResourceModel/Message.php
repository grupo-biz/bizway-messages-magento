<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\ResourceModel;

use Bizway\Messages\Model\State;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DataObject\IdentityGeneratorInterface;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\Model\ResourceModel\Db\Context;

/**
 * The queue, which is also the history the store sees.
 */
class Message extends AbstractDb
{
    public function __construct(
        Context $context,
        private readonly IdentityGeneratorInterface $ids,
        ?string $connectionName = 'sales'
    ) {
        parent::__construct($context, $connectionName);
    }

    /**
     * @inheritdoc
     */
    protected function _construct()
    {
        $this->_init('bizway_messages_message', 'message_id');
    }

    /** Adds a message, unless this order already had one for the status. */
    public function add(int $orderId, ?string $incrementId, int $storeId, string $status, string $state, ?string $reason): void
    {
        $this->getConnection()->insertArray(
            $this->getMainTable(),
            ['order_id', 'order_increment_id', 'store_id', 'order_status', 'state', 'reason', 'idempotency_key'],
            [[$orderId, $incrementId, $storeId, $status, $state, $reason, $this->ids->generateId()]],
            AdapterInterface::INSERT_IGNORE
        );
    }

    public function change(int $messageId, array $values): void
    {
        $this->getConnection()->update($this->getMainTable(), $values, ['message_id = ?' => $messageId]);
    }

    /** @return array[] */
    public function due(int $limit): array
    {
        $select = $this->getConnection()->select()->from($this->getMainTable())
            ->where('state = ?', State::WAITING)
            ->where('next_attempt_at <= ?', $this->time())
            ->order(['next_attempt_at', 'message_id'])
            ->limit($limit);
        return $this->getConnection()->fetchAll($select);
    }

    /** @return array[] Waiting since before that many seconds ago */
    public function overdue(int $seconds, int $limit): array
    {
        $select = $this->getConnection()->select()->from($this->getMainTable())
            ->where('state = ?', State::WAITING)
            ->where('queued_at <= ?', $this->time(-$seconds))
            ->limit($limit);
        return $this->getConnection()->fetchAll($select);
    }

    /** @return array[] Accepted in the last seconds and not yet read or failed */
    public function onTheirWay(int $seconds): array
    {
        $select = $this->getConnection()->select()->from($this->getMainTable())
            ->where('state IN (?)', [State::ACCEPTED, State::SENT, State::DELIVERED])
            ->where('sent_at > ?', $this->time(-$seconds))
            ->where('api_message_id IS NOT NULL')
            ->order('message_id');
        return $this->getConnection()->fetchAll($select);
    }

    /**
     * Puts failed and given up messages back in the queue.
     *
     * A refused one is a new request. One that only got no answer keeps its key, so it cannot arrive twice.
     *
     * @param int[] $messageIds
     * @return int
     */
    public function sendAgain(array $messageIds): int
    {
        $db = $this->getConnection();
        $rows = $messageIds ? $db->fetchAll(
            $db->select()->from($this->getMainTable(), ['message_id', 'state'])
                ->where('message_id IN (?)', $messageIds)
                ->where('state IN (?)', [State::FAILED, State::EXPIRED])
        ) : [];
        foreach ($rows as $row) {
            $this->change((int)$row['message_id'], [
                'state' => State::WAITING,
                'reason' => null,
                'attempts' => 0,
                'queued_at' => $this->time(),
                'next_attempt_at' => $this->time(),
            ] + ($row['state'] === State::FAILED
                ? ['request' => null, 'api_message_id' => null, 'sent_at' => null, 'idempotency_key' => $this->ids->generateId()]
                : []));
        }
        return count($rows);
    }

    /** Deletes old messages, and the consent of carts that never became an order. */
    public function clean(int $days): void
    {
        $db = $this->getConnection();
        $db->delete($this->getMainTable(), ['queued_at < ?' => $this->time(-$days * 86400)]);
        $db->delete($this->getTable('bizway_messages_consent'), [
            'agreed_at < ?' => $this->time(-$days * 86400),
            'NOT EXISTS (?)' => $db->select()->from(['o' => $this->getTable('sales_order')], ['entity_id'])
                ->where('o.quote_id = ' . $this->getTable('bizway_messages_consent') . '.quote_id'),
        ]);
    }

    public function time(int $offset = 0): string
    {
        return gmdate('Y-m-d H:i:s', time() + $offset);
    }
}
