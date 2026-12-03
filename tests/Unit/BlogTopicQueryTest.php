<?php
declare(strict_types=1);

use App\Services\BlogTopicQuery;

return [
    'topic navigation distinguishes all drafts unclassified and exact byte labels' => static function (): void {
        $all = BlogTopicQuery::fromInput([]);
        test_assert_same(null, $all->topic);
        test_assert_same(false, $all->unclassified);
        test_assert_same([], $all->values());
        $empty = BlogTopicQuery::fromInput(['unclassified'=>'1', 'q'=>'  0  ']);
        test_assert_same(true, $empty->unclassified);
        test_assert_same('0', $empty->title);
        test_assert_same('Café & Garden', BlogTopicQuery::fromInput(['topic'=>'Café & Garden'])->topic);
        test_assert_throws(fn()=>BlogTopicQuery::fromInput(['topic'=>'Garden', 'unclassified'=>'1']), DomainException::class);
        test_assert_throws(fn()=>BlogTopicQuery::fromInput(['unclassified'=>true]), DomainException::class);
    },
    'topics accept exact Unicode byte boundaries without trimming or case folding' => static function (): void {
        test_assert_same(str_repeat('é', 40), BlogTopicQuery::label(str_repeat('é', 40)));
        test_assert_same('0', BlogTopicQuery::label('0'));
        test_assert_same('Garden', BlogTopicQuery::label('Garden'));
        test_assert_same('garden', BlogTopicQuery::label('garden'));
        foreach ([str_repeat('é', 41), '', ' Garden', 'Garden ', "Two\nLines", "Tab\tTopic", "Bad\x7f", "\xff", ['Garden'], 1] as $bad) {
            test_assert_throws(fn()=>BlogTopicQuery::label($bad), DomainException::class);
        }
    },
    'saved legacy topics remain navigable without permitting new control-byte labels' => static function (): void {
        foreach (["Garden\tTips", "Garden\nTips", "Garden\rTips"] as $saved) {
            test_assert_same($saved, BlogTopicQuery::fromInput(['topic'=>$saved])->topic);
            $cursor = strtoupper(bin2hex($saved));
            test_assert_same($saved, BlogTopicQuery::decodeTopicCursor($cursor));
            test_assert_same($cursor, BlogTopicQuery::fromInput(['topic_after'=>$cursor])->topicAfter);
            test_assert_throws(fn()=>BlogTopicQuery::destination('assign',$saved), DomainException::class);
        }
        foreach (["\tGarden", "Garden\n", "Bad\x00Topic", "Bad\x0BTopic", str_repeat('A',81), "\xff"] as $bad) {
            test_assert_throws(fn()=>BlogTopicQuery::fromInput(['topic'=>$bad]), DomainException::class);
            test_assert_throws(fn()=>BlogTopicQuery::decodeTopicCursor(strtoupper(bin2hex($bad))), DomainException::class);
        }
    },
    'removing a topic is explicit and refuses conflicting new text' => static function (): void {
        test_assert_same('', BlogTopicQuery::destination('clear', ''));
        test_assert_same('', BlogTopicQuery::destination('clear', null));
        test_assert_same('New topic', BlogTopicQuery::destination('assign', 'New topic'));
        foreach ([['clear','Garden'], ['assign',''], ['assign',null], ['unknown','Garden'], [null,'Garden'], [['clear'],'']] as [$action,$label]) {
            test_assert_throws(fn()=>BlogTopicQuery::destination($action,$label), DomainException::class);
        }
    },
    'topic batch selections are positive unique bounded and canonical regardless of submitted order' => static function (): void {
        test_assert_same([1,2,3], BlogTopicQuery::selection(['3',1,'2']));
        test_assert_same(range(1,20), BlogTopicQuery::selection(array_reverse(range(1,20))));
        foreach ([[],range(1,21),[1,'1'],[0],[-1],['1.0'],['1e2'],[['1']],[PHP_INT_MAX.'0']] as $bad) {
            test_assert_throws(fn()=>BlogTopicQuery::selection($bad), DomainException::class);
        }
    },
    'topic directory cursors round trip exact bytes and reject alternative encodings' => static function (): void {
        foreach (['Café','café','0','Coast & Garden',str_repeat('界',26)] as $label) {
            $cursor = BlogTopicQuery::topicCursor($label);
            test_assert_same($label, BlogTopicQuery::decodeTopicCursor($cursor));
            test_assert_same($cursor, BlogTopicQuery::fromInput(['topic_after'=>$cursor])->topicAfter);
        }
        foreach (['', 'a1', 'A', 'GG', 'FF', '20', '09', '0A', str_repeat('41',81), ['41'], 41] as $bad) {
            test_assert_throws(fn()=>BlogTopicQuery::decodeTopicCursor($bad), DomainException::class);
        }
    },
    'topic paging and title filters reject nested malformed and overlong values' => static function (): void {
        $query = BlogTopicQuery::fromInput(['q'=>'%_!', 'before'=>'42']);
        test_assert_same('%_!', $query->title);
        test_assert_same(42, $query->before);
        foreach ([['before'=>'0'],['before'=>['1']],['q'=>str_repeat('界',81)],['q'=>"Two\nLines"],['q'=>['term']],['topic'=>['label']],['topic_after'=>['41']]] as $bad) {
            test_assert_throws(fn()=>BlogTopicQuery::fromInput($bad), DomainException::class);
        }
    },
    'topic navigation whitelists fields and preserves exact text zero and independent cursors' => static function (): void {
        $query = BlogTopicQuery::fromInput(['topic'=>'Coast & Garden', 'q'=>'0', 'before'=>'123', 'topic_after'=>'47617264656E']);
        $url = $query->url(10);
        test_assert_true(str_starts_with($url, '/services/10/articles/topics?'));
        parse_str((string)parse_url($url, PHP_URL_QUERY), $values);
        test_assert_same('Coast & Garden', $values['topic']);
        test_assert_same('0', $values['q']);
        test_assert_same('123', $values['before']);
        test_assert_same('47617264656E', $values['topic_after']);
        $next = $query->values(['topic'=>null, 'unclassified'=>'1', 'before'=>null]);
        test_assert_same('1', $next['unclassified']);
        test_assert_true(!isset($next['topic']) && !isset($next['before']));
        test_assert_throws(fn()=>$query->url(10,['return_url'=>'https://foreign.invalid']), DomainException::class);
    },
];
