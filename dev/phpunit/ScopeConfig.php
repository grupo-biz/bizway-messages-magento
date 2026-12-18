<?php
declare(strict_types=1);

namespace Bizway\Messages\Dev;

use Magento\Framework\App\MutableScopeConfig;
use Magento\Framework\App\ScopeInterface;

/**
 * Settings the tests can change. Magento's own class fails when given a store object instead of its code,
 * which store emulation does.
 */
class ScopeConfig extends MutableScopeConfig
{
    public function getValue($path = null, $scope = 'default', $scopeCode = null)
    {
        return parent::getValue($path, $scope, $scopeCode instanceof ScopeInterface ? $scopeCode->getCode() : $scopeCode);
    }
}
