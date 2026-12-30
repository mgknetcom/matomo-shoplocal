from urllib.request import build_opener, HTTPCookieProcessor
from urllib.parse import urlencode
from urllib.error import HTTPError
from pathlib import Path
import re
from os import environ
url='http://127.0.0.1:'+environ.get('SHOPLOCAL_LAB_PORT', '18766')+'/index.php'
client=build_opener(HTTPCookieProcessor())
def widget(action='daily',query='period=day&date=2026-12-14'):
    try:
        return client.open(url+'?module=ShopLocal&action='+action+'&idSite=1&'+query).read().decode()
    except HTTPError as e:
        return e.read().decode()
assert '<td>2200</td>' not in widget()
assert 'Last write (UTC)' not in widget('sources')
assert '2200' not in widget('exportCsv')
assert 'sessions: 127' not in widget('acquisition')
assert '40.91%' not in widget('margin','period=day&date=2024-01-08')
assert 'Suggested units' not in widget('stock','period=day&date=2024-01-14')
assert 'Return views' not in widget('productJourney','period=day&date=2024-01-18&product=X')
assert 'Unlinked orders:' not in widget('cohorts','period=range&date=2024-01-08,2024-01-14')
assert 'Verified dates' not in widget('overview','period=day&date=2024-01-14')
assert 'Expected net per buyer' not in widget('outlook','period=day&date=2024-01-14')
assert 'Latest 500 observations' not in widget('catalogHistory')
page=client.open(url+'?module=Login').read().decode()
nonce=re.search('id="login_form_nonce" value="([^"]+)',page)[1]
password=dict(line.split('=',1) for line in Path('.env').read_text().splitlines() if '=' in line)['ADMIN_PASSWORD']
data=urlencode(dict(form_login='owner',form_password=password,form_nonce=nonce,form_redirect='')).encode()
client.open(url+'?module=Login',data).read()
page=widget()
assert '<td>2200</td>' in page, re.sub('<[^>]*>','',page).strip()[:100]
print('OK: anonymous hidden, owner sees 2200')
assert 'Last write (UTC)' in widget('sources')
report=widget('exportCsv','period=range&date=2026-12-14,2026-12-17&product=X')
assert '2026-12-14,partial,X,EUR,1,2200' in report
assert '2026-12-15,complete,X,,0,0' in report
assert '2026-12-16,failed,X,,,' in report
failed_day=widget('daily','period=day&date=2026-12-16&product=X')
assert '<td>failed</td><td>X</td><td></td><td></td><td></td>' in failed_day
assert '8150' not in report and '<td>8150</td>' not in failed_day
assert '2026-12-17,missing,X,,,' in report
assert '2200' not in widget('exportCsv','period=day&date=2026-12-14&product=Y')
assert 'General_' not in page and 'ShopLocal_' not in page
assert 'Clarity' in widget('clarityHistory') or 'rolling windows' in widget('clarityHistory')
print('OK: date, product, CSV, withdrawals and daily coverage')
sales=widget('exportCsv','period=day&date=2024-01-08&product=X')
assert '2024-01-08,complete,X,EUR,1,2200' in sales
assert '2024-01-08,complete,X,USD,1,400' in sales
print('OK: distinct orders, variants, discounts, refunds, currency and replay')
import csv
weekly=list(csv.DictReader(widget('exportCsv','period=range&date=2024-01-08,2024-01-14&product=X').splitlines()))
assert len({r['Date'] for r in weekly if r['Coverage']=='complete'})==7
assert sum(int(r['Net (minor units)']) for r in weekly if r['Currency']=='EUR')==2800
assert sum(int(r['Net (minor units)']) for r in weekly if r['Currency']=='USD')==400
print('OK: 7/7 closed fixture days, EUR 28.00 and USD 4.00')
reports=widget('acquisition')
assert reports.count('sessions: 127')==1 and 'views: 331' in reports
assert 'ctr_percent: 6' in reports and 'position: 7.25' in reports
print('OK: GA4 and Search Console totals, no duplicates')
assert reports.count('spend: 12.340000')==1 and 'currency: EUR' in reports
assert reports.count('spend: 3.200001')==1 and 'currency: USD' in reports
assert 'account: 12345678901234567' in reports
print('OK: ad account, currency and exact micros')
margin=widget('margin','period=day&date=2024-01-08')
assert '<td>900</td><td>40.91%</td>' in margin
assert '<td>400</td><td>—</td><td>—</td>' in margin
print('OK: EUR contribution, USD missing cost and rejected currency rollback')
stock=widget('stock','period=range&date=2024-01-08,2024-01-16')
assert stock.count('<td>2024-01-14</td>')==1 and '<td>5</td><td>12</td>' in stock
assert '<td>1200</td>' in stock and '<td>1000</td>' in stock
assert '<td>—</td><td>—</td>' in widget('stock','period=day&date=2024-01-16')
query='period=day&date=2024-01-18&product=X'
path=widget('productJourney',query)
assert 'Shopify orders with product 2' in path and 'Without linked view 1' in path, path[:350]
assert 'Return views 1' in path and 'Y: 1</div>' in path
for label in ['Bought product','Only other products','No observed purchase','Unresolved order']:
    assert label+': 1' in path
assert '<td>Bought product</td><td>1</td>' in path
assert '<td>Bought product</td><td>0</td>' in widget('productJourney',query+'&strict=100')
print('OK: inventory gaps, historical price, baskets, return views, outcomes and strict funnel')
cohort=widget('cohorts','period=range&date=2024-01-08,2024-01-14')
assert 'Unlinked orders: 5/8' in cohort
assert '<td>2024-01</td><td>EUR</td><td>2</td><td>1</td><td>3</td><td>2400</td><td>1</td><td>1200</td><td>50%</td>' in cohort
assert 'a'*64 not in cohort and '90071992547409930' not in cohort
print('OK: repeat buyers, interval, observed value and unlinked orders')
overview=widget('overview','period=day&date=2024-01-14')
assert 'Verified dates: 7/14' in overview and 'Check Shopify imports' in overview
assert 'Repeat buyers / linked buyers this week 1/2' in overview and 'action=outlook' in overview
assert '<td>2800</td>' in overview and 'ShopLocal_' not in overview
outlook=widget('outlook','period=day&date=2024-01-14')
assert '7/210' in outlook and 'Unlinked orders: 5' in outlook and 'Repeat · recent' in outlook
print('OK: admin-only overview, customer segments and data gap warnings')

assert 'Latest 500 observations' in widget('catalogHistory')
assert 'Last successful run UTC' in widget('sources')
print('OK: catalog and collection health widgets')
