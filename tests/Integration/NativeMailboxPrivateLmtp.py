"""Optional private real LMTP delivery through current scoped recipient authority."""
import smtplib

from NativeMailboxPrivateImaps import HOST, PORT, LoopbackImaps

MARKER=b'Private LMTP body accepted by the current owned inbox.'
FROM='sender@fixture.invalid'
PAYLOAD=(b'From: '+FROM.encode()+b'\r\nTo: inbox@customer-1.invalid\r\n'
         b'Subject: Private LMTP rehearsal\r\n\r\n'+MARKER+b'\r\n')


def prove_private_lmtp(listener, address, password, foreign, context, hold, storage):
    def start():
        protocol=smtplib.LMTP(str(listener),timeout=8)
        try:
            assert protocol.ehlo('delivery.fixture.invalid')[0]==250
            assert protocol.mail(FROM)[0]==250
            return protocol
        except BaseException:
            protocol.close()
            raise

    def refusal(recipient, expected_class):
        with start() as protocol:
            code,_ = protocol.rcpt(recipient)
            assert code//100==expected_class, f'Unexpected private LMTP receipt class: {code}'

    with start() as protocol:
        assert protocol.rcpt(address)[0]==250
        assert protocol.data(PAYLOAD)[0]==250
    refusal(foreign,5)
    hold(True)
    try:
        refusal(address,5)
    finally:
        hold(False)
    storage(False)
    try:
        refusal(address,4)
    finally:
        storage(True)

    with LoopbackImaps(HOST,PORT,ssl_context=context,timeout=8) as mail:
        assert mail.login(address,password)[0]=='OK'
        assert mail.select('INBOX',readonly=True)==('OK',[b'2'])
        status,messages=mail.fetch('1:2','(BODY.PEEK[])')
        assert status=='OK' and sum(isinstance(item,tuple) and MARKER in item[1] for item in messages)==1
    print('SC_REAL_DOVECOT_PRIVATE_LMTP_DELIVERY_AND_IMAPS_READ_VERIFIED',flush=True)
