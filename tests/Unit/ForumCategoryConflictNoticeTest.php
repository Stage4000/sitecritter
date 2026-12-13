<?php

declare(strict_types=1);

use App\Services\ForumCategoryConflict;

return [
    'forum category conflicts produce fixed public recovery notices' => static function (): void {
        $missing = ForumCategoryConflict::missingRevision();
        $stale = ForumCategoryConflict::staleOrUnavailable();
        test_assert_same('Open the category again to load the current version before saving.', $missing->publicNotice());
        test_assert_same('This category changed or is no longer available. Open it again to review the latest version.', $stale->publicNotice());
        test_assert_same($missing->publicNotice(), $missing->getMessage());
        test_assert_same($stale->publicNotice(), $stale->getMessage());
    },
];
