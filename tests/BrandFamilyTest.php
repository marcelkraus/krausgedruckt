<?php

declare(strict_types=1);

namespace App\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

// krausgebaut shares the tokens, the gray ramp and the bracket of header, footer
// and container with this site, so the two sit at the same measurements.
final class BrandFamilyTest extends WebTestCase
{
    // Fixed value, read off the brand master; a conversion from oklch pulls it back
    // into sRGB a little differently each time.
    private const PAPAYA = '#F54900';

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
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

    /**
     * @return iterable<string, array{string}>
     */
    public static function legalPages(): iterable
    {
        yield 'imprint' => ['/impressum'];
        yield 'privacy' => ['/datenschutz'];
    }

    public function testTheAccentTokensBindToThePapayaSteps(): void
    {
        $stylesheet = (string) file_get_contents(\dirname(__DIR__).'/public/css/input.css');

        $tokens = [
            'accent' => 'orange-600',
            'accent-hover' => 'orange-500',
            'accent-on-dark' => 'orange-600',
            'accent-on-light' => 'orange-700',
            'accent-on-light-hover' => 'orange-800',
        ];

        foreach ($tokens as $token => $step) {
            self::assertStringContainsString("--color-{$token}: var(--color-{$step});", $stylesheet, $token);
        }
    }

    // Papaya misses AA as type on white, so accent type names its ground.
    public function testAccentTypeAlwaysCarriesItsRoleSuffix(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__).'/templates', \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $source = (string) file_get_contents($file->getPathname());

