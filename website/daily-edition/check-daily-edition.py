"""Isolated HTTP test against real release-branch member/audience/ads helpers.
Set PHP (optionally with flags) to a CLI with PDO SQLite. No production connections.
"""
from pathlib import Path
from tempfile import TemporaryDirectory
from urllib.request import build_opener, HTTPCookieProcessor, Request, HTTPRedirectHandler
from urllib.error import HTTPError, URLError
from urllib.parse import urlencode
from http.cookiejar import CookieJar, Cookie
import hashlib, json, os, re, shlex, shutil, socket, sqlite3, subprocess, time
from datetime import datetime, timezone, timedelta

here = Path(__file__).resolve().parent
repo = here.parent.parent
php = shlex.split(os.environ.get('PHP','php'))
helper_dir = Path(os.environ.get('CW_DE_MEMBER_LIBS',repo/'community-ui'))
now = datetime.now(timezone.utc)
recent = lambda minutes: (now+timedelta(minutes=minutes)).isoformat(timespec='seconds')
def row(key, county, title, offset, **extra):
    return dict(revision=key*64,county=county,title=title,at=recent(offset),summary='Original editorial story.', status='published',**extra)
stories = [
    row('a','polk','Polk council fixture',-10,source_url='https://example.test/original?a=one&b=two',photo={'alt':'Town square','credit':'Fixture photographer'}),
    row('b','san-jacinto','San Jacinto fixture',-12,source_url='javascript:alert(1)'),
    row('c','texas','Texas fixture',-11),
    row('d','polk','Not published private fixture',-2),
    row('e','polk','Future fixture',20),
    row('f','polk','<script>alert(1)</script>',-14),
    row('1','polk','Retired private fixture',-2),
]
stories[3]['status']='pending';stories[-1]['status']='retired'
with TemporaryDirectory() as sandbox:
    root=Path(sandbox);web=root/'web'; data=root/'private'; sessions=root/'sessions'
    for folder in (web,data,sessions):folder.mkdir()
    for name in ('daily-edition.php','daily-edition-core.php','daily-edition.css'):
        shutil.copy(here/name,web/name)
    for name in ('member-lib.php','audience-lib.php','ads-lib.php'):shutil.copy(helper_dir/name,web/name)
    # Substitutes only the projection boundary; the official News Desk schema and live route are separate verification.
    (web/'newsdesk-lib.php').write_text("""<?php
    function nd_store($dir,$callback){return $callback(json_decode(file_get_contents($dir.'/approved-fixture.json'),true));}
    function nd_reader_rows($store,$county){$out=[];foreach($store['stories'] as $s){if($s['status']!=='published'||$s['county']!==$county)continue;$out[]=$s['publication']+['county'=>$s['county'],'source'=>'Fixture agency'];}return $out;}
    """)
    (data/'config.json').write_text(json.dumps({'secret':'isolated-fixture-secret'}))
    (data/'approved-fixture.json').write_text(json.dumps({'stories':{s['revision']:{**s, 'publication':{'title':s['title'],'summary':s['summary'],'at':s['at'], **({'photo':s['photo']} if 'photo' in s else {})}} for s in stories}}))
    env={**os.environ,'CW_ADS_DIR':str(data),'CW_ADS_TEST':'1'}
    subprocess.run(php+['-r','require $argv[1]; cw_member_db();',str(web/'member-lib.php')],env=env,check=True,capture_output=True)
    dbpath=data/'advertising.sqlite'
    token1='d'*64;token2='e'*64
    conn=sqlite3.connect(dbpath)
    for number,county,token in [(1,'polk',token1),(2,'san-jacinto',token2)]:
        name='Billy Duke' if number==1 else 'reader2@example.test'
        conn.execute('insert into readers(id,email,name,area,created_at,verified_at) values(?,?,?,?,?,?)',(number,f'reader{number}@example.test',name,county,recent(-50),recent(-40)))
        conn.execute('insert into member_tokens values(?,?,?,?)',(hashlib.sha256(token.encode()).hexdigest(),number,int(time.time())+3600,int(time.time())))
    conn.commit();conn.close()
    with socket.socket() as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    server=subprocess.Popen(php+['-d',f'session.save_path={sessions}','-S',f'127.0.0.1:{port}','-t',str(web)],env=env,stdout=subprocess.PIPE,stderr=subprocess.STDOUT)
    class NoRedirect(HTTPRedirectHandler):
        def redirect_request(self,*args,**kwargs): return None
    def client(token=None):
        jar=CookieJar()
        if token:
            jar.set_cookie(Cookie(0,'CWREADER',token,None,False,'127.0.0.1',True,False,'/',True,False,None,True,None,None,{}))
        return build_opener(HTTPCookieProcessor(jar),NoRedirect())
    def request(opener,url='/daily-edition.php',form=None,method=None):
        data=urlencode(form,doseq=True).encode() if form is not None else None
        try:r=opener.open(Request(f'http://127.0.0.1:{port}'+url,data=data,method=method),timeout=2)
        except HTTPError as e:r=e
        with r:return r.code,r.headers,r.read().decode()
    try:
        for attempt in range(100):
            try:
                code,headers,body=request(client());break
            except URLError:
                if server.poll() is not None:raise RuntimeError(server.stdout.read().decode())
                time.sleep(.04)
        else:raise RuntimeError('Fixture PHP server did not start.')
        assert code==303 and headers['Location']=='account.php' and 'Polk council fixture' not in body
        assert 'no-store' in headers['Cache-Control']
        assert request(client(),'/daily-edition.php?story='+'a'*64)[0]==303
        assert request(client(),form={'county':'all','sections[]':['local']})[0]==401
        first,second=client(token1),client(token2)
        code,headers,body=request(first)
        assert code==200 and 'Polk council fixture' in body and 'San Jacinto fixture' not in body
        assert 'Prepared for Billy' in body and 'Billy Duke' not in body and 'reader1@example.test' not in body
        assert 'Lead story' in body and 'Texas fixture' in body and 'Texas Legislation' in body
        assert 'Future fixture' not in body and '&lt;script&gt;alert(1)&lt;/script&gt;' in body and '<script>alert(1)</script>' not in body
        assert 'no-store' in headers['Cache-Control'] and 'noindex' in headers['X-Robots-Tag']
        conn=sqlite3.connect(dbpath)
        assert not conn.execute("select 1 from sqlite_master where name='cw_daily_edition_prefs'").fetchone()
        conn.close()
        csrf=re.search(r'name="csrf" value="([^"]+)"',body).group(1)
        assert request(first,form={'csrf':'bad','county':'all','sections[]':['local']})[0]==403
        assert request(first,form={'csrf':csrf,'county':'all','sections[]':['local','local']})[0]==422
        assert request(first,form={'csrf':csrf,'county':'texas','sections[]':['local']})[0]==422
        assert request(first,form={'csrf':csrf,'county':'san-jacinto','sections[]':['devotional','local','legislation','']})[0]==303
        code,_,body=request(first,'/daily-edition.php?saved=1')
        assert code==200 and 'Your edition preferences are saved.' in body
        assert body.index('id="section-devotional"')<body.index('id="section-local"')<body.index('id="section-legislation"')
        assert 'San Jacinto fixture' in body and 'Polk council fixture' not in body and 'id="section-texas"' not in body
        _,_,body=request(second)
        assert 'id="section-texas"' in body and 'id="section-devotional"' not in body
        assert 'Prepared for' not in body and 'reader2@example.test' not in body and 'Billy' not in body
        code,_,body=request(first,'/daily-edition.php?story='+'a'*64)
        assert code==200 and 'Original editorial story.' in body and 'https://example.test/original?a=one&amp;b=two' in body
        assert 'Prepared for' not in body
        assert 'news-photo.php?story='+'a'*64 in body and 'Fixture photographer' in body
        code,_,body=request(first,'/daily-edition.php?story='+'b'*64)
        assert code==200 and 'Open original source' not in body
        for key in ('d','1','e'):
            code,_,body=request(first,'/daily-edition.php?story='+key*64)
            assert code==404 and 'private fixture' not in body and 'Future fixture' not in body
        assert request(first,'/daily-edition.php?story[]=bad')[0]==404
        assert request(first,method='PUT')[0]==405
        code,_,_ = request(first,method='HEAD');assert code==200
        conn=sqlite3.connect(dbpath)
        assert conn.execute('select count(*) from cw_daily_edition_prefs where reader_id=1').fetchone()==(1,)
        conn.execute('delete from readers where id=1');conn.commit()
        assert conn.execute('select count(*) from cw_daily_edition_prefs where reader_id=1').fetchone()==(0,)
        conn.close()
        assert request(first)[0]==303
        print('PASS: authenticated entry and detail, approved-only story projection, source safety, no anonymous or draft leakage, county/ordered section persistence, CSRF/validation, account isolation and preference cleanup.')
    finally:
        server.terminate()
        try:server.wait(timeout=4)
        except subprocess.TimeoutExpired:server.kill();server.wait(2)
