"""Disabled complete-generation coordinator. No production composition or host proof.

Only constructor-injected owned stores, approval, parser/reload/observation adapters
can operate. Synthetic observations never produce admission evidence or activation.
"""
if __name__=='__main__':
    raise SystemExit(78)

import contextlib
import dataclasses
import hashlib
import os
from pathlib import Path
import stat
import frontend_transport as transport
import fpm_artifacts as artifacts

p=transport.p
ROOT='/etc/sitecritter/frontend'
GENERATIONS=ROOT+'/generations'
SELECTOR=ROOT+'/frontend.conf'


def canonical(value):return p.canonical(value).encode()
def digest(value):return hashlib.sha256(value).hexdigest()


class Unavailable:
    def __getattr__(self,name):raise p.Refused('frontend_generation_unavailable')


@dataclasses.dataclass(frozen=True)
class Owned:
    path: str
    raw: bytes
    identity: tuple


class Files(artifacts.Files):
    """Reuses no-follow owned-tree primitives. No adoption, repair or wildcard I/O.

    Selector replace/unlink rely on the shared global lease and trusted immutable
    ancestors: root components must cooperate with that lease. A hostile root can
    race rename/unlink; this interface does not claim a kernel inode-CAS primitive.
    """
    def snapshot(self,path,mode=0o644):
        raw=self.read(path,mode);parent=self.parent(path)
        try:
            value=os.stat(Path(path).name,dir_fd=parent,follow_symlinks=False)
            identity=(value.st_dev,value.st_ino,value.st_size,value.st_mtime_ns,value.st_ctime_ns)
            if self.read(path,mode)!=raw:raise p.Refused('frontend_file_changed')
            return Owned(path,raw,identity)
        finally:os.close(parent)
    def same(self,owned,mode=0o644):
        if type(owned) is not Owned or self.snapshot(owned.path,mode)!=owned:raise p.Refused('frontend_owned_file_changed')
    def directory(self,path):
        parent=self.parent(path)
        try:
            self.named_parent(path,parent);os.mkdir(Path(path).name,0o700,dir_fd=parent)
            child=os.open(Path(path).name,os.O_RDONLY|os.O_DIRECTORY|os.O_NOFOLLOW,dir_fd=parent)
            try:
                info=os.fstat(child)
                if info.st_uid!=self.owner or info.st_gid!=self.group or stat.S_IMODE(info.st_mode)!=0o700:raise p.Refused('frontend_directory_owner')
                os.fsync(child)
            finally:os.close(child)
            os.fsync(parent);self.named_parent(path,parent)
        finally:os.close(parent)
    def replace(self,previous,new):
        if previous.path!=SELECTOR or new.path.rsplit('/',1)[0]!=ROOT or not new.path.endswith('.pending'):raise p.Refused('frontend_selector_path')
        self.same(previous);self.same(new);parent=self.parent(SELECTOR)
        try:
            self.named_parent(SELECTOR,parent);self.same(previous);self.same(new)
            os.rename(Path(new.path).name,Path(SELECTOR).name,src_dir_fd=parent,dst_dir_fd=parent)
            os.fsync(parent);self.named_parent(SELECTOR,parent)
        finally:os.close(parent)
        result=self.snapshot(SELECTOR)
        if result.raw!=new.raw or result.identity[:2]!=new.identity[:2]:raise p.Refused('frontend_selector_unconfirmed')
        return result
    def remove(self,owned,mode=0o644):
        # No directory deletion: immutable manifests, floors/history and directories
        # remain. Only obsolete fragment bodies are physically retired.
        if not owned.path.startswith(GENERATIONS+'/') or not owned.path.endswith('.conf'):raise p.Refused('frontend_retirement_path')
        self.same(owned,mode);parent=self.parent(owned.path)
        try:self.named_parent(owned.path,parent);self.same(owned,mode);os.unlink(Path(owned.path).name,dir_fd=parent);os.fsync(parent);self.named_parent(owned.path,parent)
        finally:os.close(parent)


