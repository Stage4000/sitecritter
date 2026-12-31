<?php
declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

final class FormsDeliveryService
{
    public function __construct(private readonly Application $app,private readonly ?FormsDeliveryTransport $transport = null) {}
    public function platformEnabled(): bool
    {
        if ($this->app->config('forms_delivery.enabled', false) !== true) {
            return false;
        }

        // Preserve local recording. Native sending without a bound identity
        // must stay visibly paused, including on an existing queued job.
        $config = (array) $this->app->config('forms_delivery', []);
        if (($config['transport'] ?? null) !== 'mail') {
            return ($config['transport'] ?? null) === 'log';
        }
        if (!is_string($config['from_address'] ?? null)) {
            return false;
        }
        $policy = new NativeMailAdmission((array) ($config['outbound'] ?? []));
        return $policy->configuredFor($config['from_address']);
    }

    public static function statusLabel(string $state): string
    {
        return match($state) {
            'disabled'=>'Email notifications were off', 'held'=>'Saved; email sending is paused',
            'queued'=>'Waiting to send', 'sending'=>'Email started; outcome not confirmed',
            'queue_stopped'=>'Email alert stopped; review the saved message',
            'queue_delayed'=>'Email alert has not started; review the saved message',
            'queue_waiting'=>'Email alert is waiting; review the saved message',
            'accepted'=>'Accepted by the mail system; inbox delivery not confirmed',
            'recorded'=>'Recorded locally only; no email sent', 'failed_preflight'=>'Not sent',
            'cancelled'=>'Email cancelled before sending', 'unknown'=>'Email outcome unknown; do not resend automatically',
            default=>'No email status recorded',
        };
    }
    // The log transport may run a job but cannot send a customer's email.
    // Keep worker eligibility separate from the status shown to the owner.
    private function mailEnabled(): bool
    {
        return $this->app->config('forms_delivery.transport') === 'mail' && $this->platformEnabled();
    }

    /** @param array<mixed> $settings */
    public static function inboxAlertStatus(array $settings): string
    {
        if (empty($settings['enabled'])) {
            return 'off';
        }
        if (!is_string($settings['recipient'] ?? null) || !FormsDeliveryTransport::validAddress($settings['recipient'])) {
            return 'address';
        }
        if (!empty($settings['hosting_hold']) || empty($settings['platform_enabled'])) {
            return 'paused';
        }
        return 'requested';
    }

