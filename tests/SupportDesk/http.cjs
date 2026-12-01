const BOOTSTRAP="<?php\ndeclare(strict_types=1);\n$root=dirname(__DIR__);\nspl_autoload_register(function(string $c) use($root): void {\n if(str_starts_with($c,'App\\\\SupportDesk\\\\'))require $root.'/src/SupportDesk/'.substr($c,16).'.php';\n});\n$db=new PDO('sqlite:'.dirname(__DIR__).'/fixture.sqlite');\n$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);\nfunction csrf_token(): string {return $_SESSION['_csrf_token']??=bin2hex(random_bytes(32));}\nclass FixtureDb {public function __construct(private PDO $db){}public function pdo(): PDO{return $this->db;}}\nclass FixtureAuth {public function refreshUser(): ?array{return ['id'=>1];}}\nclass FixtureApp {public function __construct(private PDO $db){}public function db(): FixtureDb{return new FixtureDb($this->db);}public function auth(): FixtureAuth{return new FixtureAuth();}}\nreturn new FixtureApp($db);\n";
const SETUP="<?php\ndeclare(strict_types=1);\nrequire __DIR__.'/src/SupportDesk/Schema.php';\n$db=new PDO('sqlite:'.__DIR__.'/fixture.sqlite');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);\n$db->exec(\"CREATE TABLE users(id INTEGER PRIMARY KEY,is_active INTEGER NOT NULL,password_hash TEXT NOT NULL,name TEXT NOT NULL)\");\n$db->exec(\"INSERT INTO users VALUES(1,1,'fixture','Agent A'),(2,1,'fixture','Agent B'),(3,1,'fixture','In-house agent')\");\n$db->prepare('UPDATE users SET password_hash=? WHERE id=1')->execute([password_hash('synthetic-support-password',PASSWORD_DEFAULT)]);\n$db->exec('ALTER TABLE users ADD COLUMN customer_id BIGINT NULL;UPDATE users SET customer_id=CASE id WHEN 3 THEN NULL ELSE id END');\nApp\\SupportDesk\\Schema::install($db);\n$db->exec(\"INSERT INTO support_workspaces VALUES(1,1,'Client A',1,0),(2,2,'Client B',1,0),(3,NULL,'In house',1,0)\");\n$db->exec(\"INSERT INTO support_members VALUES(1,1,'manager',1),(2,2,'agent',1),(3,3,'agent',1)\");\n$db->exec(\"INSERT INTO support_sites VALUES(1,1,'site-a-0000000000001','Client A','https://client.example',1),(2,2,'site-b-0000000000001','Client B','https://other.example',1)\");\necho \"fixture seeded\\n\";\n";
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const os=require('node:os');
const {spawn,spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..'),fixture=fs.mkdtempSync(path.join(os.tmpdir(),'sc-support-'));
const php=process.env.SC_TEST_PHP||'php';
let server;
(async()=>{
 fs.cpSync(path.join(root,'src/SupportDesk'),path.join(fixture,'src/SupportDesk'),{recursive:true});
 fs.cpSync(path.join(root,'public/support-api.php'),path.join(fixture,'public/support-api.php'),{recursive:true});
 fs.mkdirSync(path.join(fixture,'bootstrap'),{recursive:true});
 fs.writeFileSync(path.join(fixture,'bootstrap/app.php'),BOOTSTRAP);
 fs.writeFileSync(path.join(fixture,'setup.php'),SETUP);
 const seed=spawnSync(php,[path.join(fixture,'setup.php')],{encoding:'utf8'});
 assert.equal(seed.status,0,seed.stderr);
 const port=Number(process.env.SC_SUPPORT_TEST_PORT||18769);
 server=spawn(php,['-d','session.save_path='+fixture,'-d','display_errors=0','-S','127.0.0.1:'+port,'-t',path.join(fixture,'public')],{env:{...process.env,SUPPORT_PUBLIC_ORIGIN:'https://support.example',SUPPORT_TRUSTED_DEVICES_ENABLED:'1'}});
 let log='';server.stderr.on('data',d=>log+=d);
 const base='http://127.0.0.1:'+port;
 for(let i=0;i<50;i++){
  if(server.exitCode!==null)throw Error('Fixture failed to start: '+log);
  try{const r=await fetch(base+'/support-api.php?workspace=1');if(r.ok)break}catch{}
  await new Promise(r=>setTimeout(r,100));
 }
 async function api(data,headers={}){
  const r=await fetch(base+'/support-api.php',{method:'POST',headers:{Origin:'https://support.example','Content-Type':'application/json',...headers},body:JSON.stringify(data)});
  return {status:r.status,body:await r.json()};
 }
 const capability='a'.repeat(64),data={action:'start',site:'site-a-0000000000001',capability,client_id:'http-creation-0001',subject:'Synthetic ticket',body:'Plain <script>text</script>'};
 let r=await api(data);assert.equal(r.status,201,JSON.stringify(r));const id=Number(r.body.id);
 assert.equal((await api(data)).body.id,id);
 assert.equal((await api({...data,body:'conflicting body'})).status,409);
 assert.equal((await api(data,{Origin:'https://evil.example'})).status,403);
 assert.equal((await api({...data,body:'x'.repeat(17000)})).status,413);
 r=await api({action:'visitor-history',workspace:1,conversation:id,capability});assert.equal(r.status,200);assert.equal(r.body.messages.length,1);
 assert.equal((await api({action:'visitor-history',workspace:2,conversation:id,capability})).status,404);
 assert.equal((await fetch(base+'/support-api.php?action=visitor-history&workspace=1')).status,401);
 let boot=await fetch(base+'/support-api.php?workspace=1');
 const cookie=boot.headers.get('set-cookie').split(';')[0],bootstrap=await boot.json();
 assert.equal(bootstrap.tickets.length,1);
 assert.deepEqual(bootstrap.workspaces.map(row=>Number(row.id)),[1]);
 assert.deepEqual(bootstrap.agents.map(row=>Number(row.id)),[1]);
 const reply={action:'send',workspace:1,conversation:id,client_id:'http-agent-reply-1',body:'Agent reply'};
 assert.equal((await api(reply,{Cookie:cookie})).status,403);
 r=await api(reply,{Cookie:cookie,'X-CSRF-Token':bootstrap.csrf,'X-Support-User':'1'});assert.equal(r.status,200,JSON.stringify(r));
 const duplicate=await api(reply,{Cookie:cookie,'X-CSRF-Token':bootstrap.csrf,'X-Support-User':'1'});assert.equal(duplicate.body.message_id,r.body.message_id);
 const note=await api({...reply,action:'note',client_id:'http-agent-note-01',body:'INTERNAL SECRET'},{Cookie:cookie,'X-CSRF-Token':bootstrap.csrf,'X-Support-User':'1'});assert.equal(note.status,200);
 r=await api({action:'visitor-history',workspace:1,conversation:id,capability});assert.equal(r.body.messages.length,2);assert.equal(JSON.stringify(r.body).includes('INTERNAL SECRET'),false);
 assert.equal((await fetch(base+'/support-api.php?workspace=2')).status,403);
 assert.equal((await api({...reply,client_id:'account-bound-001'},{Cookie:cookie,'X-CSRF-Token':bootstrap.csrf})).status,401);
 const remembered=await api({action:'remember',workspace:1,password:'synthetic-support-password'},{Cookie:cookie,'X-CSRF-Token':bootstrap.csrf,'X-Support-User':'1'});assert.equal(remembered.status,200);
 console.log('PASS: HTTP creation/retry, conflicting reuse, origin, size, capability isolation, CSRF, private-note denial, membership and remembered-device enrollment.');
})().catch(e=>{console.error(e);process.exitCode=1}).finally(()=>{
 if(server)server.kill('SIGTERM');
 setTimeout(()=>fs.rmSync(fixture,{recursive:true,force:true}),100);
});
