# -*- coding: utf-8 -*-
import io, json, re, hashlib, contextlib
with contextlib.redirect_stdout(io.StringIO()):
    exec(io.open('screens4.py', encoding='utf-8').read())
    exec(io.open('layout5.py', encoding='utf-8').read())
t = THEME['light']
KEYHREF = dict((key, href) for label, items in NAV for (name, icon, href, key, badge) in items if key)
shell = SHELL2[SHELL2.index('<div style="position:relative;display:flex'):SHELL2.index('</x-dc>')]
shell = shell.replace('@@NAV@@', nav(t, '', 'Main.dc.html')).replace('@@OVERLAY@@', '<div id="rv-overlay"></div>').replace('@@CRUMBS@@', '<span id="rv-crumbs" style="display:contents"></span>').replace('@@MAIN@@', '<div id="rv-main" style="flex:1;display:flex;flex-direction:column;min-width:0"></div>')
css = HEAD0[HEAD0.index('<style>') + 7:HEAD0.index('</style>')].replace('@@PADX@@', 'var(--px)').replace('@@PADY@@', 'var(--py)')
for k, v in t.items():
    shell = shell.replace('@@%s@@' % k, v); css = css.replace('@@%s@@' % k, v)
shell = icons(shell).replace('min-height:100vh', 'min-height:calc(100vh - 52px)')
assert '@@' not in shell and '@@' not in css
blobs = {}
def put(txt):
    k = hashlib.md5(txt.encode('utf-8')).hexdigest()[:8]
    blobs[k] = txt
    return k
screens, groups = [], []
for pid, pname, cols in PAGES:
    ids = []
    for fn, code, kids in cols:
        for f, parent in [(fn, None)] + [(k, fn) for k in kids]:
            s = SRC[f]
            sid = f.replace('.dc.html', '')
            main = icons(s['main']).replace('min-height:100vh', 'min-height:calc(100vh - 52px)')
            screens.append(dict(id=sid, title=boards[f]['title'], main=put(main), overlay=put(icons(s['overlay'])) if s['overlay'] else '', logic=put(s['logic']),
                                pop=s.get('pop', ''), px=s['padx'], py=s['pady'], crumbs=s['crumbs'], nav=KEYHREF.get(s['active'], ''), limit=s.get('limit'), bare=bool(s['bare']), parent=(parent or '').replace('.dc.html', '')))
            ids.append(sid)
    groups.append(dict(name=pname, ids=ids))
