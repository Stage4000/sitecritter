<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit(1);
require dirname(__DIR__).'/bootstrap.php';
require_once dirname(__DIR__).'/Support/BlogApprovalFixture.php';
$f=new Tests\Support\BlogApprovalFixture();
try{
    if(!in_array('--empty',$argv,true)){
        $f->record('Garden %_! approval');$f->record('Due approval','2030-04-10T09:00','Workshop');
        $stale=$f->record('Earlier draft');$f->app->blog()->saveDraft(1,10,$stale,['title'=>'Newer <draft>','category'=>'Garden'],1,1);
        $cancelled=$f->record('Cancelled approval');$f->app->blog()->cancelPublicationPlan(1,10,$cancelled,1,1);
        $f->record('Selection recorded','2030-04-22T09:00','garden','selected');
        $f->record('Held approval','2030-04-21T09:00','Garden','needs_review');
    }
    echo json_encode(['ready'=>true,'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
    while(($line=fgets(STDIN))!==false){
        $input=json_decode($line,true,32,JSON_THROW_ON_ERROR);
        if(isset($input['control'])){
            switch($input['control']){
                case 'busy':for($n=1;$n<=55;$n++)$f->record('Extra approval '.$n);break;
                case 'foreign':$f->base->identity->current=['id'=>2,'customer_id'=>2,'name'=>'Other owner','roles'=>['customer']];break;
                case 'signed-out':$f->base->identity->current=null;break;
                case 'revoked':$f->pdo->exec('UPDATE websites SET builder_enrolled=0');break;
                default:throw new RuntimeException('Unknown synthetic control');
            }
            echo json_encode(['state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";continue;
        }
        if(($input['method']??'GET')!=='GET')throw new RuntimeException('Approval inbox must use GET only');
        echo json_encode(['response'=>$f->get($input['url']),'state'=>$f->state()],JSON_THROW_ON_ERROR)."\n";
    }
}finally{$f->close();}
