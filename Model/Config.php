<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;

class Config
{
    public const PATH_API_KEY = 'bizway_messages/connection/api_key';
    public const PATH_SITE = 'bizway_messages/connection/site';
    public const PATH_STORE_ADDRESS = 'web/unsecure/base_url';
    public const CONSENT_CHECKOUT = 'checkout';
    public const CONSENT_ELSEWHERE = 'elsewhere';

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly EncryptorInterface $encryptor,
        private readonly Json $json,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function isEnabled(int $storeId): bool
    {
        return $this->value('connection/enabled', $storeId) === '1' && $this->number($storeId) !== null;
    }

    public function apiKey(?int $storeId): string
    {
        return $this->key($this->value('connection/api_key', $storeId));
    }

    /** The key in effect on a settings page, where the scope can also be a website. */
    public function apiKeyInScope(string $scope, ?string $code): string
    {
        return $this->key((string)$this->scopeConfig->getValue(self::PATH_API_KEY, $scope, $code));
    }

    public function apiUrl(): string
    {
        return rtrim((string)$this->scopeConfig->getValue('bizway_messages/connection/api_url'), '/');
    }

    /**
     * The chosen number. `official` decides between templates and plain texts.
     *
     * @param int $storeId
     * @return array{id: string, official: bool}|null
     */
    public function number(int $storeId): ?array
    {
        $number = $this->decode($this->value('connection/number', $storeId));
        return empty($number['id']) ? null : ['id' => (string)$number['id'], 'official' => !empty($number['official'])];
    }

    /**
     * What to send when an order reaches this status, or null when the store chose nothing for it.
     *
     * @param int $storeId
     * @param string $status
     * @return array{status: string, template?: array{name: string, language: string, values: string[]}, text?: string}|null
     */
    public function messageFor(int $storeId, string $status): ?array
    {
        foreach ($this->decode($this->value('messages/by_status', $storeId)) as $message) {
            if (($message['status'] ?? null) === $status) {
                return $message;
            }
        }
        return null;
    }

    public function phoneField(int $storeId): string
    {
        return $this->value('messages/phone_field', $storeId) === 'fax' ? 'fax' : 'telephone';
    }

    /** True when the checkout asks; false when the store says it already has the agreement. */
    public function asksConsent(int $storeId): bool
    {
        return $this->value('consent/mode', $storeId) !== self::CONSENT_ELSEWHERE;
    }

    public function consentWording(int $storeId): string
    {
        return (string)__('I want updates about this order from %1 on WhatsApp.', $this->storeName($storeId));
    }

    public function storeName(int $storeId): string
    {
        return trim((string)$this->scopeConfig->getValue('general/store_information/name', ScopeInterface::SCOPE_STORE, $storeId))
            ?: (string)$this->stores->getStore($storeId)->getFrontendName();
    }

    /**
     * Whether this store moved to another address since the key was typed, as a test copy of the real database does.
     */
    public function isCopy(): bool
    {
        $site = (string)$this->scopeConfig->getValue(self::PATH_SITE);
        return $site !== '' && $site !== $this->address();
    }

    public function address(): string
    {
        return (string)$this->scopeConfig->getValue(self::PATH_STORE_ADDRESS);
    }

    /**
     * Saved encrypted. A key set in app/etc/env.php or in an environment variable is plain.
     */
    private function key(string $value): string
    {
        $value = trim($value);
        return $value === '' || str_starts_with($value, 'wsk_') ? $value : trim($this->encryptor->decrypt($value));
    }

    private function value(string $path, ?int $storeId): string
    {
        return (string)$this->scopeConfig->getValue('bizway_messages/' . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    private function decode(string $value): array
    {
        try {
            $decoded = $value === '' ? [] : $this->json->unserialize($value);
        } catch (\InvalidArgumentException) {
            return [];
        }
        return is_array($decoded) ? $decoded : [];
    }
}
