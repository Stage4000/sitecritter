<?php

declare(strict_types=1);

require_once __DIR__ . '/SiteConnectionFixture.php';

/** Read-only administrator listings, including accounts past the first cursor. */
function staff_directory_fixture(): Tests\Support\SiteConnectionFixture
{
    $fixture = new Tests\Support\SiteConnectionFixture();
    $fixture->actor = 4;
    $pdo = $fixture->pdo;
    $pdo->exec(<<<'SQL'
        CREATE TABLE platform_owner(singleton INTEGER PRIMARY KEY, user_id INTEGER);
        CREATE TABLE platform_super_admin_grants(user_id INTEGER PRIMARY KEY);
        INSERT INTO platform_owner VALUES(1, 4);
        INSERT INTO platform_super_admin_grants VALUES(4), (8), (9);
        UPDATE users SET name='Alex Burke', email='alex@example.invalid' WHERE id=4;
        INSERT INTO users VALUES
            (6,NULL,'Sam 100%_!','sam+review@example.invalid',1),
            (7,NULL,'Sam 100AB!','sami@example.invalid',1),
            (8,NULL,'Priya Shah','priya@example.invalid',1),
            (9,NULL,'June & Team','team@example.invalid',0),
            (10,NULL,'Tom <West>','tom@example.invalid',0);
        INSERT INTO user_roles VALUES(6,2),(7,2),(8,2),(8,3),(9,2),(10,2);
        SQL);
    $person = $pdo->prepare('INSERT INTO users VALUES(?,NULL,?,?,1)');
    $role = $pdo->prepare('INSERT INTO user_roles VALUES(?,2)');
    for ($id = 11; $id <= 64; ++$id) {
        $person->execute([$id, "Office $id", "staff$id@example.invalid"]);
        $role->execute([$id]);
    }
    $pdo->exec('PRAGMA query_only=ON');
    return $fixture;
}