    /** @return array<mixed> */
    public function settingsForCustomer(int $customerId,int $serviceId): array
    {
        $service=$this->owned($customerId,$serviceId);$website=$service['website'];
        $row=$this->row('SELECT * FROM form_delivery_settings WHERE website_id=:id',['id'=>(int)$website['id']]);
        $bound=$row!==false && (int)$row['service_id']===$serviceId && (int)$row['customer_id']===$customerId;
        return ['website_id'=>(int)$website['id'],'service_id'=>$serviceId,'customer_id'=>$customerId,'recipient'=>$bound?(string)$row['recipient']:'','enabled'=>$bound&&(int)$row['enabled']===1,
            'revision'=>(int)($row['revision']??0),'platform_enabled'=>$this->mailEnabled(),'hosting_hold'=>self::deliveryHeld($service),
            'service'=>['id'=>$serviceId,'name'=>(string)$service['name']], 'website'=>['id'=>(int)$website['id'],'name'=>(string)$website['name']],
            'canEdit'=>BuilderEnrollmentPolicy::allows($service)];
    }
    /** @param (callable():void)|null $authorize
     * @return array{revision:string,values:array{recipient:string,enabled:bool},sending_active:bool}
     */
    public function saveSettings(int $customerId,int $serviceId,string $recipient,bool $enabled,int $expectedRevision,?int $actor=null,?int $websiteIdentity=null,?callable $authorize=null): array
    {
        $recipient=trim($recipient);
        if ($expectedRevision < 0) {
            throw new DomainException('Invalid settings revision.');
        }
        if ($enabled && $recipient === '') {
            throw InvalidFormAlertRecipient::missing();
        }
        if ($recipient !== '' && !FormsDeliveryTransport::validAddress($recipient)) {
            throw InvalidFormAlertRecipient::invalid();
        }
        $scoped = $websiteIdentity !== null;
        if ($scoped && ($websiteIdentity < 1 || $actor === null || $actor < 1)) { throw new FormsSettingsAccessDenied('Email settings access changed.'); }
        $this->owned($customerId,$serviceId);
        return $this->transaction(function()use($customerId,$serviceId,$recipient,$enabled,$expectedRevision,$actor,$websiteIdentity,$authorize,$scoped):array {
            if ($scoped) {
                $pdo = $this->app->db()->pdo();
                try { PaidAccessActor::requireCurrent($pdo, (int)$actor, $customerId, $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''); }
                catch (DomainException $error) { throw new FormsSettingsAccessDenied('Email settings access changed.', 0, $error); }
                if ($authorize !== null) $authorize();
            }
            $site=$this->boundSite($customerId,$serviceId);
            if ($site === false) {
                if ($scoped) throw new FormsSettingsAccessDenied('Email settings access changed.');
                throw new DomainException('This website is not available to your account.');
            }
            if ($scoped && (int)$site['id'] !== $websiteIdentity) { throw new FormsSettingsAccessDenied('Email settings access changed.'); }
            $id=(int)$site['id'];$old=$this->row('SELECT * FROM form_delivery_settings WHERE website_id=:id',['id'=>$id],true);
            $currentRevision = (int)($old['revision']??0);
            $bound = $old === false || ((int)$old['service_id']===$serviceId && (int)$old['customer_id']===$customerId);
            $same = $bound && (string)($old['recipient']??'')===$recipient && ((int)($old['enabled']??0)===1)===$enabled;
            $sending = $this->mailEnabled() && !self::deliveryHeld($site);
            $current = ['revision'=>(string)$currentRevision,'values'=>['recipient'=>$bound?(string)($old['recipient']??''):'','enabled'=>$bound&&(int)($old['enabled']??0)===1],'sending_active'=>$sending];
            // Scoped HTTP repeats acknowledge existing values without cancelling newer alerts.
            // Internal callers retain their existing strict revision behavior.
            if ($scoped && $same && $expectedRevision <= $currentRevision) { return $current; }
            if ($currentRevision!==$expectedRevision || $expectedRevision>=PHP_INT_MAX-1) {
                if ($scoped) throw new FormsSettingsConflict($current);
                throw new FormDeliveryConflict('These settings changed. Reload them before saving.');
            }
            if ($same) { return $current; }
            if($old!==false){$this->execute('UPDATE form_delivery_settings SET service_id=:service,customer_id=:customer,recipient=:recipient,enabled=:enabled,revision=:revision,updated_at=NOW() WHERE website_id=:id',['service'=>$serviceId,'customer'=>$customerId,'recipient'=>$recipient,'enabled'=>$enabled?1:0,'revision'=>$expectedRevision+1,'id'=>$id]);}
            else{$this->execute('INSERT INTO form_delivery_settings(website_id,service_id,customer_id,recipient,enabled,revision,updated_at) VALUES(:id,:service,:customer,:recipient,:enabled,1,NOW())',['id'=>$id,'service'=>$serviceId,'customer'=>$customerId,'recipient'=>$recipient,'enabled'=>$enabled?1:0]);}
            $this->execute("UPDATE form_delivery_intents SET state='cancelled',updated_at=NOW() WHERE website_id=:id AND state IN ('queued','held','failed_preflight')",['id'=>$id]);
            $this->app->audit()->log($actor,'form.email_settings_saved','website',$id,['enabled'=>$enabled,'revision'=>$expectedRevision+1]);
            return ['revision'=>(string)($expectedRevision+1),'values'=>['recipient'=>$recipient,'enabled'=>$enabled],'sending_active'=>$sending];
        }, $scoped);
    }
    /** Called only inside receipt transaction; snapshots never use billing_email. */
    public function recordIntent(int $submissionId,int $websiteId,int $serviceId): void
    {
        if(!$this->app->db()->pdo()->inTransaction()){throw new RuntimeException('Receipt transaction required.');}
        $site=$this->row('SELECT w.id,s.id AS service_id,s.customer_id,s.status,s.parent_hold_service_id,s.suspension_reason FROM websites w INNER JOIN services s ON s.id=w.service_id WHERE w.id=:website AND s.id=:service',['website'=>$websiteId,'service'=>$serviceId],true);
        if($site===false){throw new RuntimeException('Website ownership changed.');}
        $settings=$this->row('SELECT * FROM form_delivery_settings WHERE website_id=:id',['id'=>$websiteId],true);
        $bound=$settings!==false && (int)$settings['service_id']===$serviceId && (int)$settings['customer_id']===(int)$site['customer_id'];
        $enabled=$bound && (int)$settings['enabled']===1;$recipient=$bound?(string)$settings['recipient']:'';
        $state=!$enabled?'disabled':(!FormsDeliveryTransport::validAddress($recipient)?'failed_preflight':($this->platformEnabled()&&!self::deliveryHeld($site)?'queued':'held'));
        $this->execute('INSERT INTO form_delivery_intents(submission_id,website_id,service_id,customer_id,recipient,config_revision,state,attempts,created_at,updated_at) VALUES(:submission,:website,:service,:customer,:recipient,:revision,:state,0,NOW(),NOW())',
            ['submission'=>$submissionId,'website'=>$websiteId,'service'=>$serviceId,'customer'=>(int)$site['customer_id'],'recipient'=>$recipient,'revision'=>(int)($settings['revision']??0),'state'=>$state]);
        $id=(int)$this->app->db()->pdo()->lastInsertId();
        if($state==='queued'){$this->enqueue($id);}
    }
    public function retryForCustomer(int $customerId,int $serviceId,int $submissionId,int $expectedRevision,?int $actor=null):void
    {
        $this->owned($customerId,$serviceId);
        $this->transaction(function()use($customerId,$serviceId,$submissionId,$expectedRevision,$actor):void {
            $site=$this->boundSite($customerId,$serviceId);if($site===false){throw new DomainException('This website is not available.');}
            $settings=$this->row('SELECT * FROM form_delivery_settings WHERE website_id=:id',['id'=>(int)$site['id']],true);
            if((int)($settings['revision']??0)!==$expectedRevision){throw new FormDeliveryConflict('Email settings changed. Reload this page.');}
            $intent=$this->row('SELECT * FROM form_delivery_intents WHERE submission_id=:submission AND website_id=:website AND service_id=:service AND customer_id=:customer',
                ['submission'=>$submissionId,'website'=>(int)$site['id'],'service'=>$serviceId,'customer'=>$customerId],true);
            if ($intent === false || self::deliveryHeld($site)
                || !$this->retryAllowed($intent, $settings === false ? [] : $settings)
                || $this->receiptForIntent($intent) === false) {
                throw new DomainException('This email cannot safely be retried.');
            }
            $this->execute("UPDATE form_delivery_intents SET state='queued',claim_token=NULL,updated_at=NOW() WHERE id=:id",['id'=>(int)$intent['id']]);$this->enqueue((int)$intent['id']);
            $this->app->audit()->log($actor,'form.email_retry_requested','website_form_submission',$submissionId,[]);
        });
    }
    /** @param array<mixed> $job */
    public function handle(array $job):void
    {
        $transport=$this->transport ?? new FormsDeliveryTransport((array)$this->app->config('forms_delivery',[]));
        $claim=$this->transaction(function()use($job,$transport):?array {
            $id=(int)($job['id']??0);$attempt=(int)($job['attempt_id']??0);
            $current=$this->row('SELECT j.*,a.id AS attempt_id,a.attempt_number,a.worker_name,a.payload_json AS attempt_payload,a.status AS attempt_status FROM jobs j INNER JOIN job_attempts a ON a.job_id=j.id WHERE j.id=:job AND a.id=:attempt',['job'=>$id,'attempt'=>$attempt],true);
            if($current===false || $current['type']!=='forms.deliver' || $current['status']!=='running' || $current['attempt_status']!=='running'
                || (int)$current['attempts']!==(int)$current['attempt_number'] || $current['reserved_by']!==$current['worker_name']
                || $current['payload_json']!==$current['attempt_payload'] || $current['payload_json']!==($job['payload_json']??null)
                || $current['reserved_by']!==($job['reserved_by']??null)){throw new RuntimeException('Email job claim is no longer current.');}
            $payload=json_decode((string)$current['payload_json'],true);
            if(!is_array($payload)||array_keys($payload)!==['intent_id']||!is_int($payload['intent_id'])||$payload['intent_id']<1){throw new RuntimeException('Email job binding is invalid.');}
            $preview=$this->row('SELECT * FROM form_delivery_intents WHERE id=:id AND job_id=:job',['id'=>$payload['intent_id'],'job'=>$id]);
            if($preview===false){throw new RuntimeException('Email intent does not match its job.');}
            // Consistent website/settings/intent order with settings saves and safe retries.
            $site=$this->boundSite((int)$preview['customer_id'],(int)$preview['service_id']);
            $settings=$this->row('SELECT * FROM form_delivery_settings WHERE website_id=:id',['id'=>(int)$preview['website_id']],true);
            $intent=$this->row('SELECT * FROM form_delivery_intents WHERE id=:id AND job_id=:job',['id'=>$payload['intent_id'],'job'=>$id],true);
            if($intent===false || $intent['website_id']!==$preview['website_id'] || $intent['customer_id']!==$preview['customer_id'] || $intent['service_id']!==$preview['service_id']){throw new RuntimeException('Email intent binding changed.');}
            if($intent['state']==='sending'){$this->state((int)$intent['id'],'unknown');return null;}
            if($intent['state']!=='queued'){return null;}
            $message=$this->receiptForIntent($intent);
            if($site===false || $message===false || !$this->settingsMatch($intent,$settings===false?[]:$settings)){$this->state((int)$intent['id'],'cancelled');return null;}
            if(!$this->platformEnabled() || self::deliveryHeld($site)){$this->state((int)$intent['id'],'held');return null;}
            if((int)$intent['attempts']>=3){$this->state((int)$intent['id'],'cancelled');return null;}
            try{$transport->preflight((string)$intent['recipient']);}catch(Throwable $error){$this->execute("UPDATE form_delivery_intents SET state='failed_preflight',attempts=attempts+1,updated_at=NOW() WHERE id=:id",['id'=>(int)$intent['id']]);return null;}
            $token=bin2hex(random_bytes(24));
            $update=$this->app->db()->pdo()->prepare("UPDATE form_delivery_intents SET state='sending',attempts=attempts+1,claim_token=:token,updated_at=NOW() WHERE id=:id AND state='queued'");$update->execute(['token'=>$token,'id'=>(int)$intent['id']]);
            if($update->rowCount()!==1){return null;}
            return ['id'=>(int)$intent['id'],'recipient'=>(string)$intent['recipient'],'token'=>$token,
                'body'=>FormsAlertMessage::body((string)$message['submitted_name'],(string)$message['submitted_email'],
                    (string)$message['submitted_phone'], (string)$message['submitted_message'],
                    is_string($message['choice_question']) ? $message['choice_question'] : null,
                    is_string($message['choice_answer']) ? $message['choice_answer'] : null)];
        });
        if($claim===null){return;}
        try {
            $outcome = $transport->send($claim['recipient'], $claim['body']);
            if (!in_array($outcome, ['recorded', 'accepted', 'failed_preflight'], true)) {
                $outcome = 'unknown';
            }
        } catch (Throwable) {
            $outcome = 'unknown';
        }
        // A crash/lost commit acknowledgement leaves sending or unknown, neither retryable.
        $this->transaction(function()use($claim,$outcome):void {
            $this->execute("UPDATE form_delivery_intents SET state=:state,updated_at=NOW() WHERE id=:id AND state='sending' AND claim_token=:token",['state'=>$outcome,'id'=>$claim['id'],'token'=>$claim['token']]);
        });
    }
    /** @param array<mixed> $intent
     * @return array<mixed>|false
     */
    private function receiptForIntent(array $intent): array|false
    {
        return $this->row(
            'SELECT m.submitted_name, m.submitted_email, m.submitted_phone, m.submitted_message, m.choice_question, m.choice_answer
             FROM website_form_submissions m
             LEFT JOIN website_pages p ON p.id = m.page_id AND p.website_id = m.website_id
             INNER JOIN websites w ON w.id = m.website_id
             INNER JOIN services s ON s.id = w.service_id
             WHERE m.id = :submission AND w.id = :website AND s.id = :service AND s.customer_id = :customer
               AND ' . FormService::RECEIPT_SCOPE,
            ['submission' => (int) $intent['submission_id'], 'website' => (int) $intent['website_id'],
                'service' => (int) $intent['service_id'], 'customer' => (int) $intent['customer_id']]
        );
    }

