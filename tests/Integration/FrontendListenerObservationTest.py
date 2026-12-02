"""Actual owned kernel sockets plus explicit parser/race fakes; no host activation.

Protocol names are profile labels, not HTTP/TLS acceptance. The kernel cases use
this unprivileged Python process, never substitute it for an accepted Apache/FPM
appliance. No protected listener, account, config or production service is changed.
"""
import contextlib
import dataclasses
import hashlib
import json
import os
from pathlib import Path
import socket
import struct
import subprocess
import sys
import unittest
from unittest import mock

sys.dont_write_bytecode = True
REPO = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(REPO / 'native'))
import frontend_listener_observation as observation
import frontend_serving_v2 as serving


H = 'a' * 64
PROCESS = observation.Process(7000, 1234, 0, 42, H, H)
ROWS = (observation.Listener('127.0.0.1', 8081, 100, 0), observation.Listener('127.0.0.1', 8443, 200, 0))


def expected(process=PROCESS, rows=ROWS):
    identity = {key: getattr(process, key) for key in ('pid', 'started_ticks', 'uid', 'executable_sha256', 'argv_sha256')}
    identity['config_sha256'] = H  # Checked by the separate full-profile scope.
    endpoints = [dict(address=row.address, port=row.port, protocol=protocol, namespace_inode=process.namespace_inode,
                      owner_pid=process.pid, owner_started_ticks=process.started_ticks)
                 for row, protocol in zip(rows, ('http', 'https'))]
    return identity, endpoints


def table(address='127.0.0.1', state='0A', uid='0', inode='100'):
    family = socket.AF_INET6 if ':' in address else socket.AF_INET
    packed = socket.inet_pton(family, address)
    encoded = ''.join(f'{struct.unpack("=I", packed[index:index + 4])[0]:08X}' for index in range(0, len(packed), 4))
    return ('sl local_address rem_address st tx_queue rx_queue tr tm->when retrnsmt uid timeout inode\n'
            f'0: {encoded}:1F91 {"0" * len(encoded)}:0000 {state} 00000000:00000000 00:00000000 00000000 {uid} 0 {inode}\n').encode()


class Clock:
    def __init__(self, end=101, boot='boot'):
        self.samples = iter([('boot', 100), (boot, end)])

    def sample(self):
        return next(self.samples)


class Entry:
    def __init__(self):
        self.processes = [PROCESS, PROCESS]
        self.tables = [ROWS, ROWS]
        self.fds = [frozenset((100, 200))] * 3

    def process(self):
        return self.processes.pop(0)

    def listeners(self):
        return self.tables.pop(0)

    def sockets(self):
        return self.fds.pop(0)


class Proc:
    def __init__(self, entry):
        self.entry = entry

    @contextlib.contextmanager
    def open(self, pid):
        yield self.entry


