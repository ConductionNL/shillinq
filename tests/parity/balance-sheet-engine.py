#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Engine side of the balance sheet parity test (openspec/changes/balance-sheet-on-the-engine, task 5).

Run against a Nextcloud with OpenRegister and shillinq enabled, on an empty shillinq register:
seeds the Van Dijk books of tests/Unit/Reporting/Statement/VanDijkLedger.php (accounts and
ledger lines stamped as GlLineResultStamps stamps them), stores the template statement-balance-sheet,
renders it as json and rewrites tests/Unit/golden/balance-sheet-van-dijk-2026-09-30.engine.json,
which BalanceSheetEngineParityTest compares with the old code's figures.

Usage: NC_URL=http://127.0.0.1:8080 NC_PASS_FILE=/opt/stack/admin-pass python3 tests/parity/balance-sheet-engine.py
"""
import os
import uuid,json,urllib.request,base64,sys
ROOT=os.environ.get('NC_URL','http://127.0.0.1:8080')+'/index.php/apps/openregister/api/'
B=ROOT+'objects/shillinq/'
P=open(os.environ.get('NC_PASS_FILE','/opt/stack/admin-pass')).read().strip()
H={'Authorization':'Basic '+base64.b64encode(('admin:'+P).encode()).decode(),'OCS-APIRequest':'true','Content-Type':'application/json'}
def post(schema,obj):
    r=urllib.request.Request(B+schema,data=json.dumps(obj).encode(),headers=H,method='POST')
    try: return json.load(urllib.request.urlopen(r))
    except urllib.error.HTTPError as e: print(schema,e.code,e.read()[:300]); return None
ADM='adm-van-dijk'
acc=[('0500','Eigen vermogen','equity'),('1100','Bank','assets'),('1600','Crediteuren','liabilities'),('4000','Lonen','expenses'),('4100','Huisvesting','expenses'),('8000','Omzet','revenue')]
types={a:t for a,_,t in acc}
for a,n,t in acc: post('Account',{'administrationId':ADM,'accountNumber':a,'name':n,'accountType':t})
tx=[('tx-capital','2025-01-02',[('1100','debit',50000),('0500','credit',50000)],True,ADM),
('tx-sale-2025','2025-05-15',[('1100','debit',150000),('8000','credit',150000)],True,ADM),
('tx-wages-2025','2025-05-15',[('4000','debit',90000),('1100','credit',90000)],True,ADM),
('tx-rent-2025','2025-05-15',[('4100','debit',30000),('1100','credit',30000)],True,ADM),
('tx-sale-2025-q4','2025-11-15',[('1100','debit',10000),('8000','credit',10000)],True,ADM),
('tx-closing-2025','2025-12-31',[('8000','debit',160000),('4000','credit',90000),('4100','credit',30000),('0500','credit',40000)],True,ADM),
('tx-sale-2026','2026-03-15',[('1100','debit',180000),('8000','credit',180000)],True,ADM),
('tx-wages-2026','2026-04-15',[('4000','debit',96000),('1100','credit',96000)],True,ADM),
('tx-rent-2026','2026-04-15',[('4100','debit',36000),('1600','credit',36000)],True,ADM),
('tx-after-date','2026-10-02',[('1100','debit',5000),('8000','credit',5000)],True,ADM),
('tx-draft','2026-05-01',[('1100','debit',999),('8000','credit',999)],None,ADM),
('tx-reversed','2026-05-02',[('1100','debit',700),('8000','credit',700)],False,ADM),
('tx-other','2026-05-03',[('1100','debit',7000),('8000','credit',7000)],True,'adm-other')]
n=0
for tid,date,lines,counts,adm in tx:
    for i,(a,side,amt) in enumerate(lines):
        o={'administrationId':adm,'transactionId':str(uuid.uuid5(uuid.NAMESPACE_URL,tid)),'accountNumber':a,'side':side,'amount':float(amt),
           'signedAmount':float(amt if side=='credit' else -amt),'accountClass':'pnl' if a[0] in '48' else 'balance',
           'accountType':types[a],'postingDate':date,'lineNumber':i+1}
        if counts is not None: o['countsInResult']=counts
        r=post('GLLine',o); n+= r is not None


HERE=os.path.dirname(os.path.abspath(__file__))
fragment=json.load(open(os.path.join(HERE,'../../lib/Settings/register.d/reporting-balance-sheet-template.json')))
template=dict(fragment['components']['objects'][0])
template.pop('@self')
r=urllib.request.Request(ROOT+'objects/report-templates/report-templates',data=json.dumps(template).encode(),headers=H,method='POST')
urllib.request.urlopen(r)
params={'administrationId':ADM,'asOf':'2026-09-30','yearStart':'2026-01-01'}
body={'templateId':'statement-balance-sheet','format':'json','year':2026,'parameters':params}
r=urllib.request.Request(ROOT+'reports/generate',data=json.dumps(body).encode(),headers=H,method='POST')
render=json.load(urllib.request.urlopen(r))
out={'template':'statement-balance-sheet','parameters':params,'sections':[{'key':s['key'],'groups':s['groups']} for s in render['sections']]}
open(os.path.join(HERE,'../Unit/golden/balance-sheet-van-dijk-2026-09-30.engine.json'),'w').write(json.dumps(out,indent=4)+'\n')
print('lines seeded:',n)
