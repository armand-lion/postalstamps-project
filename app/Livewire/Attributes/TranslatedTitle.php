<?php

namespace App\Livewire\Attributes;

use Attribute;
use Livewire\Attributes\Title;

#[Attribute(Attribute::TARGET_CLASS)]
class TranslatedTitle extends Title
{
    public function __construct(string $translationKey)
    {
        parent::__construct(__($translationKey));
    }
}
