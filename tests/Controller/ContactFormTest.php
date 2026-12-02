<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Double\FailingMailer;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ContactFormTest extends WebTestCase
{
    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function invalidSubmissionProvider(): array
    {
        return [
            'empty mail address' => [['email' => ''], 'Ohne E-Mail-Adresse'],
            'empty message' => [['message' => ''], 'Erzähl mir kurz, worum es geht.'],
            'empty name' => [['name' => ''], 'Bitte sag mir, wie du heißt.'],
            'message too short' => [['message' => 'Hallo'], 'etwas ausführlicher'],
            'nonsensical mail address' => [['email' => 'keine-adresse'], 'sieht nicht gültig aus'],
        ];
    }

    /**
     * @param array<string, string> $overrides
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSubmissionProvider')]
    public function testInvalidSubmissionIsRefused(array $overrides, string $expectedMessage): void
    {
        $client = static::createClient();
        $client->request('POST', '/kontakt', $this->payload($client, $overrides));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', $expectedMessage);
        self::assertEmailCount(0);
    }

    public function testValidSubmissionRedirectsAndSendsOneMail(): void
    {
        $client = static::createClient();
        $client->request('POST', '/kontakt', $this->payload($client));

        self::assertResponseRedirects('/kontakt');
        self::assertEmailCount(1);
    }

    public function testConfirmationTakesTheFormsPlace(): void
    {
        $client = static::createClient();
        $client->request('POST', '/kontakt', $this->payload($client));
        $client->followRedirect();

        self::assertSelectorTextContains('body', 'Vielen Dank für deine Nachricht!');
        self::assertSelectorNotExists('form[action="/kontakt"]');
    }

    public function testAFailingTransportIsToldToTheVisitorRatherThanAnswered500(): void
    {
        $client = static::createClient();
        // Without it the replaced mailer would be gone by the second request.
        $client->disableReboot();
        static::getContainer()->set('mailer.mailer', new FailingMailer());

        $client->request('POST', '/kontakt', $this->payload($client));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'konnte gerade nicht zugestellt werden');
    }

    public function testDiscountCodeIsPrefilledFromTheQueryString(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/kontakt?discount-code=ADVINTAGE');

        self::assertSame('ADVINTAGE', $crawler->filter('#f_discountCode')->attr('value'));
    }

    public function testFilledHoneypotIsDroppedSilently(): void
    {
        $client = static::createClient();
        $client->request('POST', '/kontakt', $this->payload($client, ['website' => 'https://example.com']));

        // A bot must learn nothing, so the answer is a fake success.
        self::assertResponseRedirects('/kontakt');
        self::assertEmailCount(0);
    }

    public function testSubmissionWithoutASignatureIsDroppedSilently(): void
    {
        $client = static::createClient();
        $payload = $this->payload($client);
        $payload['ts_sig'] = 'tampered';

        $client->request('POST', '/kontakt', $payload);

        self::assertResponseRedirects('/kontakt');
        self::assertEmailCount(0);
    }

    public function testStaleFormAsksToResendInsteadOfBeingDropped(): void
    {
        $client = static::createClient();
        $client->request('POST', '/kontakt', $this->payload($client, age: 8000));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'zu lange geöffnet');
        self::assertEmailCount(0);
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function payload(KernelBrowser $client, array $overrides = [], int $age = 5): array
    {
        $crawler = $client->request('GET', '/kontakt');
        $token = $crawler->filter('input[name="_token"]')->attr('value');
        $secret = static::getContainer()->getParameter('kernel.secret');

        $timestamp = (string) (time() - $age);

        return array_merge([
            'name' => 'Marta Muster',
            'email' => 'marta@example.com',
            'phone' => '0123 456789',
            'discountCode' => '',
            'message' => 'Bitte ein Angebot für ein Ersatzteil aus PETG.',
            '_token' => $token,
            'ts' => $timestamp,
            'ts_sig' => hash_hmac('sha256', $timestamp, $secret),
        ], $overrides);
    }
}
