<?php
declare(strict_types=1);

use App\Services\ForumCategoryValidationNotice;

return [
    'Forum input guidance preserves known category errors without reflecting internal details' => static function (): void {
        foreach ([
            'Enter a category name of 1 to 80 characters.',
            'Use up to 400 characters for the description.',
            'A category on this website already uses that name. Choose another name or open the existing category.',
        ] as $notice) {
            test_assert_same($notice, ForumCategoryValidationNotice::forInput(new InvalidArgumentException($notice)));
        }
        test_assert_same('The category was not saved. Check the name and description, then try again.',
            ForumCategoryValidationNotice::forInput(new InvalidArgumentException('Synthetic internal storage diagnostic.')));
    },
];
