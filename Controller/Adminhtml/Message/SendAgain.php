<?php

declare(strict_types=1);

namespace Bizway\Messages\Controller\Adminhtml\Message;

use Bizway\Messages\Model\ResourceModel\Message;
use Bizway\Messages\Model\ResourceModel\Message\Grid\CollectionFactory;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Ui\Component\MassAction\Filter;

class SendAgain extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Bizway_Messages::resend';

    public function __construct(
        Context $context,
        private readonly Filter $filter,
        private readonly CollectionFactory $collections,
        private readonly Message $messages
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $chosen = $this->filter->getCollection($this->collections->create());
        $count = $this->messages->sendAgain(array_map('intval', $chosen->getColumnValues('message_id')));
        if ($count === 1) {
            $this->messageManager->addSuccessMessage(__('The message is back in the queue. It goes out within a minute.'));
        } elseif ($count) {
            $this->messageManager->addSuccessMessage(__('%1 messages are back in the queue. They go out within a minute.', $count));
        } else {
            $this->messageManager->addWarningMessage(__('Only failed messages and those given up can be sent again.'));
        }
        return $this->resultFactory->create(ResultFactory::TYPE_REDIRECT)->setPath('*/*/');
    }
}
