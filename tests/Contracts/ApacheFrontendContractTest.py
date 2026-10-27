"""Pure proposed-contract oracle. NOT an Apache parser or production admission code.

No native modules, sockets, subprocesses, configuration files or host mutations.
Passing these cases proves only internal contract invariants, never deployment.
"""
import copy
import json
from pathlib import Path
import re
import unittest

ROOT=Path(__file__).resolve().parents[2]
CONTRACT=ROOT/'docs/contracts/apache-frontend-v1.json'
PHASES=['held','rendered','config-tested','selector-committed','reload-pending','observed','accepted']


def positive(value):return type(value) is int and 0<value<2**63


def reviewed_profile(value):
    """Changes to these source decisions require review, never enable a runtime."""
    try:
        return (type(value['version']) is int and value['version']==1
                and value['status']=='proposed-source-contract' and value['activation_enabled'] is False
                and value['executable_coordinator'] is False and type(value['architecture']['public_ingress_instances']) is int and value['architecture']['public_ingress_instances']==1
                and value['architecture']['ports']==[80,443]
                and value['architecture']['concurrent_legacy_listener'] is False
                and value['architecture']['legacy_unit_must_be_stopped_and_drained'] is True
                and value['architecture']['shared_mod_php_allowed'] is False
                and value['architecture']['new_public_ip_required'] is False
                and value['architecture']['reverse_proxy_layer_added'] is False
                and value['profile']['vhost_order']==['deny-default','exact-panel','exact-tenants']
                and value['profile']['wildcard_panel_alias_allowed'] is False
                and value['profile']['wildcard_tenant_alias_allowed'] is False
                and value['profile']['arbitrary_include_allowed'] is False
                and value['profile']['legacy_apache_env_or_sites_include_allowed'] is False
                and value['profile']['unknown_host_action']=='deny' and value['profile']['retired_host_action']=='deny'
                and value['withdrawal']['default_deny_never_removed'] is True
                and value['withdrawal']['active_file_unlink_is_withdrawal'] is False
                and value['admission']['frontend_proof_required_in_future_integration'] is True
                and value['admission']['existing_fpm_and_primary_checks_retained'] is True
                and value['admission']['client_generation_header_trusted'] is False
                and value['completion_states']['phases']==PHASES)
    except (KeyError,TypeError):return False


def hostname(value):
    if type(value) is not str or len(value)>253:return None
    value=value.lower()
    return value if re.fullmatch(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]',value) else None


def host_header(value,port):
    if type(value) is not str or not value or value.count(':')>1:return None
    name,sep,suffix=value.rpartition(':')
    if sep:
        if suffix!=str(port):return None
        return hostname(name)
    return hostname(value)


def route_oracle(contract,host,*,scheme='http',sni=None,panel='panel.control.invalid',tenants=None,retired=(),
                 native_accepted=False,legacy_drained=False,worker_generation=0,root_generation=0,
                 frontend_current=False,panel_php_current=False,panel_profile_current=False,fpm_current=False,primary_current=False,
                 job_id=0,attempt_id=0,client_generation_header=None):
    # The header is intentionally unused. Only a trusted server-set generation
    # and root proof can be compared by the future authorizer.
    if (not reviewed_profile(contract) or native_accepted is not True or legacy_drained is not True
            or scheme not in ('http','https')):return 'deny'
    name=host_header(host,80 if scheme=='http' else 443)
    if name is None or (scheme=='https' and hostname(sni)!=name) or name in retired:return 'deny'
    if name==panel:return 'panel' if panel_php_current is True and panel_profile_current is True else 'deny'
    if (frontend_current is not True or not positive(worker_generation) or worker_generation!=root_generation
            or not positive(root_generation)):return 'deny'
    tenant=(tenants or {}).get(name)
    if (tenant is None or tenant.get('mode')!='admission' or not positive(tenant.get('service_id'))
            or not positive(tenant.get('customer_id')) or fpm_current is not True or primary_current is not True
            or not positive(job_id) or not positive(attempt_id)):return 'deny'
    return 'tenant:'+str(tenant['service_id'])


EVIDENCE={
    'held':('authority_current','root_hold_retained','inputs_pinned'),
    'rendered':('authority_current','syntax_valid','module_inventory_valid','default_first','panel_exact_host'),
    'config-tested':('authority_current','immutable_generation_synced','owned_selector_unchanged'),
    'selector-committed':('authority_current','pending_durable'),
    'reload-pending':('authority_current','effective_profile_exact','worker_generation_observed','post_hold_requests_denied'),
    'observed':('authority_current','frontend_proof_fresh','all_bindings_match')
}


