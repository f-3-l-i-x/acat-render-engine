<?php

namespace ACAT\Render\Element;

use DOMException;
use ACAT\Render\Render;
use ACAT\Parser\ParserConstants;
use ACAT\Parser\Element\ViewElement;
use ACAT\Exception\ElementException;
use ACAT\Parser\Placeholder\WordTextPlaceholder;
use ACAT\Parser\Placeholder\LineBreakPlaceholder;

/**
 *
 */
class ViewElementRender extends Render
{
    /**
     * @param array $elements
     * @param array|null $values
     * @return void
     * @throws DOMException
     * @throws ElementException
     */
    #[\Override]
    public function render(array $elements, ?array $values = []): void
    {
        if (!$values) {
            $values = [];
        }

        foreach ($elements as $element) {
            $this->renderViewElement($element, $values);
        }
    }

    /**
     * @param ViewElement $viewElement
     * @param array $values
     * @return void
     * @throws ElementException
     * @throws DOMException
     */
    private function renderViewElement(ViewElement $viewElement, array $values): void
    {
        $viewId = $viewElement->getFieldId();

        if (isset($values[$viewId])) {
            $elements = preg_split(
                ParserConstants::WORD_LINE_BREAK_NODE_PATTERN,
                (string) $values[$viewId],
                -1,
                PREG_SPLIT_DELIM_CAPTURE
            );

            $previousNode = null;

            foreach ($elements as $element) {
                if ($element === ParserConstants::WORD_LINE_BREAK_NODE) {
                    $node = $this->createLineBreakNode();
                } elseif ($element !== '') {
                    $node = $this->createWordTextPlaceholder(trim($element));
                } elseif ($previousNode instanceof LineBreakPlaceholder) {
                    // A line break that is not followed by text (at the end of the value or directly before
                    // another line break) is rendered twice. The templates rely on the resulting empty line.
                    $node = $this->createLineBreakNode();
                } else {
                    continue;
                }

                $this->appendRenderedNode(
                    $viewElement->getElement(),
                    $node->getDOMNode($viewElement->getDomDocument())
                );

                $previousNode = $node;
            }
        }

        $viewElement->delete();
    }

    /**
     * @return LineBreakPlaceholder
     */
    private function createLineBreakNode(): LineBreakPlaceholder
    {
        return new LineBreakPlaceholder();
    }

    /**
     * @param string $text
     * @return WordTextPlaceholder
     */
    private function createWordTextPlaceholder(string $text): WordTextPlaceholder
    {
        return new WordTextPlaceholder($text);
    }
}
