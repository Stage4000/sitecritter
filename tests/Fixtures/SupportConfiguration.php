<?php
declare(strict_types=1);

// This fixture accepts only a generated private browser tree, never the app DB.
if (PHP_SAPI !== 'cli') {
    exit(2);
}
$directory = $argv[1] ?? '';
if (!is_dir($directory) || !is_file($directory.'/.support-browser-fixture')) {
    exit(2);
}
$db = new PDO('sqlite:'.$directory.'/fixture.sqlite',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$command = $argv[2] ?? '';
if ($command === 'prepare') {
    $origin = $argv[3] ?? '';
    if (!preg_match('#\Ahttps://localhost:[0-9]+\z#D',$origin)) {
        exit(2);
    }
    $db->exec("UPDATE support_members SET role='manager' WHERE workspace_id=2 AND user_id=2");
    $insert = $db->prepare('INSERT INTO support_sites VALUES(?,?,?,?,?,1)');
    $insert->execute([2,2,'config-foreign-site-0002','Foreign private widget','https://foreign.example']);
    $insert->execute([3,3,'config-inhouse-site-003','In-house private widget',$origin]);
} elseif ($command === 'actor') {
    $actor = $argv[3] ?? '';
    if (!in_array($actor,['1','2','3','4'],true)) { exit(2); }
    $db->prepare('UPDATE fixture_actor SET user_id=?')->execute([(int)$actor]);
} elseif ($command === 'disable') {
    $db->exec('UPDATE support_workspaces SET enabled=0 WHERE id=1');
} elseif ($command === 'ambiguous') {
    $db->exec("INSERT INTO support_workspaces VALUES(4,1,'Never expose this workspace choice',0,0);
        INSERT INTO support_members VALUES(4,1,'agent',1)");
} elseif ($command === 'agent') {
    $db->exec("UPDATE support_members SET role='agent' WHERE workspace_id=1 AND user_id=1");
} elseif ($command === 'second-manager') {
    $db->exec("INSERT INTO support_members VALUES(1,4,'manager',1)");
} elseif ($command === 'counts') {
    $operations = $db->query('SELECT user_id,operation_id,workspace_id FROM support_admin_operations ORDER BY created_at,operation_id')->fetchAll(PDO::FETCH_ASSOC);
    $events = $db->query('SELECT workspace_id,user_id,kind,version FROM support_admin_events ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $sites = $db->query('SELECT id,workspace_id,name,origin,enabled FROM support_sites ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    $members = $db->query('SELECT workspace_id,user_id,role,active FROM support_members ORDER BY workspace_id,user_id')->fetchAll(PDO::FETCH_ASSOC);
    $workspaces = $db->query('SELECT id,customer_id,name,enabled FROM support_workspaces ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode([
        'operations'=>$operations,'events'=>$events,'sites'=>$sites,'members'=>$members,'workspaces'=>$workspaces,
        'messages'=>(int)$db->query('SELECT COUNT(*) FROM support_messages')->fetchColumn(),
        'devices_revoked'=>(int)$db->query('SELECT COUNT(*) FROM support_devices WHERE revoked=1')->fetchColumn(),
    ],JSON_THROW_ON_ERROR);
} else {
    exit(2);
}
