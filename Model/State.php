<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Where a message is.
 */
class State implements OptionSourceInterface
{
    public const WAITING = 'waiting';
    public const ACCEPTED = 'accepted';
    public const SENT = 'sent';
    public const DELIVERED = 'delivered';
    public const READ = 'read';
    public const FAILED = 'failed';
    public const EXPIRED = 'expired';
    public const SKIPPED = 'skipped';

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::WAITING, 'label' => __('Waiting')],
            ['value' => self::ACCEPTED, 'label' => __('Being sent')],
            ['value' => self::SENT, 'label' => __('Sent')],
            ['value' => self::DELIVERED, 'label' => __('Delivered')],
            ['value' => self::READ, 'label' => __('Read')],
            ['value' => self::FAILED, 'label' => __('Failed')],
            ['value' => self::EXPIRED, 'label' => __('Given up')],
            ['value' => self::SKIPPED, 'label' => __('Not sent')],
        ];
    }
}
