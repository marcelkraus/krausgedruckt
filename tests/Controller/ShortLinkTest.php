<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\ShortLinkController;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ShortLinkTest extends WebTestCase
{
    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function printedProvider(): iterable
    {
        foreach (ShortLinkController::PRINT_EDITIONS as $prefix => $codes) {
            foreach ($codes as $code) {
                $query = 'mtm_campaign='.ShortLinkController::PRINT_CAMPAIGNS[$prefix].'&mtm_kwd='.$code.'&mtm_medium=print';

                yield $prefix.'-'.$code => [$prefix.'-'.$code, $query];
            }
        }

        foreach (ShortLinkController::SIGNATURE_MODELS as $code => $slug) {
            yield 'sm-'.$code => ['sm-'.$code, 'mtm_campaign=signature-model&mtm_kwd='.$slug.'&mtm_medium=print'];
        }
    }

    #[DataProvider('printedProvider')]
    public function testPrintedLeadsHomeCountedAsPrint(string $slug, string $query): void
    {
        $client = static::createClient();

        $client->request('GET', '/s/'.$slug);

        self::assertResponseRedirects('/?'.$query, 302);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function countedAsProvider(): array
    {
        return [
            'advertisement in erftstadt aktuell' => ['/s/ad-ea2612', 'mtm_campaign=advertisement&mtm_kwd=ea2612&mtm_medium=print'],
            'business card' => ['/s/bc-2612', 'mtm_campaign=business-card&mtm_kwd=2612&mtm_medium=print'],
            'flyer' => ['/s/fl-2612', 'mtm_campaign=flyer&mtm_kwd=2612&mtm_medium=print'],
            'signature model' => ['/s/sm-jpjp', 'mtm_campaign=signature-model&mtm_kwd=jurassic-print&mtm_medium=print'],
        ];
    }

    #[DataProvider('countedAsProvider')]
    public function testPrintedIsCountedUnderItsReadableCampaign(string $path, string $query): void
    {
        $client = static::createClient();

        $client->request('GET', $path);

        self::assertResponseRedirects('/?'.$query, 302);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function unknownSlugProvider(): array
    {
        return [
            'advertisement of an unknown issue' => ['/s/ad-ea0000'],
            'advertisement without an issue' => ['/s/ad-'],
            'business card of an unknown edition' => ['/s/bc-0000'],
            'business card without an edition' => ['/s/bc-'],
            'code with a hyphen' => ['/s/fl-2612-b'],
            'flyer of an unknown edition' => ['/s/fl-0000'],
            'flyer without an edition' => ['/s/fl-'],
            'model under its slug instead of its code' => ['/s/sm-dummy-13'],
            'path behind the slug' => ['/s/sm-d13/s/fl-2612'],
            'prefix with an unknown model' => ['/s/sm-gibt'],
            'unknown' => ['/s/gibt-es-nicht'],
            'unknown prefix' => ['/s/xx-2612'],
        ];
    }

    #[DataProvider('unknownSlugProvider')]
    public function testUnknownSlugIsNotFound(string $path): void
    {
        $client = static::createClient();
        $client->request('GET', $path);

        self::assertResponseStatusCodeSame(404);
    }

    public function testSlugsAreReachableAndUnique(): void
    {
        $slugs = array_map(static fn (array $case): string => $case[0], iterator_to_array(self::printedProvider(), false));

        foreach ($slugs as $slug) {
            self::assertMatchesRegularExpression('/^[a-z]{2}-[a-z0-9]+$/', $slug);
        }

        self::assertSame(array_values(array_unique($slugs)), $slugs);
    }

    // A code holds 42 characters at 29 modules; a longer address shrinks every
    // module of every printed code. One letter is left for a second run.
    public function testEveryAddressFitsItsCodeWithASecondRunInTheSameMonth(): void
    {
        foreach (self::printedProvider() as [$slug]) {
            self::assertLessThanOrEqual(42, \strlen('https://www.krausgedruckt.de/s/'.$slug.'b'), $slug);
        }
    }
}