    /** @param array<mixed> $intent
     * @param array<mixed> $settings
     */
    public function retryAllowed(array $intent,array $settings):bool
    {
        return $this->retryBlockReason($intent, $settings) === null;
    }

    /** @param array<mixed> $intent
     * @param array<mixed> $settings
     * @return 'unsafe_outcome'|'attempt_limit'|'sending_paused'|'settings_changed'|null
     */
    public function retryBlockReason(array $intent, array $settings): ?string
    {
        if (!in_array($intent['state'] ?? null, ['held','failed_preflight'], true)) {
            return 'unsafe_outcome';
        }
        if ((int) ($intent['attempts'] ?? 3) >= 3) {
            return 'attempt_limit';
        }
        // Recording a customer retry locally would consume a held alert
        // without a delivery opportunity, leaving no future safe retry.
        if (!$this->mailEnabled() || ($settings['hosting_hold'] ?? false) === true) {
            return 'sending_paused';
        }
        return $this->settingsMatch($intent, $settings) ? null : 'settings_changed';
    }
    /** @param array<mixed> $intent
     * @param array<mixed> $settings
     */
    private function settingsMatch(array $intent,array $settings):bool
    {
        return is_string($intent['recipient'] ?? null) && (int)($settings['enabled']??0)===1 && (int)($settings['service_id']??0)===(int)($intent['service_id']??-1)
            && (int)($settings['customer_id']??0)===(int)($intent['customer_id']??-1) && (int)($settings['revision']??0)===(int)$intent['config_revision']
            && ($settings['recipient']??null)===$intent['recipient'] && FormsDeliveryTransport::validAddress($intent['recipient']);
    }
    /** @return array<mixed> */
    private function owned(int $customer,int $service):array
    {
        $row=$customer>0&&$service>0?$this->app->services()->forCustomer($customer,$service):null;
        if($row===null||($row['service_type']??null)!=='website_hosting'||!is_array($row['website']??null)){throw new DomainException('This website is not available to your account.');}return $row;
    }
    /** @return array<mixed>|false */
    private function boundSite(int $customer,int $service):array|false
    {
        return $this->row("SELECT w.id,s.status,s.parent_hold_service_id,s.suspension_reason FROM websites w INNER JOIN services s ON s.id=w.service_id WHERE s.id=:service AND s.customer_id=:customer AND s.service_type='website_hosting'",['service'=>$service,'customer'=>$customer],true);
    }
    /** @param array<mixed> $site */
    private static function deliveryHeld(array $site): bool
    {
        /** @var mixed $reason */
        $reason = $site['suspension_reason'] ?? null;
        return !empty($site['parent_hold_service_id'])
            || ($reason !== null && (!is_string($reason) || trim($reason) !== ''))
            || in_array($site['status'] ?? null, ['suspending','suspended','on_hold','reactivating'], true);
    }