class Journal(p.Registry):
    """Durable global floor; every incomplete generation blocks automatic replay."""
    def __init__(self,directory,owner=0):
        first=not os.path.lexists(str(Path(directory)/'registry.sqlite'))
        super().__init__(directory,owner)
        try:
            if first:
                self.db.execute('BEGIN IMMEDIATE')
                self.db.execute('CREATE TABLE frontend(generation INTEGER PRIMARY KEY,service INTEGER NOT NULL,job INTEGER NOT NULL,attempt INTEGER NOT NULL,phase TEXT NOT NULL,record TEXT NOT NULL)')
                self.db.execute('CREATE TABLE frontend_floor(service INTEGER PRIMARY KEY,job INTEGER NOT NULL,attempt INTEGER NOT NULL)')
                self.db.execute('COMMIT')
            elif self.db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name IN ('frontend','frontend_floor') ORDER BY name").fetchall()!=[('frontend',),('frontend_floor',)]:raise p.ReconciliationRequired('frontend_journal_reconciliation')
        except BaseException:self.close();raise
    def rows(self):return self.db.execute('SELECT generation,service,job,attempt,phase,record FROM frontend ORDER BY generation').fetchall()
    def reserve(self,service,request,record):
        self.db.execute('BEGIN IMMEDIATE')
        try:
            if self.db.execute("SELECT 1 FROM frontend WHERE phase NOT IN ('disabled_observed','retired_disabled') LIMIT 1").fetchone():raise p.ReconciliationRequired('frontend_generation_uncertain')
            floor=self.db.execute('SELECT job,attempt FROM frontend_floor WHERE service=?',(service,)).fetchone()
            if floor and (request.job_id,request.attempt_id)<=floor:raise p.Refused('frontend_request_floor')
            generation=self.db.execute('SELECT COALESCE(MAX(generation),0)+1 FROM frontend').fetchone()[0]
            if not p.positive(generation):raise p.Refused('frontend_generation_overflow')
            self.db.execute('INSERT INTO frontend VALUES(?,?,?,?,?,?)',(generation,service,request.job_id,request.attempt_id,'held',p.canonical(record)))
            self.db.execute('INSERT OR REPLACE INTO frontend_floor VALUES(?,?,?)',(service,request.job_id,request.attempt_id))
            self.db.execute('COMMIT');return generation
        except BaseException:self.db.execute('ROLLBACK');raise
    def phase(self,generation,phase,record):
        q=self.db.execute('UPDATE frontend SET phase=?,record=? WHERE generation=?',(phase,p.canonical(record),generation))
        if q.rowcount!=1:raise p.Refused('frontend_journal_fence')


@dataclasses.dataclass(frozen=True)
class DisabledObservation:
    """Interface receipt only; NEVER live serving proof or admission acceptance."""
    generation: int
    manifest_sha256: str
    selector: Owned
    retired_generation: int|None=None


