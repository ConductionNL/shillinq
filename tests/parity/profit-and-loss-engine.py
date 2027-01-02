#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
# SPDX-License-Identifier: EUPL-1.2
"""Engine side of the profit and loss parity test (openspec/changes/profit-and-loss-on-the-engine).

Run against a Nextcloud with OpenRegister and shillinq enabled: seeds the Van Dijk books of
tests/Unit/Reporting/Statement/VanDijkLedger.php (accounts, and ledger lines stamped as
GlLineResultStamps stamps them, with the transaction's postingDate on each line), stores the
template statement-profit-and-loss-statement, renders it as json for 2026-01-01 to 2026-09-30 and
writes tests/Unit/golden/profit-and-loss-van-dijk-2026-01-01-2026-09-30.engine.json, which
ProfitAndLossEngineParityTest compares with the old code's figures. The administration id is made
unique per run, so a second run does not count the first run's lines.

Usage: NC_URL=http://127.0.0.1:8080 NC_PASS_FILE=/opt/stack/admin-pass python3 tests/parity/profit-and-loss-engine.py
"""
import base64
import json
import os
import urllib.error
import urllib.request
import uuid

ROOT = os.environ.get('NC_URL', 'http://127.0.0.1:8080') + '/index.php/apps/openregister/api/'
BASE = ROOT + 'objects/shillinq/'
PASSWORD = open(os.environ.get('NC_PASS_FILE', '/opt/stack/admin-pass')).read().strip()
HEADERS = {
    'Authorization': 'Basic ' + base64.b64encode(('admin:' + PASSWORD).encode()).decode(),
    'OCS-APIRequest': 'true',
    'Content-Type': 'application/json',
}
HERE = os.path.dirname(os.path.abspath(__file__))
RUN = uuid.uuid4().hex[:8]
ADM = 'adm-van-dijk-' + RUN
OTHER = 'adm-other-' + RUN


def send(url, body, method='POST'):
    request = urllib.request.Request(url, data=json.dumps(body).encode(), headers=HEADERS, method=method)
    try:
        return json.load(urllib.request.urlopen(request))
    except urllib.error.HTTPError as error:
        print(url, error.code, error.read()[:300])
        return None


ACCOUNTS = [('0500', 'Eigen vermogen', 'equity'), ('1100', 'Bank', 'assets'), ('1600', 'Crediteuren', 'liabilities'),
            ('4000', 'Lonen', 'expenses'), ('4100', 'Huisvesting', 'expenses'), ('8000', 'Omzet', 'revenue')]
TYPES = {number: kind for number, _, kind in ACCOUNTS}
SECTIONS = {'revenue': 'revenue', 'expenses': 'expense'}
# id, date, lines, countsInResult (None: a draft, not stamped), administration
TRANSACTIONS = [
    ('tx-capital', '2025-01-02', [('1100', 'debit', 50000), ('0500', 'credit', 50000)], True, ADM),
    ('tx-sale-2025', '2025-05-15', [('1100', 'debit', 150000), ('8000', 'credit', 150000)], True, ADM),
    ('tx-wages-2025', '2025-05-15', [('4000', 'debit', 90000), ('1100', 'credit', 90000)], True, ADM),
    ('tx-rent-2025', '2025-05-15', [('4100', 'debit', 30000), ('1100', 'credit', 30000)], True, ADM),
    ('tx-sale-2025-q4', '2025-11-15', [('1100', 'debit', 10000), ('8000', 'credit', 10000)], True, ADM),
    ('tx-closing-2025', '2025-12-31', [('8000', 'debit', 160000), ('4000', 'credit', 90000), ('4100', 'credit', 30000), ('0500', 'credit', 40000)], True, ADM),
    ('tx-sale-2026', '2026-03-15', [('1100', 'debit', 180000), ('8000', 'credit', 180000)], True, ADM),
    ('tx-wages-2026', '2026-04-15', [('4000', 'debit', 96000), ('1100', 'credit', 96000)], True, ADM),
    ('tx-rent-2026', '2026-04-15', [('4100', 'debit', 36000), ('1600', 'credit', 36000)], True, ADM),
    ('tx-after-date', '2026-10-02', [('1100', 'debit', 5000), ('8000', 'credit', 5000)], True, ADM),
    ('tx-draft', '2026-05-01', [('1100', 'debit', 999), ('8000', 'credit', 999)], None, ADM),
    ('tx-reversed', '2026-05-02', [('1100', 'debit', 700), ('8000', 'credit', 700)], False, ADM),
    ('tx-other', '2026-05-03', [('1100', 'debit', 7000), ('8000', 'credit', 7000)], True, OTHER),
]

for number, name, kind in ACCOUNTS:
    send(BASE + 'Account', {'administrationId': ADM, 'accountNumber': number, 'name': name, 'accountType': kind})

seeded = 0
for transaction, date, lines, counts, administration in TRANSACTIONS:
    for index, (account, side, amount) in enumerate(lines):
        line = {
            'administrationId': administration,
            'transactionId': str(uuid.uuid5(uuid.NAMESPACE_URL, RUN + transaction)),
            'accountNumber': account,
            'side': side,
            'amount': float(amount),
            'signedAmount': float(amount if side == 'credit' else -amount),
            'accountClass': 'pnl' if TYPES[account] in SECTIONS else 'balance',
            'postingDate': date,
            'lineNumber': index + 1,
        }
        if counts is not None:
            line['countsInResult'] = counts
            if TYPES[account] in SECTIONS:
                line['resultSection'] = SECTIONS[TYPES[account]]
        seeded += send(BASE + 'GLLine', line) is not None

fragment = json.load(open(os.path.join(HERE, '../../lib/Settings/register.d/report-template-profit-and-loss-statement.json')))
template = dict(fragment['components']['objects'][0])
template.pop('@self')
send(ROOT + 'objects/report-templates/report-templates', template)

period = {'from': '2026-01-01', 'to': '2026-09-30'}
render = send(ROOT + 'reports/generate', {
    'templateId': 'statement-profit-and-loss-statement',
    'format': 'json',
    'dateRange': period,
    'parameters': {'administrationId': ADM},
})
out = {
    'template': 'statement-profit-and-loss-statement',
    'period': period,
    'sections': [{'key': s['key'], 'period': s.get('period'), 'groups': s['groups']} for s in render['sections']],
}
target = os.path.join(HERE, '../Unit/golden/profit-and-loss-van-dijk-2026-01-01-2026-09-30.engine.json')
open(target, 'w').write(json.dumps(out, indent=4) + '\n')
print('lines seeded:', seeded)
