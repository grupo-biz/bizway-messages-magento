<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Config\Backend;

use Bizway\Messages\Model\Config;
use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Exception\LocalizedException;

/**
 * Saving a key also records the store's address: typing the key is how a store says "send from here".
 */
class ApiKey extends Encrypted
{
    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $key = trim((string)$this->getValue());
        if ($key !== '' && !preg_match('/^\*+$/', $key) && !str_starts_with($key, 'wsk_')) {
            throw new LocalizedException(__('This is not a Bizway Mensagens API key. It starts with wsk_.'));
        }
        $this->setValue($key);
        parent::beforeSave();
        $this->setData('new_key', $this->_dataSaveAllowed && $key !== '');
    }

    /**
     * @inheritdoc
     */
    public function afterSave()
    {
        if ($this->getData('new_key')) {
            $this->getResource()->getConnection()->insertOnDuplicate(
                $this->getResource()->getMainTable(),
                [
                    'scope' => ScopeConfigInterface::SCOPE_TYPE_DEFAULT,
                    'scope_id' => 0,
                    'path' => Config::PATH_SITE,
                    'value' => (string)$this->_config->getValue(Config::PATH_STORE_ADDRESS),
                ],
                ['value']
            );
        }
        return parent::afterSave();
    }
}
