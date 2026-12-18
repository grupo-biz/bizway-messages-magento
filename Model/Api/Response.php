<?php

declare(strict_types=1);

namespace Bizway\Messages\Model\Api;

/**
 * An answer of the API. Status 0: there was none.
 */
class Response
{
    public function __construct(
        public readonly int $status,
        public readonly array $body = [],
        public readonly ?int $retryAfter = null
    ) {
    }

    public function isOk(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function code(): string
    {
        return is_string($this->body['code'] ?? null) ? substr($this->body['code'], 0, 64) : '';
    }
}
