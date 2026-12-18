<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Magento\Framework\App\Area;
use Magento\Sales\Model\Order;
use Magento\Store\Model\App\Emulation;

/**
 * Writes the message of an order in the store's language.
 */
class MessageBuilder
{
    /** The values a message can carry. The settings page offers the same ones. */
    public const VALUES = ['first_name', 'name', 'order', 'total', 'status', 'payment', 'carrier', 'tracking', 'store'];

    private const MAX_VALUE = 1024;

    public function __construct(
        private readonly Emulation $emulation,
        private readonly Config $config
    ) {
    }

    /**
     * The request for the API, without number and recipient.
     *
     * @param Order $order
     * @param array $message As Config::messageFor returns it
     * @param bool $official
     * @return array{type: string, fields: array}|null Null when this kind of number has no message for the status
     */
    public function build(Order $order, array $message, bool $official): ?array
    {
        if ($official ? empty($message['template']['name']) : trim((string)($message['text'] ?? '')) === '') {
            return null;
        }
        $values = $this->values($order, (string)$message['status']);
        if (!$official) {
            $placeholders = array_combine(array_map(static fn($key) => '{' . $key . '}', array_keys($values)), $values);
            return ['type' => 'text', 'fields' => ['text' => trim(strtr($message['text'], $placeholders))]];
        }
        $template = $message['template'];
        // Meta refuses a template with an empty value.
        $params = array_map(static fn($key) => ($values[$key] ?? '') === '' ? '-' : $values[$key], $template['values'] ?? []);
        return [
            'type' => 'template',
            'fields' => ['name' => $template['name'], 'languageCode' => $template['language']] + ($params ? ['bodyParams' => array_values($params)] : []),
        ];
    }

    private function values(Order $order, string $status): array
    {
        $storeId = (int)$order->getStoreId();
        $this->emulation->startEnvironmentEmulation($storeId, Area::AREA_FRONTEND, true);
        try {
            $address = $order->getBillingAddress() ?: $order->getShippingAddress();
            $firstName = (string)($order->getCustomerFirstname() ?: $address?->getFirstname());
            $track = $order->getTracksCollection()->setOrder('entity_id', 'DESC')->getFirstItem();
            $values = [
                'first_name' => $firstName,
                'name' => $firstName . ' ' . ($order->getCustomerLastname() ?: $address?->getLastname()),
                'order' => (string)$order->getIncrementId(),
                'total' => strip_tags((string)$order->formatPriceTxt($order->getGrandTotal())),
                'status' => (string)$order->getConfig()->getStatusFrontendLabel($status),
                'payment' => (string)($order->getPayment()?->getAdditionalInformation('method_title') ?: $order->getPayment()?->getMethod()),
                'carrier' => (string)$track->getTitle(),
                'tracking' => (string)$track->getTrackNumber(),
                'store' => $this->config->storeName($storeId),
            ];
        } finally {
            $this->emulation->stopEnvironmentEmulation();
        }
        // Names come from customers: one line each, or Meta refuses the message.
        return array_map(static fn($value) => mb_substr(trim((string)preg_replace('/\s+/u', ' ', $value)), 0, self::MAX_VALUE), $values);
    }
}
