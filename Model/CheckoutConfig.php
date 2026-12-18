<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Checkout\Model\Session;

/**
 * What the box in the checkout needs.
 */
class CheckoutConfig implements ConfigProviderInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly Consent $consent,
        private readonly Session $session
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getConfig(): array
    {
        $quote = $this->session->getQuote();
        $storeId = (int)$quote->getStoreId();
        if (!$this->config->isEnabled($storeId) || !$this->config->asksConsent($storeId)) {
            return [];
        }
        return ['bizwayMessages' => [
            'wording' => $this->config->consentWording($storeId),
            'agreed' => $this->consent->has((int)$quote->getId()),
        ]];
    }
}
