# -*- coding: utf-8 -*-
import io, json
D = json.load(io.open('_data.json', encoding='utf-8'))
data = json.dumps(dict(order=D['order'], groups=D['groups'], screens=D['screens']), ensure_ascii=False).replace('</', '<\\/')
JS = r'''
(function(){
var D = JSON.parse(document.getElementById('rv-data').textContent), $ = function(i){ return document.getElementById(i); };
var sel = $('rv-select'), stage = $('rv-stage'), cur = null;
D.groups.forEach(function(g){ var og = document.createElement('optgroup'); og.label = g[0]; g[1].forEach(function(id){ var o = document.createElement('option'); o.value = id; o.textContent = D.screens[id].title; og.appendChild(o); }); sel.appendChild(og); });
function fit(){ var k = Math.min(1, (window.innerWidth - 32) / 1180, (window.innerHeight - 52 - 32) / 820); stage.style.transform = 'scale(' + k + ')'; $('rv-wrap').style.height = Math.round(820 * k) + 'px'; $('rv-wrap').style.width = Math.round(1180 * k) + 'px'; }
function go(id, push){
  if (!D.screens[id]) id = 'T-BanHang';
  cur = id; stage.innerHTML = D.screens[id].html; sel.value = id;
  $('rv-count').textContent = (D.order.indexOf(id) + 1) + ' / ' + D.order.length;
  document.title = D.screens[id].title + ' | App sạp trên tablet';
  if (push !== false && location.hash !== '#' + id) location.hash = id;
}
function step(d){ var i = D.order.indexOf(cur) + d; if (i < 0) i = D.order.length - 1; if (i >= D.order.length) i = 0; go(D.order[i]); }
$('rv-prev').addEventListener('click', function(){ step(-1); });
$('rv-next').addEventListener('click', function(){ step(1); });
sel.addEventListener('change', function(){ go(sel.value); });
window.addEventListener('hashchange', function(){ var id = location.hash.slice(1); if (id !== cur) go(id, false); });
window.addEventListener('resize', fit);
document.addEventListener('click', function(e){
  var a = e.target.closest ? e.target.closest('a') : null;
  if (a && stage.contains(a)){ var h = a.getAttribute('href') || ''; e.preventDefault(); if (/\.dc\.html$/.test(h)) go(h.replace('.dc.html', '')); }
});
fit(); go(location.hash.slice(1) || 'T-BanHang', false);
})();
'''
HTML = '''<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mẫu giao diện app sạp trên tablet</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style>
@@CSS@@
body{padding-top:52px;background:#DDE5E0}
#rv-bar{position:fixed;top:0;left:0;right:0;z-index:1000;height:52px;box-sizing:border-box;display:flex;align-items:center;gap:12px;padding:0 16px;background:#10291F;color:#fff;font-size:13.5px}
#rv-bar .t{font-weight:600;white-space:nowrap}
#rv-bar .n{color:#C3D3CB;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0;flex:1;text-align:right}
#rv-bar button{height:34px;padding:0 12px;border:1px solid #3B5A4C;border-radius:8px;background:#183628;color:#fff;font-size:13.5px;white-space:nowrap}
#rv-select{height:34px;max-width:420px;min-width:0;flex:0 1 420px;border:1px solid #3B5A4C;border-radius:8px;background:#183628;color:#fff;font:inherit;font-size:13.5px;padding:0 8px}
#rv-count{color:#C3D3CB;white-space:nowrap}
#rv-wrap{margin:16px auto}
#rv-stage{width:1180px;height:820px;transform-origin:0 0;border-radius:22px;overflow:hidden;box-shadow:0 0 0 10px #10291F,0 30px 60px rgba(16,41,31,.35)}
@media (max-width:900px){#rv-bar .n,#rv-bar .t{display:none}}
</style>
</head>
<body>
<div id="rv-bar"><span class="t">App sạp trên tablet, màn ngang</span><button id="rv-prev" type="button" aria-label="Màn hình trước">Trước</button><select id="rv-select" aria-label="Chọn màn hình"></select><button id="rv-next" type="button" aria-label="Màn hình sau">Sau</button><span id="rv-count"></span><span class="n">Bấm thanh bên trái và các nút trong mẫu để đi tiếp như khi dùng thật. Số liệu là minh họa.</span></div>
<div id="rv-wrap"><div id="rv-stage"></div></div>
<script type="application/json" id="rv-data">@@DATA@@</script>
<script>@@JS@@</script>
</body>
</html>
'''
out = HTML.replace('@@CSS@@', D['css']).replace('@@DATA@@', data).replace('@@JS@@', JS)
import sys; sys.path.insert(0, '/home/claude/assets'); from embed import embed
out = embed(out, '/_blob/627591d1093ec1e6f43efa54f682ca10')
io.open('Mau-giao-dien-app-sap-tablet.html', 'w', encoding='utf-8').write(out)
print(len(out), 'bytes')
