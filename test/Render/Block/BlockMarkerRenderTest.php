<?php

namespace Tests\Render\Block;

use DOMException;
use PHPUnit\Framework\TestCase;
use ACAT\Parser\Tag\TagGenerator;
use ACAT\Document\Word\ContentPart;
use ACAT\Render\Block\BlockRender;
use ACAT\Exception\RenderException;
use ACAT\Exception\ElementException;
use PHPUnit\Framework\Attributes\Test;
use ACAT\Parser\Normalizer\Normalizer;
use ACAT\Parser\Element\ElementGenerator;
use ACAT\Exception\ConditionParserException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A block written with "${B:Start}"/"${B:End}" renders exactly like one written with the legacy "${B:0}"/"${B:1}".
 */
class BlockMarkerRenderTest extends TestCase
{

    /**
     * @return array
     */
    public static function markers() : array
    {
        return [
            'Start / End'           => ['${B:Start}', '${B:End}'],
            'start / end lowercase' => ['${B:start}', '${B:end}'],
            'legacy 0 / 1'          => ['${B:0}', '${B:1}'],
        ];
    }

    /**
     * @param string $start
     * @param string $end
     * @return void
     * @throws ConditionParserException
     * @throws DOMException
     * @throws ElementException
     * @throws RenderException
     */
    #[Test]
    #[DataProvider('markers')]
    public function aParagraphBlockIsRepeatedForEveryRow(string $start, string $end) : void
    {
        $contentPart = $this->getContentPart(['Vorher', $start, 'Nr. ${F:101}', $end, 'Nachher']);

        $blocks = (new ElementGenerator($contentPart))->getBlocks();
        $this->assertCount(1, $blocks);

        (new BlockRender())->render($blocks, [
            'blocks' => [
                0 => ['fields' => [0 => ['101' => 'eins'], 1 => ['101' => 'zwei']]],
            ],
        ]);

        $this->assertSame(['Vorher', 'Nr. eins', 'Nr. zwei', 'Nachher'], $this->getParagraphs($contentPart));
    }

    /**
     * @param string[] $paragraphs
     * @return ContentPart
     */
    private function getContentPart(array $paragraphs) : ContentPart
    {
        $body = '';
        foreach ($paragraphs as $text) {
            $body .= '<w:p><w:r><w:t xml:space="preserve">' . $text . '</w:t></w:r></w:p>';
        }

        $contentPart = new ContentPart(
            '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body
            . '</w:body></w:document>',
            'word/document.xml'
        );

        (new Normalizer())->normalize($contentPart);
        (new TagGenerator($contentPart))->generateTags();

        return $contentPart;
    }

    /**
     * @param ContentPart $contentPart
     * @return string[]
     */
    private function getParagraphs(ContentPart $contentPart) : array
    {
        $paragraphs = [];

        foreach ($contentPart->getXPath()->query('//w:p') as $paragraph) {
            $text = '';
            foreach ($contentPart->getXPath()->query('.//*[name() = "w:t" or self::acat:block]', $paragraph) as $node) {
                $text .= $node->nodeName === 'acat:block' ? '[block]' : $node->nodeValue;
            }
            $paragraphs[] = $text;
        }

        return $paragraphs;
    }

}
