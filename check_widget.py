from urllib.request import build_opener, HTTPCookieProcessor
from urllib.parse import urlencode
from urllib.error import HTTPError
from pathlib import Path
import re
url='http://127.0.0.1:18766/index.php'
client=build_opener(HTTPCookieProcessor())
def widget(action='daily'):
    try:
        return client.open(url+'?module=ShopLocal&action='+action+'&idSite=1&period=day&date=today').read().decode()
    except HTTPError as e:
        return e.read().decode()
assert '<td>2200</td>' not in widget()
assert 'Last write (UTC)' not in widget('sources')
page=client.open(url+'?module=Login').read().decode()
nonce=re.search('id="login_form_nonce" value="([^"]+)',page)[1]
password=dict(line.split('=',1) for line in Path('.env').read_text().splitlines() if '=' in line)['ADMIN_PASSWORD']
data=urlencode(dict(form_login='owner',form_password=password,form_nonce=nonce,form_redirect='')).encode()
client.open(url+'?module=Login',data).read()
page=widget()
assert '<td>2200</td>' in page, re.sub('<[^>]*>','',page).strip()[:100]
print('OK: anonymous hidden, owner sees 2200')
assert 'Last write (UTC)' in widget('sources')
