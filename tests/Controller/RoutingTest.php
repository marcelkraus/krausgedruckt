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
            'App' => ['/app'],
            'Blog' => ['/blog'],
            'Blog-Beitrag' => ['/blog/2026/jeder-block-einmal'],
            'Datenschutz' => ['/datenschutz'],
            'Häufig gestellte Fragen' => ['/haeufig-gestellte-fragen'],
            'Impressum' => ['/impressum'],
            'Kontakt' => ['/kontakt'],
            'Modell drucken' => ['/modell-drucken'],
            'robots.txt' => ['/robots.txt'],
            'sitemap.xml' => ['/sitemap.xml'],
            'Startseite' => ['/'],
        ];
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function redirectingRouteProvider(): array
    {
        return [
            'Bewerten' => ['/bewerten'],
            'Referenzen' => ['/referenzen'],
            'Kontakt per E-Mail' => ['/kontakt-per-email'],
            'Kontakt per WhatsApp' => ['/kontakt-per-whats-app'],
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

    /**
     * @return array<string, array{0: string}>
     */
    public static function legalPageProvider(): array
    {
        return [
            'Datenschutz' => ['/datenschutz'],
            'Impressum' => ['/impressum'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('renderingRouteProvider')]
    public function testPageHasExactlyOneMainHeading(string $path): void
    {
        if (in_array($path, ['/robots.txt', '/sitemap.xml'], true)) {
            self::markTestSkipped('Kein HTML-Dokument.');
        }

        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        self::assertCount(1, $crawler->filter('h1'));
    }
}
