<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Api;

use Bizway\Messages\Model\Config;
use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\GuzzleException;

/**
 * The few calls this module makes. Never throws: a missing answer is a Response with status 0.
 */
class Client
{
    private const USER_AGENT = 'BizwayMessages-Magento';

    public function __construct(
        private readonly ClientFactory $clients,
        private readonly Config $config
    ) {
    }

    public function send(string $apiKey, string $type, array $body, string $idempotencyKey): Response
    {
        return $this->request($apiKey, 'POST', '/v1/messages/' . $type, [
            'json' => $body,
            'headers' => ['Idempotency-Key' => $idempotencyKey],
        ]);
    }

    /** @param string[] $ids At most 100 */
    public function messages(string $apiKey, array $ids): Response
    {
        return $this->request($apiKey, 'GET', '/v1/messages', ['query' => ['ids' => implode(',', $ids)]]);
    }

    public function numbers(string $apiKey): Response
    {
        return $this->request($apiKey, 'GET', '/v1/sessions');
    }

    public function templates(string $apiKey, string $numberId): Response
    {
        return $this->request($apiKey, 'GET', '/v1/sessions/' . rawurlencode($numberId) . '/templates');
    }

    private function request(string $apiKey, string $method, string $path, array $options = []): Response
    {
        $options['headers'] = ($options['headers'] ?? [])
            + ['Authorization' => 'Bearer ' . $apiKey, 'Accept' => 'application/json', 'User-Agent' => self::USER_AGENT];
        try {
            $answer = $this->clients->create()->request($method, $this->config->apiUrl() . $path, $options + [
                'http_errors' => false,
                'allow_redirects' => false,
                'connect_timeout' => 5,
                'timeout' => 15,
            ]);
        } catch (GuzzleException) {
            return new Response(0);
        }
        $body = json_decode((string)$answer->getBody(), true);
        $retryAfter = $answer->getHeaderLine('Retry-After');
        // A page instead of JSON comes from something in between, not from the API.
        return is_array($body)
            ? new Response($answer->getStatusCode(), $body, ctype_digit($retryAfter) ? (int)$retryAfter : null)
            : new Response(0);
    }
}