data = json.dumps(dict(screens=screens, groups=groups, blobs=blobs, active=t['ACTIVE'], desc=DESC, confirms=dict((k, icons(v)) for k, v in CONF_HTML.items()), done=CONF_DONE), ensure_ascii=False).replace('</', '<\\/')
JS = r'''
(function(){
var D = JSON.parse(document.getElementById('rv-data').textContent);
var byId = {}, order = [];
D.screens.forEach(function(s){ byId[s.id] = s; order.push(s.id); });
var $ = function(id){ return document.getElementById(id); };
var shellEl = $('rv-shell'), bareEl = $('rv-bare'), mainEl = $('rv-main'), ovEl = $('rv-overlay'), sel = $('rv-select');
D.groups.forEach(function(g){
  var og = document.createElement('optgroup'); og.label = g.name;
  g.ids.forEach(function(id){ var o = document.createElement('option'); o.value = id; o.textContent = byId[id].title; og.appendChild(o); });
  sel.appendChild(og);
});
function get(scope, path){
  path = path.trim();
  if (path === 'true') return true;
  if (path === 'false') return false;
  var o = scope, parts = path.split('.');
  for (var i = 0; i < parts.length; i++){ if (o == null) return undefined; o = o[parts[i]]; }
  return o;
}
function sub(str, scope){ return str.replace(/\{\{([^}]+)\}\}/g, function(m, p){ var v = get(scope, p); return v == null ? '' : String(v); }); }
function strip(v){ return v.replace(/[{}]/g, ''); }
function render(node, scope, out){
  if (node.nodeType === 3){ out.appendChild(document.createTextNode(sub(node.nodeValue, scope))); return; }
  if (node.nodeType !== 1) return;
  var tag = node.localName, i, kids = node.childNodes;
  if (tag === 'sc-for'){
    var list = get(scope, strip(node.getAttribute('list'))) || [], as = node.getAttribute('as');
    list.forEach(function(it){ var s = Object.create(scope); s[as] = it; for (var j = 0; j < kids.length; j++) render(kids[j], s, out); });
    return;
  }
  if (tag === 'sc-if'){ if (get(scope, strip(node.getAttribute('value')))) for (i = 0; i < kids.length; i++) render(kids[i], scope, out); return; }
  var el = node.cloneNode(false), attrs = Array.prototype.slice.call(node.attributes);
  attrs.forEach(function(a){
    if (a.name.indexOf('on') === 0){
      el.removeAttribute(a.name);
      var m = /^\{\{([^}]+)\}\}$/.exec(a.value.trim());
      if (m){ var fn = get(scope, m[1]); if (typeof fn === 'function') el.addEventListener(a.name.slice(2), function(){ fn(); }); }
    } else if (a.value.indexOf('{{') >= 0) el.setAttribute(a.name, sub(a.value, scope));
  });
  out.appendChild(el);
  for (i = 0; i < kids.length; i++) render(kids[i], scope, el);
}
var menus = {}, qEl = shellEl.querySelector('[data-q]'), selIdx = 0, hits = [];
Array.prototype.forEach.call(shellEl.querySelectorAll('[data-menu]'), function(m){ menus[m.getAttribute('data-menu')] = m; });
function closeMenus(){ for (var k in menus) menus[k].style.display = 'none'; }
function openMenu(k){ closeMenus(); menus[k].style.display = 'block'; if (k === 'search') fill(); }
function norm(s){ return s.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/g, 'd'); }
var IDX = [];
Array.prototype.forEach.call(shellEl.querySelectorAll('nav a'), function(a){
  var p = a.previousElementSibling, h = a.getAttribute('href');
  while (p && p.tagName !== 'DIV') p = p.previousElementSibling;
  var svg = a.querySelector('svg').cloneNode(true); svg.setAttribute('width', '18'); svg.setAttribute('height', '18');
  IDX.push({ href: h, title: a.querySelector('span').textContent, group: p ? p.textContent : 'Trang chính', desc: D.desc[h] || '', icon: svg.outerHTML });
});
var ARROW = '<span style="color:#55635C;display:flex"><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg></span>';
function esc(s){ return s.replace(/&/g, '&amp;').replace(/</g, '&lt;'); }
function fill(){
  var raw = qEl.value.trim().toLowerCase(), acc = /[^\x00-\x7f]/.test(raw), q = acc ? raw : norm(raw), list = menus.search.querySelector('[data-list]');
  hits = IDX.filter(function(x){ var t = x.title + ' ' + x.group + ' ' + x.desc; return !q || (acc ? t.toLowerCase() : norm(t)).indexOf(q) >= 0; }).slice(0, 6);
  if (selIdx >= hits.length) selIdx = 0;
  list.innerHTML = hits.length ? hits.map(function(x, i){
    var on = i === selIdx;
    return '<a href="' + x.href + '" style="display:flex;align-items:center;gap:12px;padding:9px 12px;border-radius:10px;color:#14201A;' + (on ? 'background:#E9F0EC;box-shadow:inset 3px 0 0 #0D8558' : '') + '"><span style="width:38px;height:38px;border-radius:10px;background:' + (on ? '#D5E5DC' : '#EEF2F0') + ';color:#0B6B47;display:flex;align-items:center;justify-content:center;flex:none">' + x.icon + '</span><span style="flex:1;min-width:0;line-height:1.35"><span style="display:block;font-size:14.5px;font-weight:600">' + esc(x.title) + '</span><span style="display:block;font-size:12.5px;color:#55635C">' + esc(x.group) + ' · ' + esc(x.desc) + '</span></span>' + (on ? '<span style="font-size:12px;font-weight:600;border-radius:12px;padding:3px 10px;background:#DDF3E6;color:#0B6B47;white-space:nowrap">Đang chọn</span>' : ARROW) + '</a>';
  }).join('') : '<div style="padding:18px 12px;font-size:13.5px;color:#55635C">Không tìm thấy chức năng phù hợp. Thử gõ từ khác, ví dụ: phiếu, nợ, ca.</div>';
  menus.search.querySelector('[data-count]').textContent = hits.length + ' kết quả';
}
qEl.addEventListener('focus', function(){ selIdx = 0; openMenu('search'); });
qEl.addEventListener('input', function(){ selIdx = 0; openMenu('search'); });
qEl.addEventListener('keydown', function(e){
  if (e.key === 'ArrowDown'){ e.preventDefault(); selIdx = Math.min(selIdx + 1, hits.length - 1); fill(); }
  else if (e.key === 'ArrowUp'){ e.preventDefault(); selIdx = Math.max(selIdx - 1, 0); fill(); }
  else if (e.key === 'Enter' && hits[selIdx]){ e.preventDefault(); qEl.blur(); go(hits[selIdx].href.replace('.dc.html', '')); }
  else if (e.key === 'Escape'){ closeMenus(); qEl.blur(); }
});
Array.prototype.forEach.call(shellEl.querySelectorAll('[data-trigger]'), function(b){
  b.addEventListener('click', function(){ var k = b.getAttribute('data-trigger'); if (menus[k].style.display === 'block') closeMenus(); else openMenu(k); });
});
document.addEventListener('mousedown', function(e){ if (!e.target.closest('[data-menu]') && !e.target.closest('[data-trigger]') && !e.target.closest('[data-q]')) closeMenus(); });
var cur = null, inst = null, tplMain = document.createElement('template'), tplOv = document.createElement('template');
function paint(){
  var vals = inst.renderVals(), target = cur.bare ? bareEl : mainEl;
  var frag = document.createDocumentFragment();
  render2(tplMain, vals, frag);
  target.textContent = ''; target.appendChild(frag);
}
function render2(tpl, vals, out){ var k = tpl.content.childNodes; for (var i = 0; i < k.length; i++) render(k[i], vals, out); }
function go(id, push){
  if (!byId[id]) id = 'Main';
  cur = byId[id];
  var C = (0, eval)('(class {' + D.blobs[cur.logic] + '})');
  inst = new C();
  inst.setState = function(s){
    if (JSON.stringify(s) === JSON.stringify(this.state)) return;
    var old = this.state || {}, onlyHover = true, k;
    for (k in s) if (s[k] !== old[k] && k !== 'hover' && k !== 'hk') onlyHover = false;
    for (k in old) if (!(k in s)) onlyHover = false;
    var box = cur.bare ? bareEl : shellEl;
    box.classList.toggle('soft', onlyHover); box.classList.toggle('chg', !onlyHover); box.classList.toggle('nopop', !(s.open && !old.open));
    this.state = s; paint();
  };
  shellEl.classList.remove('soft', 'chg', 'nopop'); bareEl.classList.remove('soft', 'chg', 'nopop');
  closeMenus(); qEl.value = ''; closeConfirm();
  if (cur.pop){ if (cur.pop === 'search') qEl.value = 'tồn'; openMenu(cur.pop); }
  tplMain.innerHTML = D.blobs[cur.main];
  shellEl.style.display = cur.bare ? 'none' : 'block';
  bareEl.style.display = cur.bare ? 'block' : 'none';
  document.documentElement.style.setProperty('--px', cur.px);
  document.documentElement.style.setProperty('--py', cur.py);
  paint();
  ovEl.textContent = '';
  if (cur.overlay){ tplOv.innerHTML = D.blobs[cur.overlay]; var f = document.createDocumentFragment(); render2(tplOv, {}, f); ovEl.appendChild(f); }
  $('rv-crumbs').innerHTML = cur.crumbs;
  var links = shellEl.querySelectorAll('nav a');
  for (var i = 0; i < links.length; i++){
    var a = links[i];
    if (a.dataset.base === undefined) a.dataset.base = a.getAttribute('style') || '';
    a.setAttribute('style', (a.getAttribute('href') === cur.nav ? a.dataset.base + ';' + D.active : a.dataset.base) + (cur.limit && cur.limit.allow.indexOf(a.getAttribute('href')) < 0 ? ';display:none' : ''));
  }
  if (links.length){ var kids = links[0].parentNode.children, lab = null, vis = 0, j;
    for (j = 0; j <= kids.length; j++){ var el = kids[j];
      if (!el || el.tagName !== 'A'){ if (lab) lab.style.display = vis ? '' : 'none'; lab = el && el.tagName === 'DIV' && el.nextElementSibling && el.nextElementSibling.tagName === 'A' ? el : null; vis = 0; }
      else if (el.style.display !== 'none') vis++; } }
  var who = cur.limit || {ini: 'AD', name: 'Admin', role: 'Chủ đầu mối'}; if (!go.u){ go.u = {}; Array.prototype.forEach.call((links.length ? links[0].closest('nav') : shellEl).querySelectorAll('span'), function(sp){ var tx = sp.textContent; if (sp.children.length === 0 && (tx === 'AD' || tx === 'Admin' || tx === 'Chủ đầu mối')) go.u[tx === 'AD' ? 'ini' : tx === 'Admin' ? 'name' : 'role'] = sp; }); }
  ['ini', 'name', 'role'].forEach(function(k){ if (go.u[k]) go.u[k].textContent = who[k]; });
  sel.value = id;
  $('rv-count').textContent = (order.indexOf(id) + 1) + ' / ' + order.length;
  document.title = cur.title + ' | Mẫu giao diện CRM chợ đầu mối';
  if (push !== false && location.hash !== '#' + id) location.hash = id;
  window.scrollTo(0, 0);
}
function step(d){ var i = order.indexOf(cur.id) + d; if (i < 0) i = order.length - 1; if (i >= order.length) i = 0; go(order[i]); }
$('rv-prev').addEventListener('click', function(){ step(-1); });
$('rv-next').addEventListener('click', function(){ step(1); });
sel.addEventListener('change', function(){ go(sel.value); });
window.addEventListener('hashchange', function(){ var id = location.hash.slice(1); if (cur && id !== cur.id) go(id, false); });
var cfEl = $('rv-confirm'), toastEl = $('rv-toast'), toastT = 0, cfOk = null;
function toast(msg){ toastEl.querySelector('span').textContent = msg; toastEl.classList.add('on'); clearTimeout(toastT); toastT = setTimeout(function(){ toastEl.classList.remove('on'); }, 3200); }
function confirmBox(id, after){ cfEl.innerHTML = D.confirms[id]; cfEl.style.display = 'flex'; cfOk = function(){ toast(D.done[id]); if (after) after(); }; var b = cfEl.querySelector('[data-act=cancel]'); if (b) b.focus(); }
function closeConfirm(){ cfEl.style.display = 'none'; cfEl.innerHTML = ''; cfOk = null; }
cfEl.addEventListener('click', function(e){
  var b = e.target.closest('button');
  if (e.target === cfEl || (b && b.getAttribute('data-act') === 'cancel')){ closeConfirm(); return; }
  if (b && b.getAttribute('data-act') === 'alt'){ closeConfirm(); toast('Đã lưu nháp'); return; }
  if (b && b.getAttribute('data-act') === 'ok'){ var f = cfOk; closeConfirm(); if (f) f(); }
});
document.addEventListener('keydown', function(e){ if (e.key === 'Escape' && cfEl.style.display === 'flex') closeConfirm(); });
document.addEventListener('change', function(e){ var t = e.target; if (t.matches && t.matches('#rv-main input[aria-label^="Giá báo"]') && cur.id === 'PhieuNhap-ChiTiet') confirmBox('X05'); else if (t.matches && t.matches('#rv-main input[aria-label^="Giá bán mặc định"]') && cur.id === 'PhieuNhap-ChiTiet') confirmBox('X18'); });
function back(){ if (cur.parent) go(cur.parent); }
function pick(b){
  var t = b.textContent.trim(), al = b.getAttribute('aria-label') || '', inOv = ovEl.contains(b);
  if (cur.bare) return null;
  if (al === 'Đăng xuất') return ['X16', function(){ go('DangNhap'); }];
  if (t === 'Xóa dòng') return ['X04'];
  if (t === 'Gửi cho sạp') return ['X01', function(){ go('PhieuNhap-ChiTiet-ChoNhan'); }];
  if (t === 'Cập nhật đã nhận hàng') return ['X06', function(){ go('PhieuNhap-ChiTiet-NhanThieu'); }];
  if (t === 'Lưu điều chỉnh') return ['X07', back];
  if (t === 'Lưu thay đổi') return cur.id === 'PhieuNhap-Sua' ? ['X02', function(){ go('PhieuNhap-ChiTiet-ChoNhan'); }] : cur.id === 'H18-KhachSi-Sua' ? ['X20', back] : cur.id === 'N03-SuaSanPham' ? ['X08', back] : null;
  if (t === 'Ngừng khách') return ['X19', back];
  if (t === 'Ngừng' && cur.id === 'DM-SanPham') return ['X09'];
  if (al.indexOf('Xóa quy cách') === 0) return ['X11'];
  if (t === 'Mở khóa') return [cur.id === 'NV-DauMoi' ? 'X22' : 'X12'];
  if (t === 'Lưu quyền') return ['X21', function(){ go('NV-DauMoi'); }];
  if (t === 'Mở lại') return ['X17'];
  if (t === 'Đặt lại mật khẩu' && inOv) return [cur.id === 'H20-DatLaiMatKhauNVDauMoi' ? 'X23' : 'X13', back];
  if (t === 'Gửi thông báo') return ['X14', function(){ go('ThongBao-DaGui'); }];
  if (t === 'Lưu cài đặt') return ['X15'];
  return null;
}
document.addEventListener('click', function(e){
  var pb = e.target.closest ? e.target.closest('button') : null;
  if (pb && cur && !pb.closest('#rv-bar') && !pb.closest('#rv-confirm')){
    var c = pick(pb);
    if (c){ e.preventDefault(); confirmBox(c[0], c[1]); return; }
    var tx = pb.textContent.trim();
    if (!cur.bare && tx === 'Ngừng' && cur.id === 'DM-Sap'){ go('H15-NgungSap'); return; }
    if (!cur.bare && tx === 'Khóa'){ go('H16-KhoaNhanVien'); return; }
    if (!cur.bare && tx === 'Thử lại'){ toast('Đang tải lại dữ liệu'); return; }
    if (!cur.bare && tx === 'Bỏ thay đổi'){ go('PhieuNhap-ChiTiet-ChoNhan'); return; }
    if (!cur.bare && tx === 'Lưu nháp'){ toast('Đã lưu nháp phiếu PN-081226-04'); return; }
    if (cur.parent && ovEl.contains(pb) && /background:#(0D8558|B42318)/.test(pb.getAttribute('style') || '')){ toast('Đã thực hiện: ' + tx + '. Đây là mẫu minh họa nên dữ liệu không đổi.'); go(cur.parent); return; }
  }
  var a = e.target.closest ? e.target.closest('a') : null;
  if (a && !a.closest('#rv-bar')){
    var h = a.getAttribute('href') || '';
    if (/\.dc\.html$/.test(h)){ e.preventDefault(); go(h.replace('.dc.html', '')); return; }
    if (h === '#' || h === ''){ e.preventDefault(); return; }
  }
  var b = e.target.closest ? e.target.closest('button') : null;
  if (b && cur){
    if (cur.parent && ovEl.contains(b) && (b.getAttribute('aria-label') === 'Đóng' || /^(Hủy|Giữ phiếu|Giữ sạp hoạt động)$/.test(b.textContent.trim()))){ go(cur.parent); return; }
    if (cur.bare && b.textContent.trim() === 'Đăng nhập'){ go('Main'); return; }
    if (b.getAttribute('aria-label') === 'Đăng xuất'){ go('DangNhap'); return; }
  }
});
go(location.hash.slice(1) || 'Main', false);
})();
'''
HTML = '''<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Mẫu giao diện CRM chợ đầu mối</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<style>
:root{--px:14px;--py:11px}
@@CSS@@
body{padding-top:52px}
[data-pop]{animation:rv-pop .18s cubic-bezier(.2,.8,.2,1) backwards}
.nopop [data-pop]{animation:none}
.chg main>*{animation:none}
.soft *,.soft *::before{animation:none !important}
#rv-bar{position:fixed;top:0;left:0;right:0;z-index:1000;height:52px;box-sizing:border-box;display:flex;align-items:center;gap:12px;padding:0 16px;background:#10291F;color:#fff;font-size:13.5px}
#rv-bar .t{font-weight:600;white-space:nowrap}
#rv-bar .n{color:#C3D3CB;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;min-width:0;flex:1;text-align:right}
#rv-bar button{height:34px;padding:0 12px;border:1px solid #3B5A4C;border-radius:8px;background:#183628;color:#fff;font-size:13.5px;white-space:nowrap}
#rv-bar button:hover{background:#1F4A38}
#rv-select{height:34px;max-width:420px;min-width:0;flex:0 1 420px;border:1px solid #3B5A4C;border-radius:8px;background:#183628;color:#fff;font:inherit;font-size:13.5px;padding:0 8px}
#rv-confirm{position:fixed;inset:0;z-index:900;display:none;align-items:flex-start;justify-content:center;padding:160px 16px 16px;background:rgba(16,41,31,.5);animation:rv-fade .2s ease backwards}
#rv-toast{position:fixed;left:50%;bottom:28px;z-index:950;transform:translate(-50%,20px);opacity:0;pointer-events:none;max-width:calc(100vw - 32px);display:flex;align-items:center;gap:10px;padding:12px 18px;border-radius:12px;background:#10291F;color:#fff;font-size:14px;box-shadow:0 12px 32px rgba(16,41,31,.35);transition:opacity .25s,transform .25s cubic-bezier(.2,.8,.2,1)}
#rv-toast.on{opacity:1;transform:translate(-50%,0)}
#rv-count{color:#C3D3CB;white-space:nowrap;font-variant-numeric:tabular-nums}
#rv-bar button:focus-visible,#rv-select:focus-visible{outline:2px solid #fff;outline-offset:2px}
@media (max-width:900px){#rv-bar .n,#rv-bar .t{display:none}}
</style>
</head>
<body>
<div id="rv-bar">
<span class="t">Mẫu giao diện CRM chợ đầu mối</span>
<button id="rv-prev" type="button" aria-label="Màn hình trước">Trước</button>
<select id="rv-select" aria-label="Chọn màn hình"></select>
<button id="rv-next" type="button" aria-label="Màn hình sau">Sau</button>
<span id="rv-count"></span>
<span class="n">Bấm thanh bên hoặc các nút trong mẫu để đi tiếp như khi dùng thật. Số liệu là minh họa.</span>
</div>
<div id="rv-shell" class="enter" style="position:relative">@@SHELL@@</div>
<div id="rv-bare" style="display:none"></div>
<div id="rv-confirm"></div>
<div id="rv-toast" role="status"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#6EE7B0" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span></span></div>
<script type="application/json" id="rv-data">@@DATA@@</script>
<script>@@JS@@</script>
</body>
</html>
'''
out = HTML.replace('@@CSS@@', css.strip()).replace('@@SHELL@@', shell).replace('@@DATA@@', data).replace('@@JS@@', JS)
import sys; sys.path.insert(0, '/home/claude/assets'); from embed import embed
out = embed(out, AUTH_IMG)
io.open('Mau-giao-dien-CRM-cho-dau-moi.html', 'w', encoding='utf-8').write(out)
print(len(screens), 'screens', len(blobs), 'blobs', len(out), 'bytes')
