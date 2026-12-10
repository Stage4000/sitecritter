<?php
declare(strict_types=1);
use App\Services\RawSiteBackupEnvelope;

/** @return array{array<string,int>,string,string,array<string,int|string>} */
function raw_envelope_fixture(string $suffix = 'first'): array
{
    $ids = ['customer_id'=>3,'service_id'=>9,'job_id'=>25,'attempt_id'=>31];
    $file = json_encode(['version'=>1,'scope'=>'raw_site_public_files_only','service_id'=>9,'customer_id'=>3,
        'entries'=>[['path'=>'relative-secret-site-' . $suffix . '.php','kind'=>'file','bytes'=>4]]], JSON_THROW_ON_ERROR);
    $sql = "CREATE TABLE fixture(id int);\n-- sql-secret-$suffix\n";
    return [$ids,$file,$sql,['scope'=>'raw_site_mariadb_base_tables','service_id'=>9,'customer_id'=>3,
        'tables'=>1,'bytes'=>strlen($sql),'sha256'=>hash('sha256',$sql)]];
}
function seal_raw_fixture(RawSiteBackupEnvelope $service, string $suffix='first'): array
{
    [$ids,$files,$sql,$receipt] = raw_envelope_fixture($suffix);
    return $service->seal($ids,$files,hash('sha256',$files),$sql,$receipt);
}
function raw_envelope_subject(): RawSiteBackupEnvelope
{
    return new RawSiteBackupEnvelope(str_repeat('V',32));
}
return [
    'Raw file and SQL artifacts are separately encrypted and returned byte-for-byte with the same job binding' => static function (): void {
        $s=raw_envelope_subject(); [$ids,$files,$sql,$receipt]=raw_envelope_fixture();
        $out=seal_raw_fixture($s);
        test_assert_same(hash('sha256',$out['bytes']),$out['sha256']);
        test_assert_same(false,str_contains($out['bytes'],'relative-secret-site'));
        test_assert_same(false,str_contains($out['bytes'],'sql-secret'));
        test_assert_same(['files'=>$files,'database'=>$sql,'database_receipt'=>$receipt],
            $s->inspect($ids,$out['bytes'],$out['sha256']));
        test_assert_same(false,hash_equals(seal_raw_fixture($s)['sha256'],$out['sha256']));
    },
    'Wrong customer, service, job or attempted replay to another attempt refuses decrypt output' => static function (): void {
        $s=raw_envelope_subject(); [$ids]=raw_envelope_fixture();$out=seal_raw_fixture($s);
        foreach (array_keys($ids) as $field) {
            $same=$ids;$same[$field]++;
            test_assert_throws(static fn()=> $s->inspect($same,$out['bytes'],$out['sha256']),RuntimeException::class,'invalid');
        }
    },
    'A separately sealed part cannot be spliced into another package with the same binding' => static function (): void {
        $s=raw_envelope_subject(); [$ids]=raw_envelope_fixture();
        $a=json_decode(seal_raw_fixture($s)['bytes'],true,12,JSON_THROW_ON_ERROR);
        $b=json_decode(seal_raw_fixture($s,'second')['bytes'],true,12,JSON_THROW_ON_ERROR);
        $a['database']=$b['database'];
        $mixed=json_encode($a,JSON_THROW_ON_ERROR);
        test_assert_throws(static fn()=> $s->inspect($ids,$mixed,hash('sha256',$mixed)),RuntimeException::class,'invalid');
    },
    'Modified ciphertext, wrong key and a mismatching durable digest are refused' => static function (): void {
        $s=raw_envelope_subject(); [$ids]=raw_envelope_fixture();$out=seal_raw_fixture($s);
        $bad=json_decode($out['bytes'],true,12,JSON_THROW_ON_ERROR);
        $bad['files']['tag']=base64_encode(str_repeat("\0",16));
        $modified=json_encode($bad,JSON_THROW_ON_ERROR);
        test_assert_throws(static fn()=> $s->inspect($ids,$modified,hash('sha256',$modified)),RuntimeException::class,'invalid');
        test_assert_throws(static fn()=> $s->inspect($ids,$out['bytes'],str_repeat('0',64)),RuntimeException::class,'invalid');
        $wrong=new RawSiteBackupEnvelope(str_repeat('W',32));
        test_assert_throws(static fn()=> $wrong->inspect($ids,$out['bytes'],$out['sha256']),RuntimeException::class,'invalid');
    },
    'Save refuses foreign, incomplete or modified source receipts' => static function (): void {
        $s=raw_envelope_subject(); [$ids,$file,$sql,$meta]=raw_envelope_fixture();
        foreach ([
            [$file, $sql, array_replace($meta,['customer_id'=>100])],
            [str_replace('"service_id":9','"service_id":7',$file),$sql,$meta],
            [$file,$sql.'modified',$meta],
            [$file,$sql,array_replace($meta,['tables'=>0])],
        ] as [$f,$d,$m]) {
            test_assert_throws(static fn()=> $s->seal($ids,$f,hash('sha256',$f),$d,$m),RuntimeException::class,'invalid');
        }
        test_assert_throws(static fn()=> $s->seal($ids,$file,str_repeat('0',64),$sql,$meta),RuntimeException::class,'invalid');
    },
    'Short or placeholder keys are not accepted for raw recovery' => static function (): void {
        test_assert_throws(static fn()=>new RawSiteBackupEnvelope('test'),RuntimeException::class,'dedicated');
        test_assert_throws(static fn()=>new RawSiteBackupEnvelope(str_repeat("\0",32)),RuntimeException::class,'dedicated');
    },
];
