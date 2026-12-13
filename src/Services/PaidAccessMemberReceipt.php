<?php
declare(strict_types=1);
namespace App\Services;
use RuntimeException;
/**
     * A bounded structural receipt; private content and raw codes cannot be projected from stored JSON.
 * @phpstan-type MemberReceiptRow array{kind:string,id:int,generation:int,revision:int,expiresAt:?int,revokedAt:?int}
 * @phpstan-type MemberReceipt array{operation:string,action:string,memberId:int,createdAt:int,codeExpiresAt:?int,rows:list<MemberReceiptRow>}
 * @psalm-type MemberReceiptRow = array{kind:string,id:int,generation:int,revision:int,expiresAt:?int,revokedAt:?int}
 * @psalm-type MemberReceipt = array{operation:string,action:string,memberId:int,createdAt:int,codeExpiresAt:?int,rows:list<MemberReceiptRow>}
 */
final class PaidAccessMemberReceipt
{
    /**
     * @return MemberReceipt
     */
    public static function decode(string$json):array
    {
        if(strlen($json)>32768){throw new RuntimeException('Member receipt could not be verified.');}
        $value=json_decode($json,true,12,JSON_THROW_ON_ERROR);
        if(!is_array($value)){throw new RuntimeException('Member receipt could not be verified.');}
        $keys=array_keys($value);sort($keys);
        if($keys!==['action','codeExpiresAt','createdAt','memberId','operation','rows']||!is_string($value['operation'])||preg_match('/\A[a-f0-9]{32}\z/D',$value['operation'])!==1
            ||!is_string($value['action'])||!in_array($value['action'],['create_member','access','issue_code','revoke_member'],true)||!is_int($value['memberId'])||$value['memberId']<1
            ||!is_int($value['createdAt'])||$value['createdAt']<0||!is_array($value['rows'])||!array_is_list($value['rows'])||count($value['rows'])>50
            ||($value['codeExpiresAt']!==null&&(!is_int($value['codeExpiresAt'])||$value['codeExpiresAt']<1))){throw new RuntimeException('Member receipt could not be verified.');}
        if(($value['action']==='issue_code')!==($value['codeExpiresAt']!==null)||($value['action']!=='access'&&$value['rows']!==[])){throw new RuntimeException('Member receipt could not be verified.');}
        foreach($value['rows']as$row){
            if(!is_array($row)){throw new RuntimeException('Member receipt could not be verified.');}$keys=array_keys($row);sort($keys);
            if($keys!==['expiresAt','generation','id','kind','revision','revokedAt']||!is_string($row['kind'])||!in_array($row['kind'],['page','pdf'],true)
                ||!is_int($row['id'])||$row['id']<1||!is_int($row['generation'])||$row['generation']<($row['kind']==='page'?1:0)||$row['kind']==='pdf'&&$row['generation']!==0
                ||!is_int($row['revision'])||$row['revision']<1){throw new RuntimeException('Member receipt could not be verified.');}
            foreach(['expiresAt','revokedAt']as$field){if($row[$field]!==null&&(!is_int($row[$field])||$row[$field]<0)){throw new RuntimeException('Member receipt could not be verified.');}}
        }
        // The exact outer and nested key sets and field types are checked above.
        /** @var MemberReceipt $value */
        return$value;
    }
}