    private function enqueue(int $intent):void
    {
        $id=$this->app->queue()->dispatch('forms.deliver',['intent_id'=>$intent]);
        $this->execute('UPDATE jobs SET max_attempts=1 WHERE id=:id',['id'=>$id]);
        $this->execute('UPDATE form_delivery_intents SET job_id=:job WHERE id=:id',['job'=>$id,'id'=>$intent]);
    }
    private function state(int $id,string $state):void{$this->execute('UPDATE form_delivery_intents SET state=:state,updated_at=NOW() WHERE id=:id',['state'=>$state,'id'=>$id]);}
    /** @template T
     * @param callable():T $work
     * @return T
     */
    private function transaction(callable $work,bool $actorProfile=false):mixed
    {
        try{return FormSubmissionTransaction::run($this->app->db()->pdo(),$work,inboxChange:$actorProfile);}catch(RuntimeException $error){$cause=$error->getPrevious();if($cause instanceof DomainException||$cause instanceof FormDeliveryConflict){throw $cause;}throw $error;}
    }
    /** @param array<string,int|string> $params
     * @return array<mixed>|false
     */
    private function row(string $sql,array $params,bool $lock=false):array|false
    {
        $pdo=$this->app->db()->pdo();$q=$pdo->prepare($sql.($lock&&$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''));$q->execute($params);return $q->fetch(PDO::FETCH_ASSOC);
    }
    /** @param array<string,int|string> $params */
    private function execute(string $sql,array $params):void{$q=$this->app->db()->pdo()->prepare($sql);$q->execute($params);}
}
