<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Config\Backend;

use Bizway\Messages\Model\MessageBuilder;
use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

/**
 * Keeps only what we know. Both the template and the text stay, so changing the number loses nothing.
 */
class MessagesByStatus extends Value
{
    private const MAX_TEXT = 4096;

    /**
     * @inheritdoc
     */
    public function beforeSave()
    {
        $clean = [];
        foreach (json_decode((string)$this->getValue(), true) ?: [] as $message) {
            $status = is_array($message) ? (string)($message['status'] ?? '') : '';
            if ($status === '') {
                throw new LocalizedException(__('Choose an order status for each message.'));
            }
            if (isset($clean[$status])) {
                throw new LocalizedException(__('Each order status can have only one message.'));
            }
            $entry = ['status' => $status];
            $template = $message['template'] ?? null;
            if (is_array($template) && !empty($template['name']) && !empty($template['language'])) {
                $values = array_values((array)($template['values'] ?? []));
                if (array_diff($values, MessageBuilder::VALUES)) {
                    throw new LocalizedException(__('Choose a value for each variable of the template.'));
                }
                $entry['template'] = ['name' => (string)$template['name'], 'language' => (string)$template['language'], 'values' => $values];
            }
            $text = trim((string)($message['text'] ?? ''));
            if (mb_strlen($text) > self::MAX_TEXT) {
                throw new LocalizedException(__('A message can have at most %1 characters.', self::MAX_TEXT));
            }
            if ($text !== '') {
                $entry['text'] = $text;
            }
            if (count($entry) === 1) {
                throw new LocalizedException(__('Choose a template or write a text for each order status.'));
            }
            $clean[$status] = $entry;
        }
        $this->setValue($clean ? json_encode(array_values($clean), JSON_UNESCAPED_UNICODE) : '');
        return parent::beforeSave();
    }
}