class Coordinator:
    def __init__(self,pipeline=None,journal=None,files=None,global_journal=None,approvals=None,backend=None,bootstrap=None,policy=None):
        self.pipeline=pipeline;self.journal=journal;self.files=files;self.global_journal=global_journal
        self.approvals=approvals if approvals is not None else Unavailable();self.backend=backend if backend is not None else Unavailable()
        self.bootstrap=bootstrap;self.policy=policy if policy is not None else Unavailable()
    def run(self,request,mode):
        self.policy.assert_enabled()
        if (type(self.pipeline) is not transport.Pipeline or type(self.journal) is not Journal or type(self.files) is not Files
                or self.global_journal is None or type(self.bootstrap) is not Owned or self.bootstrap.path!=SELECTOR
                or type(request) is not p.Request or mode not in ('start','stop')):raise p.Refused('frontend_composition')
        # Resolve read-only before lock; repeat under global lease, then acquire
        # every affected service lease in increasing ID order before journal writes.
        initial=self.pipeline.provider.collect(request,mode);authority=p.decode(initial.authority_json)
        with self.global_journal.lease(0),contextlib.ExitStack() as locks:
            self.global_journal.assert_clear()
            rows=self.journal.rows();retained=self.history(rows)
            affected=sorted({authority['service_id']}|{r['service_id'] for r in retained}|{r['service_id'] for r in p.decode(initial.inventory_json,8*1024*1024)})
            for sid in affected:locks.enter_context(self.global_journal.lease(sid))
            if self.pipeline.provider.collect(request,mode)!=initial:raise p.Refused('frontend_inputs_changed')
            previous=self.bootstrap if not rows else self.owned(p.decode(rows[-1][5].encode(),8*1024*1024)['selector'])
            self.files.same(previous)
            # Pure render/history/capacity validation precedes floor reservation;
            # failures here cannot strand an otherwise unchanged configuration.
            history=self.merge_history(retained,initial,mode)
            generation=rows[-1][0]+1 if rows else 1
            rendered=self.pipeline.render(request,mode,generation,retained=retained)
            context=p.decode(rendered.context_json);candidate=p.decode(rendered.candidate_json,8*1024*1024)
            directory=GENERATIONS+'/'+str(generation)
            if len(canonical(history))>32768 or any(not 0<len(text.encode())<=65536 for text in candidate['fragments'].values()):raise p.Refused('frontend_storage_capacity')
            preview=dict(version=1,generation=generation,context=context,history=history,fragments=[dict(path=directory+'/'+name,sha256=digest(text.encode())) for name,text in candidate['fragments'].items()])
            if len(canonical(preview))>65536:raise p.Refused('frontend_storage_capacity')
            record=dict(authority=authority,mode=mode,retained=retained,selector=self.serial(previous),context=context,history=history,candidate_sha256=candidate['sha256'])
            reserved=self.journal.reserve(authority['service_id'],request,record)
            if reserved!=generation:raise p.ReconciliationRequired('frontend_floor_changed')
            owned=[];manifest_owned=None
            try:
                self.global_journal.frontend_begin(generation)
                def current():
                    self.policy.assert_enabled();self.global_journal.assert_clear(frontend_generation=generation)
                    if self.pipeline.provider.collect(request,mode,frontend_generation=generation)!=initial:raise p.Refused('frontend_inputs_changed')
                    for item in owned:self.files.same(item)
                    if manifest_owned is not None:self.files.same(manifest_owned,0o600)
                    approval=self.approvals.read(authority['service_id'])
                    expected=dict(version=1,purpose='disabled-apache-generation',generation=generation,parent_generation=rows[-1][0] if rows else 0,
                        authority=authority,mode=mode,profile_sha256=context['profile_sha256'],bundle_sha256=context['bundle_sha256'],source_sha256=context['source_sha256'],
                        candidate_sha256=candidate['sha256'],inventory_sha256=context['inventory_sha256'],retained_sha256=digest(canonical(retained)),prior_selector_sha256=digest(previous.raw))
                    if type(approval) is not dict or canonical(approval)!=canonical(expected):raise p.Refused('frontend_generation_approval')
                current();directory=GENERATIONS+'/'+str(generation);self.journal.phase(generation,'writing',record)
                self.files.directory(directory);owned=[]
                for name,text in candidate['fragments'].items():
                    current();path=directory+'/'+name;self.files.write(path,text.encode(),0o644);owned.append(self.files.snapshot(path))
                manifest=dict(version=1,generation=generation,context=context,history=history,fragments=[dict(path=o.path,sha256=digest(o.raw)) for o in owned])
                if manifest!=preview:raise p.Refused('frontend_manifest_changed')
                raw=canonical(manifest);current();self.files.write(directory+'/manifest.json',raw,0o600);manifest_owned=self.files.snapshot(directory+'/manifest.json',0o600)
                record.update(manifest_sha256=digest(raw),manifest=self.serial(manifest_owned),fragments=[self.serial(o) for o in owned]);self.journal.phase(generation,'rendered',record)
                current();self.backend.config_test(manifest,tuple(owned));self.journal.phase(generation,'config-tested',record)
                current();self.files.same(previous)
                selector=''.join('Include "'+o.path+'"\n' for o in owned).encode();pending=ROOT+'/selector-'+str(generation)+'.pending'
                self.journal.phase(generation,'selector-pending',record);self.files.write(pending,selector,0o644)
                current();record['selector']=self.serial(self.files.replace(previous,self.files.snapshot(pending)));self.journal.phase(generation,'selector-committed',record)
                current();self.journal.phase(generation,'reload-pending',record);self.backend.reload(generation,digest(raw))
                current();observed=self.backend.observe_disabled(generation,digest(raw),self.owned(record['selector']))
                if observed!=DisabledObservation(generation,digest(raw),self.owned(record['selector'])):raise p.Refused('frontend_observation_unconfirmed')
                # A fake/synthetic observation receipt cannot mint Store proof.
                current();self.files.same(self.owned(record['selector']));self.journal.phase(generation,'disabled_observed',record);self.global_journal.frontend_clear(generation)
                return dict(generation=generation,manifest_sha256=digest(raw),activation_allowed=False,serving_proof=None)
            except BaseException:
                self.journal.phase(generation,'uncertain',record);raise
    @staticmethod
    def serial(owned):return dict(path=owned.path,raw=owned.raw.decode(),identity=list(owned.identity))
    @staticmethod
    def owned(value):return Owned(value['path'],value['raw'].encode(),tuple(value['identity']))
    @staticmethod
    def history(rows):
        if not rows:return []
        value=p.decode(rows[-1][5].encode(),8*1024*1024)
        # The journal is trusted private state, never import unowned application rows.
        return value.get('history',[])
    @staticmethod
    def merge_history(retained,inputs,mode):
        groups={r['service_id']:dict(r,hosts=list(r['hosts'])) for r in retained}
        for row in p.decode(inputs.inventory_json,8*1024*1024):
            sid=row['service_id'];cid=row['customer_id']
            if sid in groups and groups[sid]['customer_id']!=cid:raise p.Refused('frontend_retained_rebinding')
            group=groups.setdefault(sid,dict(service_id=sid,customer_id=cid,hosts=[]))
            if row['domain_name'] not in group['hosts']:group['hosts'].append(row['domain_name'])
        if len(groups)>64:raise p.Refused('frontend_history_limit')
        for group in groups.values():
            group['hosts'].sort()
            if len(group['hosts'])>100:raise p.Refused('frontend_history_limit')
        return [groups[sid] for sid in sorted(groups)]

    def retire(self,request,obsolete_generation):
        self.policy.assert_enabled()
        if (type(request) is not p.Request or not p.positive(obsolete_generation) or type(self.journal) is not Journal
                or type(self.files) is not Files or self.global_journal is None):raise p.Refused('frontend_composition')
        initial=self.pipeline.provider.collect(request,'stop');authority=p.decode(initial.authority_json)
        with self.global_journal.lease(0),contextlib.ExitStack() as locks:
            self.global_journal.assert_clear();rows=self.journal.rows()
            if not rows or rows[-1][4]!='disabled_observed' or rows[-1][0]<=obsolete_generation:raise p.Refused('frontend_retirement_state')
            latest=rows[-1];record=p.decode(latest[5].encode(),8*1024*1024)
            old=next((row for row in rows if row[0]==obsolete_generation),None)
            if old is None or old[4]!='disabled_observed' or record['mode']!='stop' or record['authority']!=authority:raise p.Refused('frontend_retirement_authority')
            for sid in sorted({authority['service_id']}|{r['service_id'] for r in record['history']}):locks.enter_context(self.global_journal.lease(sid))
            previous=p.decode(old[5].encode(),8*1024*1024)
            def current():
                self.policy.assert_enabled();self.global_journal.assert_clear(frontend_generation=latest[0])
                for body in (record,previous):
                    self.files.same(self.owned(body['manifest']),0o600)
                    if digest(self.owned(body['manifest']).raw)!=body['manifest_sha256']:raise p.Refused('frontend_manifest_changed')
                for item in record['fragments']:self.files.same(self.owned(item))
                if self.pipeline.provider.collect(request,'stop')!=initial:raise p.Refused('frontend_retirement_authority')
                self.files.same(self.owned(record['selector']))
                expected=dict(version=1,purpose='disabled-apache-retirement',generation=latest[0],obsolete_generation=obsolete_generation,
                    authority=authority,manifest_sha256=record['manifest_sha256'],obsolete_manifest_sha256=previous['manifest_sha256'])
                if canonical(self.approvals.read(authority['service_id']))!=canonical(expected):raise p.Refused('frontend_retirement_approval')
            current();self.global_journal.frontend_begin(latest[0]);self.journal.phase(latest[0],'retirement-pending',record)
            try:
                observed=self.backend.drain_disabled(latest[0],record['manifest_sha256'],self.owned(record['selector']),obsolete_generation)
                if observed!=DisabledObservation(latest[0],record['manifest_sha256'],self.owned(record['selector']),obsolete_generation):raise p.Refused('frontend_drain_unconfirmed')
                for item in previous['fragments']:
                    current();self.files.remove(self.owned(item))
                current();self.journal.phase(old[0],'retired_disabled',previous);self.journal.phase(latest[0],'disabled_observed',record);self.global_journal.frontend_clear(latest[0])
                return dict(retired_generation=obsolete_generation,activation_allowed=False,serving_proof=None)
            except BaseException:self.journal.phase(latest[0],'uncertain',record);raise
