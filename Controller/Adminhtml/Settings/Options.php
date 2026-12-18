<?php

declare(strict_types=1);

namespace Bizway\Messages\Controller\Adminhtml\Settings;

use Bizway\Messages\Model\Api\Client;
use Bizway\Messages\Model\Api\Response;
use Bizway\Messages\Model\Config;
use Bizway\Messages\Model\Reason;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\ResultFactory;
use Magento\Store\Model\ScopeInterface;

/**
 * The numbers of the account, and the templates of one of them, for the settings page.
 */
class Options extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Bizway_Messages::config';

    public function __construct(
        Context $context,
        private readonly Client $api,
        private readonly Config $config,
        private readonly Reason $reasons
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute()
    {
        /** @var Json $result */
        $result = $this->resultFactory->create(ResultFactory::TYPE_JSON);
        $apiKey = $this->apiKey();
        if ($apiKey === '') {
            return $result->setData(['error' => (string)__('Type the API key first.')]);
        }
        $number = (string)$this->getRequest()->getParam('number');
        return $result->setData($number === '' ? $this->numbers($apiKey) : $this->templates($apiKey, $number));
    }

    /** The key being typed, or the saved one when the field was not touched. */
    private function apiKey(): string
    {
        $typed = trim((string)$this->getRequest()->getParam('api_key'));
        if ($typed !== '' && !preg_match('/^\*+$/', $typed)) {
            return $typed;
        }
        $store = $this->getRequest()->getParam('store');
        $website = $this->getRequest()->getParam('website');
        return match (true) {
            (bool)$store => $this->config->apiKeyInScope(ScopeInterface::SCOPE_STORE, (string)$store),
            (bool)$website => $this->config->apiKeyInScope(ScopeInterface::SCOPE_WEBSITE, (string)$website),
            default => $this->config->apiKeyInScope(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, null),
        };
    }

    private function numbers(string $apiKey): array
    {
        $answer = $this->api->numbers($apiKey);
        if (!$answer->isOk()) {
            return $this->error($answer);
        }
        $numbers = [];
        foreach ($answer->body as $session) {
            if (is_array($session) && isset($session['id'])) {
                $phone = empty($session['phone']) ? '' : ' (+' . $session['phone'] . ')';
                $numbers[] = [
                    'id' => $session['id'],
                    'official' => ($session['provider'] ?? '') === 'META',
                    'label' => ($session['displayName'] ?? $session['id']) . $phone,
                    'connected' => ($session['status'] ?? '') === 'connected',
                ];
            }
        }
        return ['numbers' => $numbers];
    }

    private function templates(string $apiKey, string $number): array
    {
        $answer = $this->api->templates($apiKey, $number);
        if (!$answer->isOk()) {
            return $this->error($answer);
        }
        $usable = array_filter($answer->body['templates'] ?? [], static fn($template) => !empty($template['sendable']));
        return ['templates' => array_values(array_map(static fn($template) => [
            'name' => $template['name'],
            'language' => $template['language'],
            'body' => $template['body'],
            'variables' => (int)$template['variables'],
        ], $usable))];
    }

    private function error(Response $answer): array
    {
        return ['error' => (string)$this->reasons->text($answer->code() ?: Reason::NO_ANSWER)];
    }
}
