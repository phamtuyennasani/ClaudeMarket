# -*- coding: utf-8 -*-
# Nhung anh dang nhap vao tep HTML doc lap: bang thiet ke dung /_blob/<id>, tep gui khach dung data URI.
import base64, io
GIF = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw=='
def embed(out, blob_url, path='/home/claude/assets/auth-market.webp'):
    assert blob_url in out, blob_url
    uri = 'data:image/webp;base64,' + base64.b64encode(io.open(path, 'rb').read()).decode('ascii')
    js = ("<script>(function(){var A='%s';function fix(){document.querySelectorAll('img[data-auth]').forEach(function(i){if(i.getAttribute('src')!==A)i.setAttribute('src',A);});}"
          "fix();new MutationObserver(fix).observe(document.documentElement,{childList:true,subtree:true});})();</script>") % uri
    out = out.replace(blob_url, GIF)
    i = out.rindex('</body>')
    return out[:i] + js + '\n' + out[i:]
