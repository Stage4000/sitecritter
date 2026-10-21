"""Pure disabled native installation templates; never starts or enables units."""
import json

LAUNCH='/usr/bin/python3.12 -I -S -B /usr/lib/sitecritter/native/control_plane.py'
UNIT_NAMES=('sitecritter-native-control.socket','sitecritter-native-control.service','sitecritter-native-admission.socket','sitecritter-native-admission.service','sitecritter-native-monitor.service')


def files():
    result={}
    for kind,endpoint in [('control','/run/sitecritter-native/control.sock'),('admission','127.0.0.1:991')]:
        socket=f'''[Unit]
Description=SiteCritter native {kind} protected listener (acceptance required)
After=systemd-tmpfiles-setup.service
Requires=systemd-tmpfiles-setup.service
ConditionPathExists=/etc/sitecritter/native.accepted.json
[Socket]
ExecStartPre={LAUNCH} check-root
ListenStream={endpoint}
Accept=no
Backlog=16
RemoveOnStop=yes
'''
        if kind=='control':socket+='SocketUser=root\nSocketGroup=sitecritter-control\nSocketMode=0660\nDirectoryMode=0750\n'
        result['/etc/systemd/system/sitecritter-native-'+kind+'.socket']=socket
    common='''NoNewPrivileges=yes
PrivateTmp=yes
PrivateDevices=yes
ProtectHome=yes
ProtectSystem=strict
RestrictSUIDSGID=yes
UMask=0077
Restart=on-failure
RestartSec=1s
TimeoutStopSec=5s
TasksMax=64
MemoryMax=256M
'''
    for role,user,groups,command in [('control','root','','control'),('admission','sitecritter-admission','sitecritter-readiness','admission'),('monitor','sitecritter-native-db','sitecritter-control sitecritter-readiness','monitor')]:
        unit=f'''[Unit]
Description=SiteCritter native {role} (disabled until accepted)
After=mariadb.service systemd-tmpfiles-setup.service
ConditionPathExists=/etc/sitecritter/native.accepted.json
[Service]
Type=simple
User={user}
Group={user}
ExecStart={LAUNCH} {command}
'''+common
        if groups:unit+='SupplementaryGroups='+groups+'\n'
        if role=='control':
            # Shadow tools require their own root-managed /etc temp/lock files.
            # This broad write mount is gated by a command allowlist, not claimed
            # to be tenant isolation. Real host security acceptance is mandatory.
            unit+='RestrictAddressFamilies=AF_UNIX\nReadWritePaths=/etc /var/lib/sitecritter /run/sitecritter-fpm /var/log/sitecritter/fpm\n'
        elif role=='admission':unit+='RestrictAddressFamilies=AF_UNIX AF_INET\nProtectProc=invisible\n'
        else:unit+='RestrictAddressFamilies=AF_UNIX\nProtectProc=invisible\n'
        result['/etc/systemd/system/sitecritter-native-'+role+'.service']=unit
    result['/usr/lib/tmpfiles.d/sitecritter-native.conf']='''# Source installation only; never invoked by this renderer.
d /run/sitecritter-native 0750 root sitecritter-control -
d /run/sitecritter-fpm 0755 root root -
'''
    result['/etc/sitecritter/native.json']=json.dumps(dict(version=1,enabled=False,mode='accepted-native-source',worker_uid=0,db_uid=0,admission_uid=0,control_gid=0,readiness_gid=0,frontend_gid=0,uid_min=10000,uid_max=20000,control_plane_host='panel.invalid',max_services=4),sort_keys=True,separators=(',',':'))+'\n'
    return result
