<?php

namespace App\Support;

use RuntimeException;

/**
 * Sebab satu kod tidak boleh digunakan. Mesejnya ialah kunci promo.error.* dalam lang/*.json.
 */
class PromoError extends RuntimeException
{
    /**
     * @param  array<string, string>  $values
     */
    public function __construct(string $reason, private readonly array $values = [])
    {
        parent::__construct($reason);
    }

    public function text(): string
    {
        return __('promo.error.'.$this->getMessage(), $this->values);
    }
}
