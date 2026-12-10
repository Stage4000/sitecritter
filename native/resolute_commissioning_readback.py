"""Offline comparison of prospective Ubuntu 26.04 commissioning evidence.

Both inputs must come from independent, protected operator sources. This module
neither collects nor authenticates observations, issues runtime acceptance, or
starts anything. No installed service imports it.
"""
from hashlib import sha256
import re

from native import control_plane as control
from native import native_templates as templates


_PLAN = 'resolute-host-readback-plan'
_POSTBOOT = 'resolute-host-postboot-observation'
_PROFILE = {
    'appliance': 'ubuntu-26.04-amd64',
    'fpm': 'ubuntu-26.04-php8.5',
    'tls_observer': 'ubuntu-26.04-cpython3.14',
}
_SHARED = {'version', 'purpose', 'host_id', 'profiles', 'pins', 'identities'}
_PLAN_FIELDS = _SHARED | {'prior_boot_id'}
_OBSERVATION_FIELDS = _SHARED | {'boot_id', 'plan_sha256', 'listeners', 'unprivileged_port_start'}
_ROLES = {'worker', 'db', 'admission', 'frontend'}
_GROUPS = {'control', 'readiness', 'www_data'}
_TCP = {'family': 'inet4', 'address': '127.0.0.1', 'port': 991,
        'unit': 'sitecritter-native-admission.socket'}
_HEX = re.compile('[0-9a-f]{64}')
_UUID = re.compile('[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}')


class ReadbackMismatch(ValueError):
    """Short categorical reason only; never exposes input values."""


def _object(value, keys, reason):
    if type(value) is not dict or set(value) != set(keys):
        raise ReadbackMismatch(reason)
    return value


def _id(value):
    return type(value) is int and 0 < value <= 2**31 - 2


def _uuid(value):
    return (type(value) is str and _UUID.fullmatch(value) is not None
            and value != '00000000-0000-0000-0000-000000000000')


def _pin(value):
    return type(value) is str and _HEX.fullmatch(value) is not None and value != '0' * 64


def _pins(value):
    inventory = {
        'bundle': control.FILES,
        'dependencies': templates.candidate_dependencies(_PROFILE['appliance']),
        'installation': control.INSTALLATION,
        'database': {'admission', 'db', 'frontend'},
    }
    _object(value, {'config', *inventory}, 'pins')
    if not _pin(value['config']):
        raise ReadbackMismatch('config_pin')
    for name, keys in inventory.items():
        if not all(_pin(digest) for digest in _object(value[name], keys, name + '_inventory').values()):
            raise ReadbackMismatch(name + '_pin')


def _identities(value):
    _object(value, {'roles', 'groups'}, 'identities')
    roles = _object(value['roles'], _ROLES, 'roles')
    groups = _object(value['groups'], _GROUPS, 'groups')
    for role in roles.values():
        _object(role, {'uid', 'gid'}, 'role')
        if not _id(role['uid']) or not _id(role['gid']):
            raise ReadbackMismatch('role_identity')
    if len({role['uid'] for role in roles.values()}) != len(_ROLES):
        raise ReadbackMismatch('role_alias')
    combined = [role['gid'] for role in roles.values()] + list(groups.values())
    if not all(_id(gid) for gid in combined) or len(set(combined)) != len(combined):
        raise ReadbackMismatch('group_alias')


def _document(raw, fields, purpose):
    try:
        document = control.decode(raw)
    except (ValueError, UnicodeError, RecursionError, control.Unavailable):
        raise ReadbackMismatch('document') from None
    _object(document, fields, 'shape')
    if type(document['version']) is not int or document['version'] != 1 or document['purpose'] != purpose:
        raise ReadbackMismatch('purpose')
    if document['profiles'] != _PROFILE:
        raise ReadbackMismatch('profiles')
    if not _uuid(document['host_id']):
        raise ReadbackMismatch('host')
    _pins(document['pins'])
    _identities(document['identities'])
    return document


def check_postboot_readback(plan_raw, measured_raw):
    """Return no authority; raise when trusted supplied facts disagree."""
    plan = _document(plan_raw, _PLAN_FIELDS, _PLAN)
    facts = _document(measured_raw, _OBSERVATION_FIELDS, _POSTBOOT)
    if facts['plan_sha256'] != sha256(plan_raw).hexdigest():
        raise ReadbackMismatch('plan_binding')
    if facts['host_id'] != plan['host_id']:
        raise ReadbackMismatch('host_binding')
    old, current = plan['prior_boot_id'], facts['boot_id']
    if not _uuid(old) or not _uuid(current) or old == current:
        raise ReadbackMismatch('reboot')
    if plan['pins'] != facts['pins'] or plan['identities'] != facts['identities']:
        raise ReadbackMismatch('measured_drift')
    floor = facts['unprivileged_port_start']
    if type(floor) is not int or not 991 < floor <= 65535:
        raise ReadbackMismatch('port_floor')
    listeners = _object(facts['listeners'], {'control', 'admission'}, 'listeners')
    unix = _object(listeners['control'], {'family', 'path', 'uid', 'gid', 'mode', 'unit'}, 'control_listener')
    if (any(type(unix[k]) is not int for k in ('uid', 'gid', 'mode')) or unix != {
            'family': 'unix', 'path': control.CONTROL, 'uid': 0,
            'gid': plan['identities']['groups']['control'], 'mode': 0o660,
            'unit': 'sitecritter-native-control.socket'}):
        raise ReadbackMismatch('control_listener')
    tcp = _object(listeners['admission'], _TCP, 'admission_listener')
    if type(tcp['port']) is not int or tcp != _TCP:
        raise ReadbackMismatch('admission_listener')
