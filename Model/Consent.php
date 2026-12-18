<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Bizway\Messages\Api\ConsentInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;

/**
 * Kept in our own table by cart, so the large quote and order tables stay as they are and every payment method works.
 */
class Consent implements ConsentInterface
{
    private const TABLE = 'bizway_messages_consent';

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedIdToId,
        private readonly CartRepositoryInterface $carts,
        private readonly Config $config
    ) {
    }

    /**
     * @inheritdoc
     */
    public function saveForGuest(string $cartId, bool $agreed): bool
    {
        $id = $this->maskedIdToId->execute($cartId);
        if ($this->carts->getActive($id)->getCustomerId()) {
            throw NoSuchEntityException::singleField('cartId', $cartId);
        }
        return $this->save($id, $agreed);
    }

    /**
     * @inheritdoc
     */
    public function saveForCustomer(int $cartId, bool $agreed): bool
    {
        return $this->save($cartId, $agreed);
    }

    /**
     * Whether the customer of this cart agreed.
     *
     * @param int $quoteId
     * @return bool
     */
    public function has(int $quoteId): bool
    {
        $db = $this->resource->getConnection('sales');
        return $quoteId > 0 && (bool)$db->fetchOne(
            $db->select()->from($this->resource->getTableName(self::TABLE, 'sales'), 'quote_id')->where('quote_id = ?', $quoteId)
        );
    }

    private function save(int $quoteId, bool $agreed): bool
    {
        $db = $this->resource->getConnection('sales');
        $table = $this->resource->getTableName(self::TABLE, 'sales');
        if (!$agreed) {
            $db->delete($table, ['quote_id = ?' => $quoteId]);
            return false;
        }
        $storeId = (int)$this->carts->getActive($quoteId)->getStoreId();
        $db->insertOnDuplicate($table, ['quote_id' => $quoteId, 'wording' => $this->config->consentWording($storeId)], ['wording']);
        return true;
    }
}
