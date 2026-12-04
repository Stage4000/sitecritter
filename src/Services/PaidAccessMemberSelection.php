<?php
declare(strict_types=1);
namespace App\Services;
use InvalidArgumentException;
final class PaidAccessMemberSelection
{
    public const LIMIT=50;
    /**
     * @param array<mixed> $changes
     * @return list<array{kind:string,id:int,generation:int,action:string,days:int,revision:?int}>
     */
    public static function normalize(array $changes,bool $allowEmpty=false):array
    {
        if(!array_is_list($changes)||count($changes)>self::LIMIT||(!$allowEmpty&&$changes===[])){throw new InvalidArgumentException('Choose between one and 50 access changes.');}
        $rows=[];$seen=[];
        foreach($changes as$change){
            if(!is_array($change)){throw new InvalidArgumentException('Choose valid page or PDF access changes.');}
            $keys=array_keys($change);sort($keys);if($keys!==['action','days','generation','id','kind','revision']){throw new InvalidArgumentException('Choose valid page or PDF access changes.');}
            if(!is_string($change['kind'])||!in_array($change['kind'],['page','pdf'],true)||!is_string($change['action'])||!in_array($change['action'],['grant','restore','revoke'],true)){throw new InvalidArgumentException('Choose valid page or PDF access changes.');}
            $id=self::integer($change['id'],1);$generation=self::integer($change['generation'],$change['kind']==='page'?1:0);$days=self::integer($change['days'],0);
            if($generation>4294967295||$change['kind']==='pdf'&&$generation!==0||!in_array($days,[0,7,30],true)||$change['action']==='revoke'&&$days!==0){throw new InvalidArgumentException('Choose an existing access duration and publication.');}
            $revision=$change['revision']===null?null:self::integer($change['revision'],1);
            if($revision!==null&&$revision>4294967295){throw new InvalidArgumentException('Review a valid access version.');}
            if(($change['action']==='grant')!==($revision===null)){throw new InvalidArgumentException('Review the saved access version before changing it.');}
            $key=$change['kind'].':'.$id.':'.$generation;if(isset($seen[$key])){throw new InvalidArgumentException('Choose each resource once.');}$seen[$key]=true;
            $rows[]=['kind'=>$change['kind'],'id'=>$id,'generation'=>$generation,'action'=>$change['action'],'days'=>$days,'revision'=>$revision];
        }
        usort($rows,static fn(array$a,array$b):int=>strcmp($a['kind'],$b['kind'])?:($a['id']<=>$b['id'])?:($a['generation']<=>$b['generation']));
        return$rows;
    }
    public static function integer(mixed$value,int$minimum):int
    {
        if(!is_int($value)&&(!is_string($value)||preg_match('/\A(?:0|[1-9][0-9]{0,18})\z/D',$value)!==1)){throw new InvalidArgumentException('Choose a valid saved item.');}
        $int=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$minimum]]);if($int===false){throw new InvalidArgumentException('Choose a valid saved item.');}return$int;
    }
    public static function search(mixed$value):string
    {
        if(!is_string($value)||strlen($value)>320||!mb_check_encoding($value,'UTF-8')||mb_strlen($value,'UTF-8')>80||preg_match('/[\x00-\x1f\x7f]/',$value)){throw new InvalidArgumentException('Search with up to 80 characters on one line.');}return$value;
    }
}
