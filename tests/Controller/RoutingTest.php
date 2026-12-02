<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class RoutingTest extends WebTestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function renderingRouteProvider(): array
    {
        return [
            'adVintage' => ['/advintage'],
            'app' => ['/app'],
            'blog' => ['/blog'],
            'blog post' => ['/blog/2026/jeder-block-einmal'],
            'contact' => ['/kontakt'],
            'faq' => ['/haeufig-gestellte-fragen'],
            'homepage' => ['/'],
            'imprint' => ['/impressum'],
            'print order' => ['/modell-drucken'],
            'privacy' => ['/datenschutz'],
            'robots.txt' => ['/robots.txt'],
            'sitemap.xml' => ['/sitemap.xml'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function redirectingRouteProvider(): array
    {
        return [
            'contact by mail' => ['/kontakt-per-email'],
            'contact by WhatsApp' => ['/kontakt-per-whats-app'],
            'references' => ['/referenzen'],
            'review' => ['/bewerten'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('renderingRouteProvider')]
    public function testRouteRenders(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('redirectingRouteProvider')]
    public function testRouteRedirects(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        self::assertResponseRedirects();
    }

    public function testWhatsAppEntryPointRedirectsToTheBusinessAccount(): void
    {
        $client = static::createClient();
        $client->request('GET', '/kontakt-per-whats-app');

        self::assertResponseRedirects('https://wa.me/message/DE6XB6KKERAZM1');
    }

    public function testTheMailEntryPointRedirectsToTheMailbox(): void
    {
        $client = static::createClient();
        $client->request('GET', '/kontakt-per-email');

        self::assertResponseRedirects('mailto:mail@krausgedruckt.de');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('renderingRouteProvider')]
    public function testTheMailAddressNeverAppearsInTheMarkup(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);
        $body = (string) $client->getResponse()->getContent();

        self::assertStringNotContainsString('mail@krausgedruckt.de', $body, $path);
        self::assertStringNotContainsString('mailto:', $body, $path);
    }

    // Both halves: the readable disclosure and the decoy only the markup carries.
    #[\PHPUnit\Framework\Attributes\DataProvider('legalPageProvider')]
    public function testTheLegalPagesSpellTheMailboxOutBehindADecoy(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);
        $body = (string) $client->getResponse()->getContent();

        self::assertStringContainsString(
            'mail+legal@<span style="display:none" aria-hidden="true">nospam.</span>krausgedruckt.de',
            $body,
            $path,
        );
        self::assertStringNotContainsString('mail(at)', $body, $path);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unindexedPageProvider')]
    public function testAPageOutsideTheSearchIndexSaysSo(string $path): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        self::assertSame('noindex,follow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testRobotsKeepsTheContactAddressesOutOfCrawlerCorpora(): void
    {
        $client = static::createClient();
        $client->request('GET', '/robots.txt');
        $body = (string) $client->getResponse()->getContent();

        self::assertStringContainsString("Disallow: /kontakt-per-email\n", $body);
        self::assertStringContainsString("Disallow: /kontakt-per-whats-app\n", $body);
        self::assertStringNotContainsString('/bewerten', $body);
        self::assertStringNotContainsString('/s/', $body);
    }

    public function testTheSitemapLeavesOutWhatIsNoPublicPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');
        $body = (string) $client->getResponse()->getContent();

        foreach (['/advintage', '/datenschutz', '/impressum'] as $path) {
            self::assertStringNotContainsString($path.'</loc>', $body, $path);
        }
        self::assertStringNotContainsString('/s/', $body);
    }

    // The blog's pictures load from kongtent, so the privacy policy names its host.
    public function testThePrivacyPolicyNamesTheHostThePicturesLoadFrom(): void
    {
        $env = (string) file_get_contents(\dirname(__DIR__, 2).'/.env');
        self::assertSame(1, preg_match('/^KONGTENT_URL=(\S+)$/m', $env, $match));
        $host = (string) parse_url($match[1], \PHP_URL_HOST);

        $client = static::createClient();
        $client->request('GET', '/datenschutz');

        self::assertSelectorTextContains('main', $host);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unindexedPageProvider(): array
    {
        return [
            'adVintage' => ['/advintage'],
            'imprint' => ['/impressum'],
            'privacy' => ['/datenschutz'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function legalPageProvider(): array
    {
        return [
            'imprint' => ['/impressum'],
            'privacy' => ['/datenschutz'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('renderingRouteProvider')]
    public function testPageHasExactlyOneMainHeading(string $path): void
    {
        if (in_array($path, ['/robots.txt', '/sitemap.xml'], true)) {
            self::markTestSkipped('No HTML document.');
        }

        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        self::assertCount(1, $crawler->filter('h1'));
    }
}
