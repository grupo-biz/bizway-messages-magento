<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

class ConsentMode implements OptionSourceInterface
{
    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => 'checkout', 'label' => __('Box in the checkout (recommended)')],
            ['value' => 'elsewhere', 'label' => __('They already agree elsewhere, for example in the terms of the store')],
        ];
    }
}
