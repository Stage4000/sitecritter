import copy
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2]))
import native.resolute_endpoint_bracket as bracket


BOOT = "11111111-1111-1111-1111-111111111111"
PLAN = {"boot_id": BOOT, "namespace_inode": 10, "holder_executable_sha256": "a" * 64,
        "holder_argv_sha256": "b" * 64, "control_gid": 25,
        "unit_pins": {key: "c" * 64 for key in bracket._UNIT_PINS}}
ENDPOINT = dict(boot_id=BOOT, started_ns=102, completed_ns=103,
                namespace_inode=10, holder_pid=1, holder_started_ticks=21,
                holder_executable_sha256="a" * 64, holder_argv_sha256="b" * 64,
                control=dict(path=bracket.control.CONTROL,inode=40,uid=0,gid=25,mode=0o660),
                admission=dict(address="127.0.0.1",port=991,inode=41,uid=0),unprivileged_port_start=1024)
UNITS = dict(boot_id=BOOT,started_ns=104,completed_ns=105,pinned_sha256=PLAN["unit_pins"],units={
    name: dict(Id=name,Names=name,LoadState="loaded",ActiveState="active",SubState="listening",
               FragmentPath="/etc/systemd/system/" + name,DropInPaths="",NeedDaemonReload="no",
               Transient="no",Listen=details[0],Accept="no",Triggers=details[1],Result="success")
    for name,details in bracket._UNITS.items()
})


class Clock:
    def __init__(self, final=(BOOT,112)):
        self.samples = iter(((BOOT,101), final))

    def sample(self):
        return next(self.samples)


class EndpointBracketTest(unittest.TestCase):
    def run_scope(self, tweak=None, plan=PLAN, final=None):
        es = [copy.deepcopy(ENDPOINT) for _ in range(3)]
        us = [copy.deepcopy(UNITS) for _ in range(2)]
        for i,item in enumerate(es):
            item.update(started_ns=102+i*4,completed_ns=103+i*4)
        for i,item in enumerate(us):
            item.update(started_ns=104+i*4,completed_ns=105+i*4)
        if tweak is not None:
            tweak(es,us)
        e,u = iter(es),iter(us)
        clock = Clock() if final is None else Clock(final)
        return bracket.observe(plan,lambda:next(e),lambda:next(u),clock)

    def test_exact_shared_window_does_not_grant_approval(self):
        report = self.run_scope()
        self.assertEqual((BOOT,101,112),(report["boot_id"],report["started_ns"],report["completed_ns"]))
        self.assertEqual(41,report["endpoint_scope"]["admission"]["inode"])
        self.assertFalse(report["commissioning_authorized"])

    def test_gaps_and_cross_boot_stale_measurements_are_rejected(self):
        for kwargs in (
            dict(tweak=lambda es,us: us[0].update(boot_id="22222222-2222-2222-2222-222222222222")),
            dict(tweak=lambda es,us: es[1].update(started_ns=103)),
            dict(final=(BOOT,bracket.admission.LEASE_NS+101)),
            dict(final=("22222222-2222-2222-2222-222222222222",112)),
        ):
            with self.subTest(kwargs=kwargs), self.assertRaises(bracket.ScopeUnconfirmed):
                self.run_scope(**kwargs)

    def test_inode_pid_namespace_or_systemd_changes_refuse(self):
        name = "sitecritter-native-admission.socket"
        for tweaking in (
            lambda es,us: es[1]["admission"].update(inode=400),
            lambda es,us: es[2].update(holder_started_ticks=22),
            lambda es,us: es[0].update(holder_argv_sha256="d"*64),
            lambda es,us: es[0].update(namespace_inode=12),
            lambda es,us: us[1]["units"][name].update(DropInPaths="/fixture/override"),
            lambda es,us: us[1]["units"][name].update(Listen="0.0.0.0:991 (Stream)"),
            lambda es,us: us[1]["pinned_sha256"].update({"/usr/bin/systemctl":"d"*64}),
        ):
            with self.subTest(tweaking=tweaking), self.assertRaises(bracket.ScopeUnconfirmed):
                self.run_scope(tweak=tweaking)

    def test_same_mutable_probe_record_cannot_hide_first_listener_replacement(self):
        data = copy.deepcopy(ENDPOINT)
        events = iter(((102,103,41),(106,107,42),(110,111,42)))
        units = iter((UNITS,dict(UNITS,started_ns=108,completed_ns=109)))

        def current():
            start,end,inode=next(events)
            data.update(started_ns=start,completed_ns=end)
            data["admission"]["inode"]=inode
            return data

        with self.assertRaisesRegex(bracket.ScopeUnconfirmed,"scope_changed"):
            bracket.observe(PLAN,current,lambda:next(units),Clock())


if __name__ == "__main__":
    unittest.main()
