<?php

namespace ACAT\Parser\Placeholder;

use DOMNode;
use DOMDocument;
use DOMException;
use ACAT\Exception\PlaceholderException;

/**
 *
 */
abstract class BlockPlaceholder extends ACatPlaceholder
{
    /**
     * Label of the start marker "${B:Start}".
     */
    public const string START = 'Start';

    /**
     * Label of the end marker "${B:End}".
     */
    public const string END = 'End';

    /**
     * Creates a block placeholder of the given type (0 = start, 1 = end).
     *
     * @param int $type
     * @param string|null $label The text after "B:" as written in the template ("Start", "End" or the
     *                           legacy "0"/"1"); without a label the marker is "${B:Start}"/"${B:End}".
     * @throws PlaceholderException
     */
    public function __construct(private int $type, private readonly ?string $label = null)
    {
        if ($this->type < 0 || $this->type > 1) {
            throw new PlaceholderException('unsupported block type');
        }

        parent::__construct();
    }

    /**
     * Returns a human-readable representation of the block marker, used for
     * logging.
     *
     * @return string
     * @throws PlaceholderException
     */
    #[\Override]
    public function getXMLTagAsString(): string
    {
        return '<acat:block type="' . $this->getType() . '" />';
    }

    /**
     * Returns the block's type as "start" or "end".
     *
     * @return string
     * @throws PlaceholderException
     */
    public function getType(): string
    {
        return match (true) {
            $this->isStart() => "start",
            $this->isEnd() => "end",
            default => throw new PlaceholderException("unsupported block type"),
        };
    }

    /**
     * Determines whether this is a block-start marker.
     *
     * @return bool
     */
    public function isStart(): bool
    {
        return $this->type == 0;
    }

    /**
     * Determines whether this is a block-end marker.
     *
     * @return bool
     */
    public function isEnd(): bool
    {
        return $this->type == 1;
    }

    /**
     * Builds the "acat:block" DOM element carrying the placeholder's id and
     * type.
     *
     * @param DOMDocument $domDocument
     * @return DOMNode
     * @throws PlaceholderException
     * @throws DOMException
     */
    #[\Override]
    public function getDOMNode(DOMDocument $domDocument): DOMNode
    {
        $elementNode = $domDocument->createElementNS($this->namespace, 'acat:block');

        $idAttribute = $domDocument->createAttribute('id');
        $idAttribute->value = $this->getId();

        $typeAttribute = $domDocument->createAttribute('type');
        $typeAttribute->value = $this->getType();

        $elementNode->appendChild($idAttribute);
        $elementNode->appendChild($typeAttribute);

        return $elementNode;
    }

    /**
     * Returns the length of the original marker text, e.g. "${B:Start}" or "${B:0}". The tag generator
     * uses it to find the text behind the marker, so it has to match the template exactly.
     *
     * @return int
     */
    #[\Override]
    public function length(): int
    {
        return strlen($this->getNodeAsString());
    }

    /**
     * Returns the original marker text, e.g. "${B:Start}" or "${B:0}".
     *
     * @return string
     */
    #[\Override]
    public function getNodeAsString(): string
    {
        return '${B:' . ($this->label ?? ($this->isStart() ? self::START : self::END)) . '}';
    }
}
