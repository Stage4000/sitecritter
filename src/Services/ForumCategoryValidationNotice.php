<?php
declare(strict_types=1);

namespace App\Services;

use InvalidArgumentException;

final class ForumCategoryValidationNotice
{
    public static function forInput(InvalidArgumentException $error): string
    {
        return match ($error->getMessage()) {
            'Choose an action on this page.' => 'Choose an action on this page.',
            'Enter a category name of 1 to 80 characters.' => 'Enter a category name of 1 to 80 characters.',
            'Use up to 400 characters for the description.' => 'Use up to 400 characters for the description.',
            'A category on this website already uses that name. Choose another name or open the existing category.'
                => 'A category on this website already uses that name. Choose another name or open the existing category.',
            'Open the category again before saving.' => 'Open the category again before saving.',
            default => 'The category was not saved. Check the name and description, then try again.',
        };
    }
}
