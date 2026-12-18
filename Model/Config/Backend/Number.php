<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Config\Backend;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * {"id": "s_…", "official": true, "label": "Sales (+55…)"}. The label is for the settings page when the API does not answer.
 */
class Number extends Value
{
    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $number = json_decode((string)$this->getValue(), true);
        if (empty($number['id'])) {
            $this->setValue('');
        } elseif (!is_string($number['id']) || !preg_match('/^[\w-]{1,64}$/', $number['id'])) {
            throw new LocalizedException(__('Choose a number from the list.'));
        } else {
            $this->setValue(json_encode([
                'id' => $number['id'],
                'official' => !empty($number['official']),
                'label' => mb_substr((string)($number['label'] ?? ''), 0, 120),
            ], JSON_UNESCAPED_UNICODE));
        }
        return parent::beforeSave();
    }
}
