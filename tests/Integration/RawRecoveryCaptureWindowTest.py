"""Failure to hold a single write window never yields a capture pair."""
from dataclasses import replace
from pathlib import Path
import sys
import unittest

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'native'))
import raw_recovery_capture_window as scope

BOOT='a6debd75-01e9-4ea7-acde-38fbff4f4500'


class Clock:
    def __init__(self, samples=range(101,107)): self.samples=iter(samples)
    def sample(self):
        value=next(self.samples)
        return value if isinstance(value,tuple) else (BOOT,value)


class WindowTest(unittest.TestCase):
    def setUp(self):
        evidence=tuple((name,('%x'%(i+1))*64) for i,name in enumerate(scope.WRITER_SCOPES))
        self.window=scope.CaptureWindow(27,9,60,73,3,BOOT,100,200,evidence)
        self.actions=[]

    def capture(self,label):
        self.actions.append(label)
        return label

    def test_exact_reservation_is_read_before_between_and_after(self):
        def current(grant):
            self.assertEqual(grant,self.window)
            return self.capture('observe') and self.window
        result=scope.capture_pair(self.window,current,lambda:self.capture('files'),
                                  lambda:self.capture('database'),clock=Clock())
        self.assertEqual(result,('files','database'))
        self.assertEqual(self.actions,['observe','files','observe','database','observe'])

    def test_missing_writer_scope_never_reads_anything(self):
        missing=replace(self.window,writer_evidence=self.window.writer_evidence[:-1])
        with self.assertRaisesRegex(scope.CaptureWindowRefused,'write_window_required'):
            scope.capture_pair(missing,lambda _:self.capture('observe'),lambda:self.capture('files'),
                               lambda:self.capture('database'),clock=Clock())
        self.assertEqual(self.actions,[])

    def test_pause_reacquired_with_same_writer_bytes_refuses_before_database(self):
        proofs=iter((self.window,replace(self.window,generation=4)))
        with self.assertRaisesRegex(scope.CaptureWindowRefused,'write_window_changed'):
            scope.capture_pair(self.window,lambda _:next(proofs),lambda:self.capture('files'),
                               lambda:self.capture('database'),clock=Clock())
        self.assertEqual(self.actions,['files'])

    def test_mismatched_tenant_job_attempt_at_entry_does_not_invoke_capture(self):
        for fields in ({'service_id':28},{'customer_id':10},{'job_id':61},{'attempt_id':74}):
            with self.subTest(fields=fields), self.assertRaisesRegex(scope.CaptureWindowRefused,'write_window_changed'):
                scope.capture_pair(self.window,lambda _:replace(self.window,**fields),
                                   lambda:self.capture('files'),lambda:self.capture('database'),clock=Clock())
        self.assertEqual(self.actions,[])

    def test_final_expiration_or_boot_change_refuses_after_database(self):
        for last in (200, (BOOT,103), ('alternate boot',106)):
            with self.subTest(last=last):
                self.actions=[]
                with self.assertRaises(scope.CaptureWindowRefused):
                    scope.capture_pair(self.window,lambda _:self.window,lambda:self.capture('files'),
                                       lambda:self.capture('database'),clock=Clock((101,102,103,104,105,last)))
                self.assertEqual(self.actions,['files','database'])

    def test_mutated_writer_evidence_at_end_refuses_pair(self):
        entries=self.window.writer_evidence
        bad=replace(self.window,writer_evidence=entries[:-1]+((entries[-1][0],'a'*64),))
        proofs=iter((self.window,self.window,bad))
        with self.assertRaisesRegex(scope.CaptureWindowRefused,'write_window_changed'):
            scope.capture_pair(self.window,lambda _:next(proofs),lambda:self.capture('files'),
                               lambda:self.capture('database'),clock=Clock())
        self.assertEqual(self.actions,['files','database'])


if __name__=='__main__':
    unittest.main()