class ContractTests(unittest.TestCase):
    def run_observation(self, entry=None, clock=None, inputs=None):
        return observation.ListenerObservation(Proc(entry or Entry()), clock or Clock()).observe(*(inputs or expected()))

    def test_kernel_address_words_cover_ipv4_ipv6_and_mapped_addresses(self):
        for address in ('127.0.0.1', '0.0.0.0', '::1', '::', '2001:db8::1234', '::ffff:127.0.0.1'):
            family = socket.AF_INET6 if ':' in address else socket.AF_INET
            with self.subTest(address=address):
                self.assertEqual((observation.Listener(address, 8081, 100, 0),), observation.tcp_table(table(address), family))

    def test_non_listening_connections_do_not_require_listening_inode_fields(self):
        self.assertEqual((), observation.tcp_table(table(state='06', inode='0'), socket.AF_INET))

    def test_connected_inode_inventory_includes_live_sessions_and_ignores_closed_timewait(self):
        for address in ('127.0.0.1','::1','::ffff:127.0.0.1'):
            family=socket.AF_INET6 if ':' in address else socket.AF_INET
            self.assertEqual((observation.Listener(address,8081,123,0),),
                             observation.tcp_table(table(address,state='01',inode='123'),family,include_connected=True))
        self.assertEqual((),observation.tcp_table(table(state='06',inode='0'),socket.AF_INET,include_connected=True))
        self.assertEqual((),observation.tcp_table(table(state='01',inode='123'),socket.AF_INET))

    def test_connected_inventory_refuses_partial_unknown_or_zero_listening_inode_rows(self):
        for raw in [table(state='FF'),table(inode='0'),table(state='01').rsplit(b' ',1)[0]+b'\n']:
            with self.subTest(raw=raw),self.assertRaises(observation.admission.Denied):
                observation.tcp_table(raw,socket.AF_INET,include_connected=True)

    def test_malformed_and_unbounded_tables_refuse(self):
        cases = [b'', b'wrong header\n', table(inode='0'), table(inode='-1'), table(uid='-1'), table().replace(b'0A', b'ZZ'),
                 table().replace(b'0100007F:', b'NOTHEX00:'), b'x' * (observation.MAX_TABLE + 1)]
        for raw in cases:
            with self.subTest(raw=raw[:60]), self.assertRaises(observation.admission.Denied):
                observation.tcp_table(raw, socket.AF_INET)

    def test_profile_labels_and_kernel_owner_measurements_have_v2_scope_shape(self):
        result = self.run_observation()
        self.assertEqual({'started_ns', 'completed_ns', 'facts'}, set(result))
        self.assertEqual(expected()[1], result['facts'])
        self.assertEqual(100, result['started_ns'])
        self.assertEqual(101, result['completed_ns'])

    def test_extra_master_listener_on_an_unconfigured_port_refuses(self):
        entry = Entry(); entry.tables[0] += (observation.Listener('127.0.0.1', 9000, 300, 0),)
        entry.fds[0] |= {300}
        with self.assertRaisesRegex(observation.admission.Denied, 'ownership'):
            self.run_observation(entry)

    def test_same_port_foreign_address_and_duplicate_reuseport_refuse(self):
        for address in ('127.0.0.1', '127.0.0.2', '::'):
            entry = Entry(); entry.tables[0] += (observation.Listener(address, 8081, 300, 0),)
            with self.subTest(address=address), self.assertRaisesRegex(observation.admission.Denied, 'ownership'):
                self.run_observation(entry)

    def test_missing_descriptor_wrong_uid_and_missing_socket_refuse(self):
        for defect in ('descriptor', 'uid', 'socket'):
            entry = Entry()
            if defect == 'descriptor': entry.fds[0] = frozenset((100,))
            if defect == 'uid': entry.tables[0] = (dataclasses.replace(ROWS[0], uid=33), ROWS[1])
            if defect == 'socket': entry.tables[0] = ROWS[:1]
            with self.subTest(defect=defect), self.assertRaisesRegex(observation.admission.Denied, 'ownership'):
                self.run_observation(entry)

    def test_process_reuse_namespace_exec_argv_uid_and_midpass_changes_refuse(self):
        changes = dict(started_ticks=1235, namespace_inode=43, executable_sha256='b' * 64, argv_sha256='b' * 64, uid=33)
        for key, value in changes.items():
            for index in (0, 1):
                entry = Entry(); entry.processes[index] = dataclasses.replace(PROCESS, **{key: value})
                with self.subTest(key=key, pass_index=index), self.assertRaises(observation.admission.Denied):
                    self.run_observation(entry)

    def test_socket_replacement_and_descriptor_loss_during_collection_refuse(self):
        for defect in ('socket', 'descriptor'):
            entry = Entry()
            if defect == 'socket': entry.tables[1] = (dataclasses.replace(ROWS[0], inode=300), ROWS[1])
            else: entry.fds[2] = frozenset((200,))
            with self.subTest(defect=defect), self.assertRaisesRegex(observation.admission.Denied, 'changed'):
                self.run_observation(entry)

    def test_newly_owned_unconfigured_listener_cannot_hide_behind_old_descriptor_set(self):
        entry = Entry(); entry.tables = [ROWS + (observation.Listener('127.0.0.1', 9000, 300, 0),)] * 2
        entry.fds[1] |= {300}; entry.fds[2] |= {300}
        with self.assertRaisesRegex(observation.admission.Denied, 'changed'):
            self.run_observation(entry)

    def test_invalid_inputs_refuse_before_proc_access(self):
        process, endpoints = expected()
        cases = [(dict(process, pid=True), endpoints), (dict(process, argv_sha256='bad'), endpoints),
                 (process, endpoints + endpoints), (process, [dict(endpoints[0], namespace_inode=True), endpoints[1]]),
                 (process, [dict(endpoints[0], owner_pid=123), endpoints[1]]),
                 (process, [dict(endpoints[0], address='localhost'), endpoints[1]]),
                 (process, [dict(endpoints[0], port=True), endpoints[1]]),
                 (process, [dict(endpoints[0], protocol='ftp'), endpoints[1]])]
        for inputs in cases:
            with self.subTest(inputs=inputs), mock.patch.object(Proc, 'open') as opening:
                with self.assertRaises(observation.admission.Denied): self.run_observation(inputs=inputs)
                opening.assert_not_called()

    def test_boot_change_and_exact_lease_expiry_refuse(self):
        for clock in (Clock(end=100 + observation.admission.LEASE_NS), Clock(boot='other'), Clock(end=99)):
            with self.assertRaisesRegex(observation.admission.Denied, 'expired'):
                self.run_observation(clock=clock)

    def test_inaccessible_proc_is_a_denial_not_empty_success(self):
        entry = Entry(); entry.listeners = mock.Mock(side_effect=PermissionError())
        with self.assertRaisesRegex(observation.admission.Denied, 'proc_unavailable'):
            self.run_observation(entry)

    def test_import_and_scope_do_not_enable_default_serving_producer(self):
        with self.assertRaises(observation.admission.Denied):
            serving.Producer(observer=observation.ListenerObservation()).publish()


