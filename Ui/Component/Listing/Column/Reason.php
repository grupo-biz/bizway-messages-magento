<?php

declare(strict_types=1);

namespace Bizway\Messages\Ui\Component\Listing\Column;

use Bizway\Messages\Model\Reason as ReasonText;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Listing\Columns\Column;

class Reason extends Column
{
    public function __construct(
        ContextInterface $context,
        UiComponentFactory $uiComponentFactory,
        private readonly ReasonText $reasons,
        array $components = [],
        array $data = []
    ) {
        parent::__construct($context, $uiComponentFactory, $components, $data);
    }

    /**
     * @inheritdoc
     */
    public function prepareDataSource(array $dataSource)
    {
        foreach ($dataSource['data']['items'] ?? [] as $i => $item) {
            if (!empty($item['reason'])) {
                $dataSource['data']['items'][$i]['reason'] = (string)$this->reasons->text($item['reason']);
            }
        }
        return $dataSource;
    }
}
