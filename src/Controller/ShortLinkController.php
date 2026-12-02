<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ShortLinkController extends AbstractController
{
    // A code holds 42 characters at 29 modules, so every address stays within 42;
    // each one beyond pushes the code to 33 modules and shrinks every module.

    /**
     * @var array<string, string>
     */
    public const PRINT_CAMPAIGNS = [
        'ad' => 'advertisement',
        'bc' => 'business-card',
        'fl' => 'flyer',
        'sm' => 'signature-model',
    ];

    /**
     * @var array<string, list<string>>
     */
    public const PRINT_EDITIONS = [
        'ad' => ['ea2612'],
        'bc' => ['2612'],
        'fl' => ['2612'],
    ];

    /**
     * @var array<string, string>
     */
    public const SIGNATURE_MODELS = [
        'd13' => 'dummy-13',
        'jpjp' => 'jurassic-print',
        'mrln' => 'marlin',
        'trtn' => 'triton-racer',
    ];

    // 302, because the target of something already printed must be free to change.
    #[Route('/s/{slug}', name: 'app_short_link', methods: ['GET'], requirements: ['slug' => '[a-z0-9-]+'])]
    public function shortLink(string $slug): Response
    {
        $query = $this->countedAs($slug);

        if (null === $query) {
            throw $this->createNotFoundException(sprintf('Short link “%s” not found.', $slug));
        }

        return $this->redirectToRoute('app_homepage', $query);
    }

    /**
     * @return array<string, string>|null
     */
    private function countedAs(string $slug): ?array
    {
        $parts = explode('-', $slug);

        if (2 !== \count($parts) || !isset(self::PRINT_CAMPAIGNS[$parts[0]])) {
            return null;
        }

        [$prefix, $code] = $parts;
        $campaign = self::PRINT_CAMPAIGNS[$prefix];

        if ('sm' === $prefix) {
            return isset(self::SIGNATURE_MODELS[$code]) ? ['mtm_campaign' => $campaign, 'mtm_kwd' => self::SIGNATURE_MODELS[$code], 'mtm_medium' => 'print'] : null;
        }

        if (!\in_array($code, self::PRINT_EDITIONS[$prefix] ?? [], true)) {
            return null;
        }

        return ['mtm_campaign' => $campaign, 'mtm_kwd' => $code, 'mtm_medium' => 'print'];
    }
}
