<?php

namespace App\Exceptions;

use RuntimeException;
use Throwable;

class CatalogEditionExchangeException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $replacements
     */
    public function __construct(
        public readonly string $translationKey,
        public readonly array $replacements = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            trans($translationKey, $replacements, 'nl'),
            0,
            $previous
        );
    }

    public function localizedMessage(): string
    {
        return __(
            $this->translationKey,
            $this->replacements
        );
    }
}
