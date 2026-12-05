<?php
declare(strict_types=1);
namespace App\Services;
use PDO;
use RuntimeException;
use Throwable;

/** Metadata, audit and receipt SQL only. Never owns files or publication effects. */
final class MediaDescriptionTransaction
{
    private const TABLES=['users','roles','user_roles','services','plans','websites','website_assets','audit_logs','website_media_description_operations'];
    /** @template T
     * @param callable(PDO,string):T $work
     * @return T
     */
    public static function run(PDO $pdo,callable $work):mixed
    {
        $driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($pdo->inTransaction() || !in_array($driver,['mysql','sqlite'],true) || $pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new RuntimeException('An owned transactional connection is required.');
        if(!$pdo->beginTransaction())throw new RuntimeException('Cannot begin media description operation.');
        try {
            $lock=$driver==='mysql'?' FOR UPDATE':'';
            foreach(self::TABLES as $table){$q=$pdo->query('SELECT * FROM '.$table.' LIMIT 0'.$lock);if($q===false)throw new RuntimeException('Media description storage unavailable.');$q->closeCursor();}
            if($driver==='mysql'){
                $q=$pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' AND TABLE_NAME IN ('.implode(',',array_fill(0,count(self::TABLES),'?')).')');$q->execute(self::TABLES);$engines=$q->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach(self::TABLES as $table)if(strtolower((string)($engines[$table]??''))!=='innodb')throw new RuntimeException('Transactional media description tables are required.');
            }
            $result=$work($pdo,$lock);if(!$pdo->commit())throw new RuntimeException('Media description commit could not be confirmed.');return $result;
        }catch(Throwable $error){self::rollback($pdo,$error);throw $error;}
    }
    private static function rollback(PDO $pdo,Throwable $error):void
    {
        if($pdo->inTransaction()){try{$rolledBack=$pdo->rollBack();}catch(Throwable){$rolledBack=false;}if(!$rolledBack)throw new RuntimeException('Media description rollback could not be confirmed.',0,$error);}
    }
}
