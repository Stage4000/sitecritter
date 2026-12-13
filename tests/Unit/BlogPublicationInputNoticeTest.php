<?php
declare(strict_types=1);

use App\Services\BlogPublicationInputNotice;

return [
    'Publication plan screens preserve fixed validation guidance but never echo an unexpected exception' => static function (): void {
        $time = 'Choose a named timezone, such as Europe/London or UTC.';
        test_assert_same($time, BlogPublicationInputNotice::save(new DomainException($time)));
        test_assert_same($time . ' Correct the fields below, then check again.',
            BlogPublicationInputNotice::preview(new DomainException($time)));
        $article = 'Article unavailable.';
        test_assert_same($article, BlogPublicationInputNotice::save(new DomainException($article)));
        test_assert_same('Review the publication plan again.',
            BlogPublicationInputNotice::save(new DomainException('Synthetic internal detail')));
        test_assert_same('Review the publication plan again. Correct the fields below, then check again.',
            BlogPublicationInputNotice::preview(new DomainException('Synthetic internal detail')));
    },
];
