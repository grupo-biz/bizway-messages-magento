<?php
// The tests run on the clean store of dev/setup.sh, inside a transaction that is undone after each test.
require '/app/app/bootstrap.php';
if (is_file('/app/generated/metadata/global.php')) {
    // Compiled code ignores the test settings below, and the tests would fail without saying why.
    fwrite(STDERR, "The store has compiled code. Run bin/magento setup:upgrade first.\n");
    exit(1);
}
$bootstrap = \Magento\Framework\App\Bootstrap::create(BP, $_SERVER);
$objects = $bootstrap->getObjectManager();
\Magento\Framework\App\ObjectManager::setInstance($objects);
$objects->get(\Magento\Framework\App\State::class)->setAreaCode('adminhtml');
// Tests change settings in memory; everything else still comes from the database.
require_once __DIR__ . '/ScopeConfig.php';
$objects->configure(['preferences' => [
    \Magento\Framework\App\Config\ScopeConfigInterface::class => \Bizway\Messages\Dev\ScopeConfig::class,
    \Magento\Framework\App\Config\MutableScopeConfigInterface::class => \Bizway\Messages\Dev\ScopeConfig::class,
]]);
// As the application does on start: texts are translated and their %1 filled in.
\Magento\Framework\Phrase::setRenderer($objects->get(\Magento\Framework\Phrase\RendererInterface::class));
