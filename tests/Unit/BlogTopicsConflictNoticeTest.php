<?php

declare(strict_types=1);

use App\Services\BlogConflict;
use App\Services\BlogTopicsConflictReason;

return [
    'topic organization conflicts preserve known public recovery and keep unknown diagnostics private' => static function (): void {
        foreach (BlogTopicsConflictReason::cases() as $reason) {
            test_assert_same($reason->notice(), BlogConflict::forTopicOrganization($reason)->topicOrganizationNotice());
        }
        test_assert_same(
            'We could not confirm the changes. Check the current saved drafts before trying again.',
            (new BlogConflict('Synthetic internal diagnostic'))->topicOrganizationNotice()
        );
    },
];
