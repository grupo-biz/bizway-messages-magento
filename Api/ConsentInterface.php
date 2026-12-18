<?php

declare(strict_types=1);

namespace Bizway\Messages\Api;

/**
 * Whether the customer agreed, in the checkout, to get WhatsApp messages about this order.
 *
 * Other checkouts (Hyvä Checkout, apps) call this too.
 *
 * @api
 */
interface ConsentInterface
{
    /**
     * Save the answer of a guest.
     *
     * @param string $cartId Masked cart ID
     * @param bool $agreed
     * @return bool
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function saveForGuest(string $cartId, bool $agreed): bool;

    /**
     * Save the answer of a signed-in customer.
     *
     * @param int $cartId
     * @param bool $agreed
     * @return bool
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    public function saveForCustomer(int $cartId, bool $agreed): bool;
}
