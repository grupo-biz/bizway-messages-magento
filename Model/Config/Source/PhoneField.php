<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class PhoneField implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'telephone', 'label' => __('Phone Number')],
            ['value' => 'fax', 'label' => __('Fax')],
        ];
    }
}
