<?php
declare(strict_types=1);
namespace App\Services;

/** A rejected product draft with no committed write; correct it explicitly. */
final class StoreProductValidation extends \DomainException
{
    private const DRAFT_NOTICES = [
        'Enter a product name under 150 bytes.',
        'Enter a product name.',
        'Enter a SKU up to 64 characters.',
        'Use letters, numbers, dashes or underscores in the SKU, starting with a letter or number.',
        'Shorten the product description.',
        'Enter a valid USD price, such as 19.99.',
        'Enter a valid USD price with up to two decimal places, such as 19.99.',
        'Choose an availability option.',
        'Choose a photo from this website’s Media library.',
        'Use a shorter photo description.',
        'Use a one-line photo description.',
        'Choose an available photo from this website’s Media library.',
        'This photo is unavailable. Choose another image in Media or select No photo.',
        'A product or variant already uses this SKU on this website.',
    ];

    /** Return only reviewed editor guidance, never arbitrary exception detail. */
    public function draftNotice(): string
    {
        foreach (self::DRAFT_NOTICES as $notice) {
            if ($this->getMessage() === $notice) { return $notice; }
        }
        return 'Check the product details and try again. Your edits have not been saved.';
    }
}
