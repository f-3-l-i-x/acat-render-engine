<?php

namespace ACAT\Parser\Placeholder;

use ACAT\Exception\PlaceholderException;

/**
 *
 */
class StartBlockPlaceholder extends BlockPlaceholder
{
    /**
     * Creates a block-start placeholder.
     *
     * @param string|null $label The text after "B:" as written in the template.
     * @throws PlaceholderException
     */
    public function __construct(?string $label = null)
    {
        parent::__construct(0, $label);
    }
}
