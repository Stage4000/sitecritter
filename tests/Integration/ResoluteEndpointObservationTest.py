"""Endpoint scope: actual Unix listening sockets and bounded negative cases."""
from pathlib import Path
import os
import socket
import sys
import tempfile
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import frontend_listener_observation as kernel
import resolute_endpoint_observation as subject


def unix_table(*rows):
    return b'Num RefCount Protocol Flags Type St Inode Path\n' + b'\n'.join(rows) + (b'\n' if rows else b'')


class EndpointsTest(unittest.TestCase):
    def test_actual_unix_stream_vs_unconnected_file_and_datagram(self):
        with tempfile.TemporaryDirectory() as temp, socket.socket(socket.AF_UNIX) as stream, socket.socket(
                socket.AF_UNIX, socket.SOCK_DGRAM) as datagram:
            a, b = str(Path(temp, 'stream')), str(Path(temp, 'datagram'))
            stream.bind(a)
            datagram.bind(b)
            with kernel.LinuxProc().open(os.getpid()) as entry:
                self.assertEqual(subject.listening_unix_inodes(subject._unix_table(entry), a), ())
                self.assertEqual(subject.listening_unix_inodes(subject._unix_table(entry), b), ())
                stream.listen(1)
                inode = int(os.readlink(f'/proc/self/fd/{stream.fileno()}').removeprefix('socket:[').removesuffix(']'))
                self.assertEqual(subject.listening_unix_inodes(subject._unix_table(entry), a), (inode,))
                stream.close()
                self.assertTrue(Path(a).is_socket())
                self.assertEqual(subject.listening_unix_inodes(subject._unix_table(entry), a), ())

    def test_named_path_is_exact_and_duplicates_are_visible(self):
        row = b'0000000000000000: 00000002 00000000 00010000 0001 01 '
        table = unix_table(row + b'500 /run/a suffix', row + b'501 /run/a', row + b'502 /run/a')
        self.assertEqual(subject.listening_unix_inodes(table, '/run/a'), (501, 502))
        self.assertEqual(subject.listening_unix_inodes(table, '/run'), ())

    def test_parse_rejects_malformed_or_unbounded_input(self):
        for data in (b'', b'not a header', b'x' * (subject.MAX_UNIX + 1),
                     unix_table(b'x: 2 0 00010000 0001 01 ? /run/a')):
            with self.assertRaises(subject.EndpointUnconfirmed):
                subject.listening_unix_inodes(data, '/run/a')

    def test_public_entry_requires_root(self):
        if os.geteuid() == 0:
            self.skipTest('the host refusal is exercised by the ordinary sc-dev user')
        with self.assertRaisesRegex(subject.EndpointUnconfirmed, 'root_required'):
            subject.observe_native_endpoints()

    def test_wrong_holder_or_changing_kernel_rows_cannot_prove_listeners(self):
        from unittest.mock import patch
        class Entry:
            def process(self):
                return kernel.Process(1, 7, 0, 9, 'a'*64, 'b'*64)
            def sockets(self):
                return frozenset((2, 3))
        for side, reason in [([(2, 8)], 'holder_descriptors'), ([(2, 3), (2, 9)], 'listener_changed')]:
            with patch.object(subject, '_read_pair', side_effect=side):
                with self.assertRaisesRegex(subject.EndpointUnconfirmed, reason):
                    subject._confirm(Entry(), '/run/a', 991)


if __name__ == '__main__':
    unittest.main()
