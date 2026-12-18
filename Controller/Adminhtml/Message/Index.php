<?php

declare(strict_types=1);

namespace Bizway\Messages\Controller\Adminhtml\Message;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\ResultFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Bizway_Messages::messages';

    /**
     * @inheritdoc
     */
    public function execute()
    {
        $page = $this->resultFactory->create(ResultFactory::TYPE_PAGE);
        $page->setActiveMenu('Bizway_Messages::messages');
        $page->getConfig()->getTitle()->prepend(__('WhatsApp Messages'));
        return $page;
    }
}
