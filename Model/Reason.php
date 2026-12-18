<?php

declare(strict_types=1);

namespace Bizway\Messages\Model;

use Magento\Framework\Phrase;

/**
 * Why a message was not sent, in words the store can act on.
 */
class Reason
{
    public const NO_CONSENT = 'NO_CONSENT';
    public const NO_PHONE = 'INVALID_PHONE';
    public const NOT_CONFIGURED = 'NOT_CONFIGURED';
    public const NO_ANSWER = 'NO_ANSWER';
    public const INTERNAL = 'MODULE_ERROR';

    public function text(string $code): Phrase
    {
        return match ($code) {
            self::NO_CONSENT => __('The customer did not agree to WhatsApp messages in the checkout.'),
            self::NO_PHONE => __('The phone in the address is not valid. Check the area code and country.'),
            self::NOT_CONFIGURED => __('There is no message for this status any more. Check Stores > Configuration > Bizway Mensagens.'),
            self::NO_ANSWER => __('Bizway Mensagens did not answer.'),
            self::INTERNAL => __('Unexpected error. See var/log/bizway_messages.log.'),
            'UNAUTHORIZED', 'API_KEY_INVALID', 'API_KEY_EXPIRED' => __('The API key no longer works. Create another one in Bizway Mensagens and save it in the settings.'),
            'API_KEY_PERMISSION_MISSING' => __('The API key may not send messages. Give it the permission to send in Bizway Mensagens.'),
            'API_KEY_IP_NOT_ALLOWED' => __('The API key does not accept the address of this server. Add it to the list of the key in Bizway Mensagens.'),
            'ACCOUNT_BLOCKED', 'ACCOUNT_SUSPENDED' => __('The Bizway Mensagens account is suspended. Contact their support.'),
            'PLAN_MESSAGE_LIMIT_REACHED' => __('The automatic messages of this month are used up in Bizway Mensagens.'),
            'NUMBER_DAILY_LIMIT_REACHED' => __('The number sent all it safely can today.'),
            'SESSION_NOT_FOUND' => __('The chosen number no longer exists in Bizway Mensagens. Choose another one in the settings.'),
            'SESSION_NOT_CONNECTED', 'SESSION_DISCONNECTED' => __('The number is not connected. Connect it again in Bizway Mensagens.'),
            'SESSION_SUSPENDED' => __('The number is suspended. Contact the support of Bizway Mensagens.'),
            'MESSAGE_EXPIRED' => __('The number was offline for too long.'),
            'SEND_UNCERTAIN' => __('No clear answer from WhatsApp: the message may have arrived. Check with the customer before sending again.'),
            'SEND_REJECTED' => __('WhatsApp refused the message.'),
            'RECIPIENT_UNREACHABLE' => __('This phone may not have WhatsApp.'),
            'META_PAYMENT_ISSUE' => __('Meta has a problem with the payment method of your account. Fix it in WhatsApp Manager.'),
            'META_AUTH_FAILED' => __('Meta refused the access token of the number. Replace it in Bizway Mensagens.'),
            'META_NOT_DELIVERED' => __('Meta did not deliver the message. The template may be paused or changed.'),
            default => __('Refused by Bizway Mensagens (%1).', $code),
        };
    }
}