@unittest.skipUnless(sys.platform == 'linux', 'Actual kernel socket ownership requires Linux.')
class KernelTests(unittest.TestCase):
    def setUp(self):
        self.cleanup = contextlib.ExitStack()
        self.addCleanup(self.cleanup.close)

    def listen(self, family=socket.AF_INET, reuse=False):
        listener = self.cleanup.enter_context(socket.socket(family, socket.SOCK_STREAM))
        if family == socket.AF_INET6: listener.setsockopt(socket.IPPROTO_IPV6, socket.IPV6_V6ONLY, 1)
        if reuse:
            listener.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
            listener.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEPORT, 1)
        listener.bind(('::1' if family == socket.AF_INET6 else '127.0.0.1', 0))
        listener.listen(1)
        self.assertGreater(listener.getsockname()[1], 1023)
        return listener

    def inputs(self, sockets):
        with observation.LinuxProc().open(os.getpid()) as entry:
            process = entry.process()
        rows = tuple(observation.Listener(sock.getsockname()[0], sock.getsockname()[1], 0, process.uid) for sock in sockets)
        return expected(process, rows)

    def test_owned_loopback_sockets_are_correlated_with_real_proc_inodes(self):
        listeners = (self.listen(), self.listen())
        inputs = self.inputs(listeners)
        result = observation.ListenerObservation().observe(*inputs)
        self.assertEqual(sorted(inputs[1], key=lambda row: (row['address'], row['port'])), result['facts'])

    def test_actual_unexpected_master_listener_refuses_even_on_another_port(self):
        inputs = self.inputs((self.listen(), self.listen()))
        self.listen()
        with self.assertRaisesRegex(observation.admission.Denied, 'ownership'):
            observation.ListenerObservation().observe(*inputs)

    def test_actual_reuseport_listener_owned_by_another_process_refuses(self):
        first, second = self.listen(reuse=True), self.listen()
        inputs = self.inputs((first, second))
        code = '''import socket,sys
s=socket.socket();s.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEADDR,1);s.setsockopt(socket.SOL_SOCKET,socket.SO_REUSEPORT,1)
s.bind(('127.0.0.1',int(sys.argv[1])));s.listen(1);print('ready',flush=True);sys.stdin.readline()
'''
        child = subprocess.Popen([sys.executable, '-I', '-S', '-B', '-c', code, str(first.getsockname()[1])],
                                 stdin=subprocess.PIPE, stdout=subprocess.PIPE, stderr=subprocess.PIPE)
        try:
            self.assertEqual(b'ready\n', child.stdout.readline())
            with self.assertRaisesRegex(observation.admission.Denied, 'ownership'):
                observation.ListenerObservation().observe(*inputs)
        finally:
            child.communicate(b'\n', timeout=5)
            if child.returncode is None: child.kill(); child.wait(timeout=5)

    def test_actual_ipv6_descriptor_and_table_correlation(self):
        try:
            sixth = self.listen(socket.AF_INET6)
        except OSError as error:
            self.skipTest('Kernel IPv6 loopback unavailable: ' + str(error.errno))
        inputs = self.inputs((self.listen(), sixth))
        result = observation.ListenerObservation().observe(*inputs)
        self.assertEqual({'127.0.0.1', '::1'}, {row['address'] for row in result['facts']})


if __name__ == '__main__':
    unittest.main(verbosity=2)
