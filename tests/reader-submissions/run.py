#!/usr/bin/env python3
"""Local-only HTTP fixture. Usage: PHP_BIN=/path/to/php python3 tests/reader-submissions/run.py."""
from contextlib import closing
from datetime import date, timedelta
from pathlib import Path
from tempfile import TemporaryDirectory
import base64, http.client, os, re, shutil, socket, subprocess, time, urllib.parse

root = Path(__file__).resolve().parents[2]
source = root / "community-ui"
png = base64.b64decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/X90AAAAASUVORK5CYII=")
boundary = "cwrs-fixture-boundary"

def multipart(fields, media=None):
    out = b""
    for key, value in fields.items():
        out += (f"--{boundary}\r\nContent-Disposition: form-data; name=\"{key}\"\r\n\r\n{value}\r\n").encode()
    if media is not None:
        name, kind, data = media
        out += (f"--{boundary}\r\nContent-Disposition: form-data; name=\"media\"; filename=\"{name}\"\r\nContent-Type: {kind}\r\n\r\n").encode() + data + b"\r\n"
    return out + (f"--{boundary}--\r\n").encode()

with TemporaryDirectory() as temp:
    base = Path(temp)
    web = base / "www"; web.mkdir()
    private = base / "private"; private.mkdir()
    for name in ["reader-submissions.php","reader-submissions-lib.php","reader-submission-terms.php","reader-submissions.css"]:
        shutil.copy(source / name, web)
    (web / "member-lib.php").write_text("""<?php
function cw_session(): void { if(session_status()!==PHP_SESSION_ACTIVE)session_start();$_SESSION['csrf']='fixture-csrf'; }
function cw_reader(): ?array { return ($_SERVER['HTTP_X_FIXTURE_ROLE']??'')==='reader' ? ['id'=>(int)($_SERVER['HTTP_X_FIXTURE_MEMBER']??1)] : null; }
function cw_owner_signed(): bool { return ($_SERVER['HTTP_X_FIXTURE_ROLE']??'')==='owner'; }
function cw_config(): array {return ['dir'=>getenv('CWRS_FIXTURE_PRIVATE')];}
""")
    with closing(socket.socket()) as s:
        s.bind(("127.0.0.1",0)); port=s.getsockname()[1]
    env = {**os.environ,"CWRS_FIXTURE_PRIVATE":str(private)}
    with (base/"server.log").open("wb") as log:
        server = subprocess.Popen([os.environ.get("PHP_BIN","php"),"-d","upload_max_filesize=24M","-d","post_max_size=26M","-S",f"127.0.0.1:{port}","-t",str(web)],stdout=log,stderr=subprocess.STDOUT,env=env)
        def call(path="/reader-submissions.php", role="", method="GET", data=None, media=None, member=1):
            headers={"X-Fixture-Role":role,"X-Fixture-Member":str(member)}
            if data is not None:
                if media is None:
                    body=urllib.parse.urlencode(data).encode()
                    headers["Content-Type"]="application/x-www-form-urlencoded"
                else:
                    body=multipart(data,media)
                    headers["Content-Type"]="multipart/form-data; boundary="+boundary
            else:
                body=None
            with closing(http.client.HTTPConnection("127.0.0.1",port,timeout=5)) as c:
                c.request(method,path,body,headers); rr=c.getresponse()
                return rr.status,dict(rr.getheaders()),rr.read()
        try:
            for _ in range(80):
                try: call(); break
                except OSError: time.sleep(.05)
            fields={"csrf":"fixture-csrf","action":"submit","headline":"Road repair & detour","county":"polk","event_date":str(date.today()-timedelta(days=1)),"location":"Livingston","facts":"The reader reports an alternate route. <script>not markup</script>","evidence":"Ask the city","source_url":"https://example.test/notice"}
            upload=("picture.png","image/png",png)
            assert call()[0]==401
            assert call(role="owner")[0]==401
            assert call("?".join(["/reader-submissions.php","queue=1"]),role="reader")[0]==401
            status,headers,form=call(role="reader")
            assert status==200 and "private" in headers["Cache-Control"]
            assert b'name="owns_media" value="1">' in form and b"Only upload what you own" in call("/reader-submission-terms.php")[2]
            assert call(role="reader",method="POST",data={**fields,"csrf":"wrong"})[0]==403
            for bad in [{"event_date":"2026-02-31"},{"source_url":"javascript:alert(1)"},{"source_url":"https://someone@example.test/doc"},{"county":"invalid"},{"evidence":"","source_url":""}]:
                assert call(role="reader",method="POST",data={**fields,**bad})[0]==422, bad
            assert call(role="reader",method="POST",data={**fields,"terms_version":"2026-12-01-v1"},media=upload)[0]==422
            assert call(role="reader",method="POST",data={**fields,"owns_media":"1","terms_version":"old"},media=upload)[0]==422
            attested={**fields,"owns_media":"1","terms_version":"2026-12-01-v1"}
            assert call(role="reader",method="POST",data=attested,media=("payload.php","image/png",b"<?php echo 1;"))[0]==422
            assert call(role="reader",method="POST",data=attested,media=upload)[0]==303
            assert call(role="reader",method="POST",data={**fields,"headline":"Second story"})[0]==303
            assert call(role="reader",method="POST",data={**fields,"headline":"Third story"})[0]==303
            assert call(role="reader",method="POST",data={**fields,"headline":"Rate limit"})[0]==422
            q="/reader-submissions.php?queue=1"
            status,_,review=call(q,role="owner")
            assert status==200 and b"Road repair &amp; detour" in review and b"&lt;script&gt;" in review and b"<script>" not in review
            hit=re.search(rb"\?media=([a-f0-9]{32})",review); assert hit,review
            story=hit.group(1).decode(); path=f"/reader-submissions.php?media={story}"
            assert call(path)[0]==401 and call(path,role="reader",member=2)[0]==401
            assert call("/../private/reader-submissions-v1/"+story+".upload")[0] in (400,404)
            status,headers,body=call(path,role="owner")
            assert status==200 and headers["Content-Type"]=="application/octet-stream" and body==png
            decision={"csrf":"fixture-csrf","action":"review","id":story,"decision":"approved","decision_note":"Evidence checked for editing."}
            assert call(q,role="reader",method="POST",data=decision)[0]==401
            assert call(q,role="owner",method="POST",data=decision)[0]==422
            assert call(q,role="owner",method="POST",data={**decision,"reviewed":"1"})[0]==303
            assert call(q,role="owner",method="POST",data={**decision,"reviewed":"1"})[0]==422
            assert b"Road repair" not in call(q,role="owner")[2]
            assert b"Road repair" in call(q+"&status=approved",role="owner")[2]
            assert not (private/"crimewatch-newsdesk.json").exists()
            assert not list(web.glob("*.upload"))
            assert "no-store" in call(path,role="owner")[1]["Cache-Control"]
            print("PASS reader submission, rights and CSRF gates, content validation, owner-only private queue/download, decision persistence without publication, per-reader rate limit")
        finally:
            server.terminate();server.wait(timeout=6)
