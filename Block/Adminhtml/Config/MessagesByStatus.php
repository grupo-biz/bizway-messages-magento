<?php

declare(strict_types=1);

namespace Bizway\Messages\Block\Adminhtml\Config;

use Bizway\Messages\Model\MessageBuilder;
use Magento\Backend\Block\Template\Context;
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Serialize\Serializer\JsonHexTag;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory;

class MessagesByStatus extends Field
{
    /**
     * @var string
     */
    protected $_template = 'Bizway_Messages::config/messages.phtml';

    private ?AbstractElement $element = null;

    public function __construct(
        Context $context,
        private readonly CollectionFactory $statuses,
        private readonly JsonHexTag $json,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        $this->element = $element;
        return $this->_toHtml();
    }

    public function getElement(): AbstractElement
    {
        return $this->element;
    }

    public function getScriptConfig(): string
    {
        $labels = [
            'first_name' => __('First name'),
            'name' => __('Full name'),
            'order' => __('Order number'),
            'total' => __('Order total'),
            'status' => __('Order status'),
            'payment' => __('Payment method'),
            'carrier' => __('Carrier'),
            'tracking' => __('Tracking number'),
            'store' => __('Store name'),
        ];
        return $this->json->serialize([
            'url' => $this->getUrl('bizway_messages/settings/options', [
                'website' => $this->getRequest()->getParam('website'),
                'store' => $this->getRequest()->getParam('store'),
            ]),
            'field' => $this->element->getHtmlId(),
            'statuses' => $this->statuses->create()->orderByLabel()->toOptionArray(),
            'values' => array_map(static fn($key) => ['value' => $key, 'label' => (string)$labels[$key]], MessageBuilder::VALUES),
        ]);
    }
}
