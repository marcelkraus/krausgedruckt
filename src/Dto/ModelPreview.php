<?php

declare(strict_types=1);

namespace App\Dto;

/**
 * Every value is a stranger's string, shown as it arrives: its dashes, quotation
 * marks and spelling are not the site's typography to correct. The license goes
 * into the inquiry mail, never onto the page.
 */
final readonly class ModelPreview
{
    public function __construct(
        public string $title,
        public string $description,
        public ?string $imageUrl,
        public string $url,
        public string $platform,
        public ?string $license = null,
    ) {
    }
}
