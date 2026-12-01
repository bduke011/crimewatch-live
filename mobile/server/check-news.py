"""Isolated endpoint fixture. Set PHP_BIN to a local PHP 8.4 CLI if needed."""
from pathlib import Path
from tempfile import TemporaryDirectory
import json, os, shutil, socket, subprocess, time, urllib.request, urllib.error

here=Path(__file__).resolve().parent
# Point to the News Desk library version deployed with county editions and photo support.
library=Path(os.environ["NEWS_DESK_LIB"])
with TemporaryDirectory() as folder:
    base=Path(folder)
    web=base/"web"; web.mkdir()
    shutil.copy(here/"member-news-api.php",web)
    shutil.copy(library,web/"newsdesk-lib.php")
    (web/"member-lib.php").write_text("""<?php
function cw_config(){return ['dir'=>getenv('CW_FIXTURE_DIR')];}
function cw_json($data,$code=200){http_response_code($code);header('Content-Type: application/json');echo json_encode($data);exit;}
function cw_native_required(){if(($_SERVER['HTTP_AUTHORIZATION']??'')!=='Bearer fixture')cw_json(['error'=>'Sign in.'],401);}
""")
    stories={}
    for key,county,state,source in [('a','polk','published','manual-polk'),('b','san-jacinto','published','manual-sanjac'),('c','texas','published','texas-dshs'),('d','polk','pending','manual-polk'),('e','polk','published','manual-polk')]:
        ident=key*64
        stories[ident]={'status':state,'county':county,'source':source,'revision':ident,'issued_at':'2026-11-30T00:00:00Z','source_url':{'a':'https://example.test/article','b':'javascript:alert(1)','c':'https://example.test/texas','d':'https://example.test/private','e':'https://crimewatch.live/local/news-story-editor.php?draft=private'}[key],'publication':{'at':'2026-11-30T00:00:00Z','title':key,'summary':'Fixture story','photo':{'file':'private-path.jpg','alt':'Photo','credit':'Photographer','caption':''}}}
    (base/'crimewatch-newsdesk.json').write_text(json.dumps({'stories':stories,'policies':{},'audit':[],'key_hashes':{}}))
    with socket.socket() as server_socket:
        server_socket.bind(('127.0.0.1',0)); port=server_socket.getsockname()[1]
    run=subprocess.Popen([os.environ.get('PHP_BIN','php'),'-n','-S',f'127.0.0.1:{port}','-t',str(web)],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,env={**os.environ,'CW_FIXTURE_DIR':folder})
    def get(county='',auth=True,method='GET'):
        req=urllib.request.Request(f'http://127.0.0.1:{port}/member-news-api.php?county={county}',method=method,headers={'Authorization':'Bearer fixture'} if auth else {})
        try: res=urllib.request.urlopen(req,timeout=3)
        except urllib.error.HTTPError as error: res=error
        with res:return res.code,res.headers,json.loads(res.read())
    try:
        for i in range(40):
            try: get(); break
            except urllib.error.URLError: time.sleep(.05)
        assert get(auth=False)[0]==401
        assert get(method='POST')[0]==405
        assert get('invalid')[0]==400
        status,headers,result=get()
        assert status==200 and 'private' in headers['Cache-Control'] and 'no-store' in headers['Cache-Control']
        assert {s['title'] for s in result['stories']}=={'a','b','e'}
        assert all('file' not in s['photo'] for s in result['stories'])
        assert {s['title']:s['sourceUrl'] for s in result['stories']}=={'a':'https://example.test/article','b':None,'e':None}
        assert [s['title'] for s in get('texas')[2]['stories']]==['c']
        assert [s['title'] for s in get('polk')[2]['stories']]==['a','e']
        print('PASS: protected read-only endpoint, county filters, no pending entries or private photo paths')
    finally:
        run.terminate();run.wait(timeout=4)
