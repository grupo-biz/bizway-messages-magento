<?php

declare(strict_types=1);

namespace Bizway\Messages\Block\Adminhtml\Config;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Filled in the browser, so a slow API never holds the settings page.
 */
class Number extends Field
{
    /**
     * @inheritdoc
     */
    protected function _getElementHtml(AbstractElement $element)
    {
        return sprintf(
            '<input type="hidden" id="%s" name="%s" value="%s"/><div id="bizway-messages-number"></div>',
            $this->escapeHtmlAttr($element->getHtmlId()),
            $this->escapeHtmlAttr($element->getName()),
            $this->escapeHtmlAttr((string)$element->getValue())
        );
    }
}
