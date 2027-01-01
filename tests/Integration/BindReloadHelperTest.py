import contextlib
import importlib.util
import io
from pathlib import Path
import unittest
from unittest.mock import patch


script = Path(__file__).resolve().parents[2] / "bin" / "bind-reload-zone.py"
spec = importlib.util.spec_from_file_location("bind_reload_zone", script)
helper = importlib.util.module_from_spec(spec)
spec.loader.exec_module(helper)


class BindReloadHelperTest(unittest.TestCase):
    def exercise(self, payload, argv=None):
        argv = argv or [str(script)]
        with (
            patch.object(helper.sys, "argv", argv),
            patch.object(helper.sys, "stdin", io.TextIOWrapper(io.BytesIO(payload))),
            patch.object(helper.os, "execv", side_effect=FileNotFoundError) as run,
            contextlib.redirect_stderr(io.StringIO()) as errors,
        ):
            return helper.main(), run.call_args, errors.getvalue()

    def test_passes_zone_as_exactly_one_operand_to_the_fixed_program(self):
        status, command, errors = self.exercise(b"sub-zone.example.invalid")
        self.assertEqual(status, 69)
        self.assertEqual(
            command.args,
            ("/usr/sbin/rndc", ["/usr/sbin/rndc", "reload", "sub-zone.example.invalid"]),
        )
        self.assertIn("Failed to launch", errors)

    def test_refuses_invalid_or_oversized_requests_before_running_rndc(self):
        for payload in (b"", b"-invalid", b"region invalid", b"zone.invalid\n", b"a" * 254):
            with self.subTest(payload=payload):
                status, command, errors = self.exercise(payload)
                self.assertEqual(status, 64)
                self.assertIsNone(command)
                self.assertIn("Invalid BIND reload", errors)

    def test_does_not_accept_argument_overrides(self):
        status, command, _ = self.exercise(b"zone.invalid", [str(script), "unexpected"])
        self.assertEqual(status, 64)
        self.assertIsNone(command)

    def test_rejects_invalid_dns_labels_before_reload(self):
        for payload in (b"a" * 64 + b".invalid", b"zone-.invalid", b"zone.-invalid", b"zone.invalid-"):
            with self.subTest(payload=payload):
                status, command, errors = self.exercise(payload)
                self.assertEqual(status, 64)
                self.assertIsNone(command)
                self.assertIn("Invalid BIND reload", errors)

    def test_accepts_label_and_full_name_length_boundaries(self):
        longest = b".".join([b"a" * 63, b"b" * 63, b"c" * 63, b"d" * 61])
        self.assertEqual(len(longest), 253)
        for payload in (b"z", b"a" * 63 + b".invalid", longest, b"xn--bcher-kva.invalid"):
            with self.subTest(payload=payload):
                status, command, _ = self.exercise(payload)
                self.assertEqual(status, 69)
                self.assertEqual(command.args, ("/usr/sbin/rndc", ["/usr/sbin/rndc", "reload", payload.decode("ascii")]))


if __name__ == "__main__":
    unittest.main()
