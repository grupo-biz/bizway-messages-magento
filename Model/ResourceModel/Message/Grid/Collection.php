<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\ResourceModel\Message\Grid;

use Bizway\Messages\Model\ResourceModel\Message;
use Magento\Framework\Data\Collection\Db\FetchStrategyInterface as FetchStrategy;
use Magento\Framework\Data\Collection\EntityFactoryInterface as EntityFactory;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\View\Element\UiComponent\DataProvider\SearchResult;
use Psr\Log\LoggerInterface as Logger;

/**
 * The list in Sales > WhatsApp Messages. A class, not only configuration, so "Send again" can get a factory for it.
 */
class Collection extends SearchResult
{
    public function __construct(
        EntityFactory $entityFactory,
        Logger $logger,
        FetchStrategy $fetchStrategy,
        EventManager $eventManager,
        $mainTable = 'bizway_messages_message',
        $resourceModel = Message::class,
        $identifierName = 'message_id',
        $connectionName = 'sales'
    ) {
        parent::__construct($entityFactory, $logger, $fetchStrategy, $eventManager, $mainTable, $resourceModel, $identifierName, $connectionName);
    }
}
