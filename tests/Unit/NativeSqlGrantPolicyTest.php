<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/native/conditional-acceptance.php';
require_once dirname(__DIR__,2).'/native/sql-bridge.php';

/** @return list<string> */
function synthetic_native_grants(string $role): array
{
    $user=$role==='db'?'sitecritter_native':'sitecritter_admission';
    $grants=["GRANT USAGE ON *.* TO `$user`@`localhost` IDENTIFIED BY PASSWORD '*SYNTHETIC-NOT-A-CREDENTIAL'"];
    foreach (['services','customers','domains','websites','jobs','job_attempts','hosting_admission_fences','hosting_admission_acceptance'] as $table) {
        $privileges=$role==='db'&&$table==='hosting_admission_acceptance'?'SELECT, INSERT, UPDATE':($role==='db'&&$table==='hosting_admission_fences'?'SELECT, UPDATE':'SELECT');
        $grants[]="GRANT $privileges ON `synthetic_native` .`$table` TO `$user`@`localhost`";
    }
    return array_map(static fn(string $grant): string=>str_replace('` .`','`.`',$grant),$grants);
}
return [
    'Native SQL grants require separate read-only admission and acceptance-only publication tables' => static function(): void {
        foreach (['admission','db'] as $role) {
            SiteCritter\Native\NativeGrantPolicy::validate(synthetic_native_grants($role),['GRANT USAGE ON *.* TO PUBLIC'],'synthetic_native',$role==='db'?'sitecritter_native':'sitecritter_admission',$role);
        }
    },
    'Native SQL grants reject wide permissions grant options roles unknown schemas and extra data access' => static function(): void {
        foreach (["GRANT ALL PRIVILEGES ON `synthetic_native`.* TO `sitecritter_native`@`localhost`",
            "GRANT SELECT ON *.* TO `sitecritter_native`@`localhost`",
            "GRANT UPDATE ON `synthetic_native`.`services` TO `sitecritter_native`@`localhost`",
            "GRANT INSERT ON `synthetic_native`.`hosting_admission_fences` TO `sitecritter_native`@`localhost`",
            "GRANT SELECT ON `synthetic_native`.`users` TO `sitecritter_native`@`localhost`",
            "GRANT SELECT ON `other_schema`.`services` TO `sitecritter_native`@`localhost`",
            "GRANT SELECT ON `synthetic_native`.`services` TO `sitecritter_native`@`localhost` WITH GRANT OPTION",
            "GRANT `operator` TO `sitecritter_native`@`localhost`"] as $bad) {
            test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate([...synthetic_native_grants('db'),$bad],[],'synthetic_native','sitecritter_native','db'),RuntimeException::class);
        }
    },
    'Native SQL admission cannot inherit writer privileges and PUBLIC cannot broaden either role' => static function(): void {
        $bad="GRANT UPDATE ON `synthetic_native`.`hosting_admission_acceptance` TO `sitecritter_admission`@`localhost`";
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate([...synthetic_native_grants('admission'),$bad],[],'synthetic_native','sitecritter_admission','admission'),RuntimeException::class);
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate(synthetic_native_grants('db'),['GRANT SELECT ON *.* TO PUBLIC'],'synthetic_native','sitecritter_native','db'),RuntimeException::class);
    },
    'Native SQL missing table grants missing writer capability and unknown roles deny' => static function(): void {
        $missing=synthetic_native_grants('db');array_pop($missing);
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate($missing,[],'synthetic_native','sitecritter_native','db'),RuntimeException::class);
        test_assert_throws(static fn()=>SiteCritter\Native\NativeGrantPolicy::validate(synthetic_native_grants('admission'),[],'synthetic_native','sitecritter_admission','root'),RuntimeException::class);
    },
];
