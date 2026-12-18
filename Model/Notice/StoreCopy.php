<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Notice;

use Bizway\Messages\Model\Config;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Notification\MessageInterface;
use Magento\Framework\UrlInterface;

/**
 * Tells why nothing is sent after the store's address changed.
 */
class StoreCopy implements MessageInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly UrlInterface $url,
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getIdentity()
    {
        return 'bizway_messages_store_copy';
    }

    /**
     * @inheritdoc
     */
    public function isDisplayed()
    {
        return $this->authorization->isAllowed('Bizway_Messages::config') && $this->config->isCopy();
    }

    /**
     * @inheritdoc
     */
    public function getText()
    {
        return __(
            'WhatsApp messages are stopped because the address of this store changed, as in a test copy. To send from here, <a href="%1">type the API key again</a>.',
            $this->url->getUrl('adminhtml/system_config/edit', ['section' => 'bizway_messages'])
        );
    }

    /**
     * @inheritdoc
     */
    public function getSeverity()
    {
        return self::SEVERITY_MAJOR;
    }
}
