<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HeadingTest extends WebTestCase
{
    // The two heroes that lead with the flourish, by decision; a third is drift.
    private const REVERSED = ['/', '/modell-drucken'];

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'adVintage' => ['/advintage'];
        yield 'app' => ['/app'];
        yield 'blog' => ['/blog'];
        yield 'contact' => ['/kontakt'];
        yield 'faq' => ['/haeufig-gestellte-fragen'];
        yield 'homepage' => ['/'];
        yield 'imprint' => ['/impressum'];
        yield 'post' => ['/blog/2026/jeder-block-einmal'];
        yield 'print order' => ['/modell-drucken'];
        yield 'privacy' => ['/datenschutz'];
    }

    #[DataProvider('pages')]
    public function testATwoToneHeadingStatesFirstAndAddsTheFlourishBelow(string $path): void
    {
        $crawler = static::createClient()->request('GET', $path);
        $headings = $crawler->filter('h1, h2');
        self::assertGreaterThan(0, $headings->count());

        foreach ($headings as $heading) {
            \assert($heading instanceof \DOMElement);
            $flourish = null;

            foreach ($heading->childNodes as $child) {
                if ($child instanceof \DOMElement && 1 === preg_match('/\btext-accent-on-(?:light|dark)\b/', $child->getAttribute('class'))) {
                    $flourish = $child;
                }
            }

            if (null === $flourish) {
                continue;
            }

            $before = '';
            for ($node = $flourish->previousSibling; null !== $node; $node = $node->previousSibling) {
                $before .= $node->textContent;
            }

            $reversed = 'h1' === $heading->tagName && \in_array($path, self::REVERSED, true);
            $text = trim(mb_substr((string) $heading->textContent, 0, 40));

            self::assertSame($reversed, '' === trim($before), "{$path}: “{$text}”");
        }
    }
}
