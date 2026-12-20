<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') { exit(1); }
require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/ForumPublicationFixture.php';

$fixture = new \Tests\Support\ForumPublicationFixture();
echo "{\"ready\":true}\n";
try {
    while (($line = fgets(STDIN)) !== false) {
        $input = json_decode($line, true, 32, JSON_THROW_ON_ERROR);
        $fixture->actor = array_key_exists('actor', $input) ? $input['actor'] : 1;
        if (!empty($input['seedMany'])) {
            $insert=$fixture->pdo->prepare('INSERT OR IGNORE INTO forum_threads(id,category_id,create_key,title,body_text,is_locked,revision) VALUES (?,30,?,?,?,0,1)');
            $count = isset($input['seedCount']) && is_int($input['seedCount']) ? min(80,max(1,$input['seedCount'])) : 27;
            for ($id=200;$id<200+$count;$id++) { $insert->execute([$id,str_pad(dechex($id),32,'0',STR_PAD_LEFT),'Paged discussion '.$id,'Saved opening '.$id]); }
        }
        if (!empty($input['publishPaginationFixture'])) {
            $fixture->actor = 1;
            $fixture->publish(range(200, 225)); // Disposable, synthetic publication only.
        }
        if (!empty($input['archiveOwnerCategories'])) {
            $fixture->pdo->exec('UPDATE forum_categories SET is_archived=1 WHERE website_id=20');
        }
        if (isset($input['fontPair'])) {
            $fixture->pdo->prepare('UPDATE websites SET theme_json=? WHERE id=20')
                ->execute([json_encode(['accent' => '#abc', 'font_pair' => $input['fontPair']], JSON_THROW_ON_ERROR)]);
        }
        if (isset($input['privateEdit'])) {
            $fixture->pdo->prepare('UPDATE forum_threads SET title=?,body_text=?,revision=revision+1 WHERE id=100')
                ->execute([$input['privateEdit']['title'],$input['privateEdit']['body']]);
        }
        if (isset($input['commitFault'])) { $fixture->pdo->commitFault=$input['commitFault']; }
        if (array_key_exists('held',$input)) { $fixture->pdo->prepare('UPDATE services SET status=? WHERE id=10')->execute([$input['held']?'suspended':'active']); }
        if (array_key_exists('enrolled',$input)) { $fixture->pdo->prepare('UPDATE websites SET builder_enrolled=? WHERE id=20')->execute([$input['enrolled']?1:0]); }
        $url=parse_url($input['path'] ?? '/services/10/forum/publication');
        parse_str($url['query'] ?? '',$query);
        parse_str($input['formEncoded'] ?? '',$body);
        [$status,$headers,$html]=$fixture->dispatch($input['method'] ?? 'GET',$url['path'],$body,$query);
        echo json_encode(['status'=>$status,'headers'=>$headers,'body'=>$html,
            'publications'=>$fixture->rows('forum_publications'),'audit'=>$fixture->rows('audit_logs'),
            'threads'=>$fixture->pdo->query('SELECT id,title,body_text,revision FROM forum_threads ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)],
            JSON_THROW_ON_ERROR)."\n";
    }
} finally { $fixture->close(); }