            self::assertDoesNotMatchRegularExpression('/\btext-accent(?:-hover)?(?![\w-])/', $source, $file->getFilename());
        }
    }

    // neutral-400 misses AA on every light ground, neutral-500 on every ground but
    // white, neutral-600 on a dark one.
    #[DataProvider('pages')]
    public function testEachGrayStepStandsOnTheGroundItCarries(string $path): void
    {
        $crawler = static::createClient()->request('GET', $path);

        foreach ($crawler->filter('[class*="text-neutral-400"], [class*="text-neutral-500"], [class*="text-neutral-600"]') as $element) {
            \assert($element instanceof \DOMElement);
            $steps = preg_grep('/^text-neutral-[456]00$/', self::classes($element));

            if ([] === $steps) {
                continue;
            }

            $step = (string) reset($steps);
            $ground = self::ground($element);
            $text = trim(mb_substr((string) $element->textContent, 0, 40));
            $message = "{$path}: “{$text}” in {$step} on {$ground}";

            match ($step) {
                'text-neutral-400' => self::assertContains($ground, ['neutral-900', 'neutral-950'], $message),
                'text-neutral-500' => self::assertSame('white', $ground, $message),
                default => self::assertNotContains($ground, ['neutral-800', 'neutral-900', 'neutral-950'], $message),
            };
        }
    }

    #[DataProvider('pages')]
    public function testTheHeaderIsTheFamilyGrid(string $path): void
    {
        $crawler = static::createClient()->request('GET', $path);

        $grid = $crawler->filter('header > div')->first();

        foreach (['grid-cols-[auto_1fr_auto]', 'h-20', 'lg:grid-cols-[10rem_1fr_auto]', 'lg:px-8', 'max-w-6xl', 'mx-auto', 'px-6'] as $class) {
            self::assertContains($class, self::classes($grid->getNode(0)), $class);
        }
    }

    #[DataProvider('pages')]
    public function testTheFooterIsTheFamilyGrid(string $path): void
    {
        $crawler = static::createClient()->request('GET', $path);

        $container = $crawler->filter('footer > div')->first();

        foreach (['lg:px-8', 'max-w-6xl', 'mx-auto', 'px-6'] as $class) {
            self::assertContains($class, self::classes($container->getNode(0)), $class);
        }

        self::assertContains('md:grid-cols-[1.5fr_1fr_1fr]', self::classes($crawler->filter('footer > div > div')->getNode(0)));
    }

    // The accent misses on the dark footer, so its markers take the brighter step.
    #[DataProvider('pages')]
    public function testAFooterMarkerTakesItsOnDarkStep(string $path): void
    {
        $crawler = static::createClient()->request('GET', $path);

        foreach ($crawler->filter('footer [class*="bg-"]') as $element) {
            \assert($element instanceof \DOMElement);

            foreach (self::classes($element) as $class) {
                self::assertDoesNotMatchRegularExpression('/^bg-(?:accent|brand-[a-z]+)$/', $class, $path);
            }
        }
    }

    #[DataProvider('legalPages')]
    public function testALegalPageClearsTheHeaderAtTheFamilyMeasurements(string $path): void
    {
        $crawler = static::createClient()->request('GET', $path);

        $article = $crawler->filter('main > article');

        foreach (['lg:pt-40', 'max-w-3xl', 'mx-auto', 'pt-36'] as $class) {
            self::assertContains($class, self::classes($article->getNode(0)), $class);
        }
    }

    public function testTheContactButtonCarriesASalesVerb(): void
    {
        $crawler = static::createClient()->request('GET', '/');

        $label = trim($crawler->filter('header a[href="/kontakt"]')->first()->text());

        self::assertNotSame('Kontakt', $label);
        self::assertNotSame('', $label);
    }

    // Without the tabindex Safari leaves focus on the link, and the next tab
    // returns to the header.
    public function testTheSkipLinkHandsFocusToMain(): void
    {
        $crawler = static::createClient()->request('GET', '/');

        self::assertCount(1, $crawler->filter('body a[href="#main"]'));
        self::assertSame('-1', $crawler->filter('main#main')->attr('tabindex'));
    }

    // Otherwise a band sends the visitor to a page whose name they never saw.
    public function testABandsEyebrowMatchesTheNavigationLabelOfItsTarget(): void
    {
        $crawler = static::createClient()->request('GET', '/');

        $labels = [];
        foreach ($crawler->filter('nav[aria-label="Hauptnavigation"] a') as $link) {
            \assert($link instanceof \DOMElement);
            $labels[$link->getAttribute('href')] = trim($link->textContent);
        }

        $bands = $crawler->filter('section > div > div.max-w-2xl > div.mb-5 > p');
        self::assertGreaterThan(0, $bands->count());

        $bands->each(function (Crawler $eyebrow) use ($labels): void {
            $href = (string) $eyebrow->closest('section')?->filter('div.shrink-0 a')->attr('href');

            self::assertSame($labels[$href] ?? null, trim($eyebrow->text()), "the band to {$href}");
        });
    }

    public function testTheFaviconTileIsPapayaAtAnIntrinsicSize(): void
    {
        $svg = new \DOMDocument();
        $svg->load(\dirname(__DIR__).'/public/favicon.svg');
        $root = $svg->documentElement;
        \assert($root instanceof \DOMElement);

        self::assertNotSame('', $root->getAttribute('width'));
        self::assertNotSame('', $root->getAttribute('height'));

        $tile = $svg->getElementsByTagName('rect')->item(0);
        \assert($tile instanceof \DOMElement);
        self::assertSame(self::PAPAYA, strtoupper($tile->getAttribute('fill')));
    }

    // The address is compared across the web, so it has one spelling everywhere.
    #[DataProvider('legalPages')]
    public function testThePostalAddressKeepsItsOneSpelling(string $path): void
    {
        static::createClient()->request('GET', $path);

        self::assertSelectorTextContains('main', 'Bonner Str. 88');
        self::assertSelectorTextContains('main', '50374 Erftstadt');
        self::assertSelectorTextNotContains('main', 'Bonner Straße');
    }

    /**
     * @return list<string>
     */
    private static function classes(?\DOMNode $node): array
    {
        return $node instanceof \DOMElement ? preg_split('/\s+/', trim($node->getAttribute('class'))) ?: [] : [];
    }

    // The nearest solid ground: a translucent one such as `bg-white/90` lets the
    // ground beneath show through, so it does not count.
    private static function ground(\DOMElement $element): string
    {
        for ($node = $element; $node instanceof \DOMElement; $node = $node->parentNode) {
            foreach (self::classes($node) as $class) {
                if (preg_match('/^bg-((?:white|black)|[a-z]+-\d{2,3}|accent[\w-]*|surface[\w-]*)$/', $class, $match)) {
                    return $match[1];
                }
            }
        }

        return 'none';
    }
}
