<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use PDO;
use RuntimeException;

/** Direct, current customer authority shared by consent, cancellation and provisioning. */
final class TrialCustomerActor
{
    public static function require(Application $app, int $customerId, int $actorId, bool $lock): void
    {
        if (min($customerId,$actorId)<1 || !PlatformSuperAdmin::isDirectSession() || $app->auth()->inCustomerSupport()
            || PlatformSuperAdmin::id($_SESSION['auth_user_id']??null)!==$actorId) {
            throw new RuntimeException('An active direct customer account is required for trial enrollment.');
        }
        $pdo=$app->db()->pdo();
        if ($lock && (!$pdo->inTransaction() || $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql')) {
            throw new RuntimeException('Trial authority locks require an owned MySQL transaction.');
        }
        $suffix=$lock?' FOR UPDATE':'';
        $customer=$pdo->prepare("SELECT id FROM customers WHERE id=? AND status='active'".$suffix);
        $customer->execute([$customerId]);
        $user=$pdo->prepare('SELECT customer_id,is_active,auth_generation FROM users WHERE id=?'.$suffix);$user->execute([$actorId]);
        $actor=$user->fetch(PDO::FETCH_ASSOC);
        $roles=$pdo->prepare('SELECT r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?'.$suffix);
        $roles->execute([$actorId]);$names=$roles->fetchAll(PDO::FETCH_COLUMN);
        if ($customer->fetchColumn()===false || !is_array($actor) || (int)$actor['customer_id']!==$customerId
            || !in_array($actor['is_active'],[1,'1'],true)
            || (int) ($actor['auth_generation'] ?? -1) !== (int) ($_SESSION['auth_generation'] ?? 0)
            || !in_array('customer',$names,true) || in_array('admin',$names,true)) {
            throw new RuntimeException('An active direct customer account is required for trial enrollment.');
        }
    }
}