def next_phase(contract,phase,evidence):
    """Specification state transition only; performs no effects or publication."""
    if not reviewed_profile(contract):return 'uncertain'
    phases=contract['completion_states']['phases']
    if phase not in EVIDENCE:return 'uncertain' # No automatic recovery or rollback.
    if any(evidence.get(key) is not True for key in EVIDENCE[phase]):return 'uncertain'
    return phases[phases.index(phase)+1]


class ContractTest(unittest.TestCase):
    def setUp(self):
        self.contract=json.loads(CONTRACT.read_text())
        self.tenants={'site.customer.invalid':dict(service_id=1,customer_id=2,mode='admission')}
        self.proof=dict(native_accepted=True,legacy_drained=True,worker_generation=7,root_generation=7,
                        frontend_current=True,panel_php_current=True,panel_profile_current=True,fpm_current=True,primary_current=True,job_id=10,attempt_id=20)
    def route(self,host='site.customer.invalid',**changes):return route_oracle(self.contract,host,tenants=self.tenants,**dict(self.proof,**changes))
    def test_contract_is_a_disabled_proposal_and_has_no_runtime_coordinator(self):
        self.assertTrue(reviewed_profile(self.contract));self.assertFalse(self.contract['activation_enabled'])
        self.assertFalse(self.contract['executable_coordinator']);self.assertTrue(self.contract['profile']['paths_are_proposed_not_installed'])
        self.assertEqual('deny',route_oracle(self.contract,'site.customer.invalid',tenants=self.tenants))
    def test_exact_host_selects_panel_or_admitted_tenant_and_never_an_implicit_alias(self):
        self.assertEqual('panel',self.route('panel.control.invalid'));self.assertEqual('tenant:1',self.route())
        self.assertEqual('tenant:1',self.route('SITE.CUSTOMER.INVALID:80'))
        for name in ('other.customer.invalid','www.site.customer.invalid','control.invalid','panel.control.invalid.evil.invalid'):
            with self.subTest(name=name):self.assertEqual('deny',self.route(name))
    def test_unknown_missing_malformed_ip_and_wrong_port_cannot_fall_through_to_panel(self):
        for name in (None,'','127.0.0.1','[::1]','site.customer.invalid.','site.customer.invalid:81','site.customer.invalid:080',
                     'site.customer.invalid\r\nHost: panel.control.invalid',['site.customer.invalid','panel.control.invalid'],'panel.control.invalid:443'):
            with self.subTest(name=name):self.assertEqual('deny',self.route(name))
    def test_removal_of_the_last_tenant_does_not_promote_the_panel_to_default(self):
        self.tenants.clear()
        self.assertEqual('deny',self.route());self.assertEqual('deny',self.route('unknown.invalid'))
        self.assertEqual('panel',self.route('panel.control.invalid'))
    def test_retired_tombstone_denies_even_if_an_unreviewed_route_reappears(self):
        self.assertEqual('deny',self.route(retired=('site.customer.invalid',)))
        self.tenants['site.customer.invalid']=dict(service_id=3,customer_id=4,mode='admission')
        self.assertEqual('deny',self.route(retired=('site.customer.invalid',)))
    def test_held_and_retired_routes_never_read_customer_content(self):
        for mode in ('held','retired','missing','legacy-active'):
            self.tenants['site.customer.invalid']['mode']=mode
            self.assertEqual('deny',self.route())
    def test_old_worker_cannot_borrow_new_generation_even_with_spoofed_header(self):
        self.assertEqual('deny',self.route(worker_generation=6,client_generation_header='7'))
        self.assertEqual('deny',self.route(root_generation=8,client_generation_header='8'))
        self.assertEqual('tenant:1',self.route(client_generation_header='999999'))
    def test_existing_fpm_primary_and_frontend_checks_are_a_conjunction(self):
        for key in ('fpm_current','primary_current','frontend_current','legacy_drained','native_accepted'):
            with self.subTest(key=key):self.assertEqual('deny',self.route(**{key:False}))
        self.assertEqual('deny',self.route('panel.control.invalid',panel_php_current=False))
    def test_panel_repair_endpoint_is_independent_of_tenant_holds_but_not_its_own_profile(self):
        self.assertEqual('panel',self.route('panel.control.invalid',frontend_current=False,fpm_current=False,primary_current=False,
                                           worker_generation=6,root_generation=7))
        self.assertEqual('deny',self.route('panel.control.invalid',panel_profile_current=False))
        self.assertEqual('deny',self.route('site.customer.invalid',frontend_current=False))
        self.assertEqual('deny',self.route('retired.customer.invalid',frontend_current=False))
    def test_tls_requires_sni_host_agreement_and_never_uses_panel_fallback(self):
        self.assertEqual('tenant:1',self.route('site.customer.invalid:443',scheme='https',sni='site.customer.invalid'))
        self.assertEqual('panel',self.route('panel.control.invalid',scheme='https',sni='panel.control.invalid'))
        for sni in (None,'','unknown.invalid','panel.control.invalid','site.customer.invalid:443'):
            with self.subTest(sni=sni):self.assertEqual('deny',self.route(scheme='https',sni=sni))
        self.assertEqual('deny',self.route('panel.control.invalid',scheme='https',sni='site.customer.invalid'))
    def test_noncanonical_ids_and_generations_never_become_admission(self):
        for key in ('job_id','attempt_id','worker_generation','root_generation'):
            for value in (True,False,0,-1,1.0,'7',2**63):
                with self.subTest(key=key,value=value):self.assertEqual('deny',self.route(**{key:value}))
    def test_profile_deviations_require_review_instead_of_enabling_the_model(self):
        cases=[('activation_enabled',True),('version',True),('executable_coordinator',True)]
        for key,value in cases:
            candidate=copy.deepcopy(self.contract);candidate[key]=value;self.assertFalse(reviewed_profile(candidate))
        for section,key,value in (('architecture','shared_mod_php_allowed',True),('architecture','concurrent_legacy_listener',True),
                                  ('profile','vhost_order',['exact-panel','deny-default','exact-tenants']),('profile','wildcard_panel_alias_allowed',True),
                                  ('profile','legacy_apache_env_or_sites_include_allowed',True),('withdrawal','default_deny_never_removed',False),
                                  ('admission','frontend_proof_required_in_future_integration',False)):
            candidate=copy.deepcopy(self.contract);candidate[section][key]=value;self.assertFalse(reviewed_profile(candidate))
    def test_phase_progression_requires_each_observation_and_cannot_skip_reload(self):
        phases=self.contract['completion_states']['phases'];phase=phases[0]
        for expected in phases[1:]:
            evidence={key:True for key in EVIDENCE[phase]};self.assertEqual(expected,next_phase(self.contract,phase,evidence));phase=expected
        self.assertEqual('uncertain',next_phase(self.contract,'reload-pending',{'reload_exit_zero':True}))
    def test_changed_phase_order_or_enabled_contract_cannot_advance(self):
        evidence={key:True for requirements in EVIDENCE.values() for key in requirements}
        enabled=copy.deepcopy(self.contract);enabled['activation_enabled']=True
        self.assertEqual('uncertain',next_phase(enabled,'held',evidence))
        reordered=copy.deepcopy(self.contract);reordered['completion_states']['phases'][4:6]=['observed','reload-pending']
        self.assertEqual('uncertain',next_phase(reordered,'selector-committed',evidence))
    def test_every_missing_or_false_requirement_retains_uncertainty(self):
        for phase,requirements in EVIDENCE.items():
            for missing in requirements:
                evidence={key:True for key in requirements};evidence.pop(missing)
                self.assertEqual('uncertain',next_phase(self.contract,phase,evidence))
                evidence[missing]=1 # Truthy is insufficient for a confirmed proof.
                self.assertEqual('uncertain',next_phase(self.contract,phase,evidence))
    def test_uncertainty_and_completion_have_no_automatic_rollback_transition(self):
        for phase in ('uncertain','pending-unknown','accepted'):
            self.assertEqual('uncertain',next_phase(self.contract,phase,{key:True for requirements in EVIDENCE.values() for key in requirements}))
    def test_approval_contract_retains_inventory_epoch_renderer_and_retirement_bindings(self):
        fields=self.contract['rendering']['approval_fields']
        self.assertEqual(len(fields),len(set(fields)))
        self.assertTrue({'job_id','attempt_id','intent_epoch','global_inventory_sha256','panel_profile_sha256','renderer_bundle_sha256',
                         'candidate_manifest_sha256','retiring_hosts_sha256','prior_artifact_sha256'}<=set(fields))
        self.assertFalse(self.contract['rendering']['duplicate_renderer_implementation_allowed'])
        self.assertFalse(self.contract['rendering']['legacy_cli_accepted_as_root_renderer'])
        self.assertTrue(self.contract['rendering']['inventory_read_must_be_epoch_bracketed'])
    def test_no_owner_preference_is_invented_and_no_native_acceptance_is_claimed(self):
        self.assertEqual([],self.contract['completion_states']['owner_preference_decisions_required'])
        self.assertFalse(self.contract['completion_states']['fresh_server_acceptance_claimed'])


if __name__=='__main__':unittest.main(verbosity=2)
