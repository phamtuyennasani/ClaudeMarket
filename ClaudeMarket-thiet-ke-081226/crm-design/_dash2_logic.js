renderVals() {
const st = this.state || {};
const set = (o) => this.setState(Object.assign({}, st, o));
const END = 59;
const a = st.a === undefined ? END - 6 : st.a;
const b = st.b === undefined ? END : st.b;
const sel = st.stall === undefined ? -1 : st.stall;
const metric = st.metric || 'rev';
const open = !!st.open;
const picking = !!st.picking;
const n = b - a + 1;
const S = [
{ n: 'Sạp A1', c: 'A1', b: 24.6, m: 0.128, k: 3.2, debt: 52.3, cust: 12, staff: 3, lots: 18, old: 1, shift: 'Đã chốt 06:12', ok: 1 },
{ n: 'Sạp A2', c: 'A2', b: 21.3, m: 0.124, k: 2.6, debt: 44.8, cust: 9, staff: 2, lots: 15, old: 0, shift: 'Đã chốt 06:40', ok: 1 },
{ n: 'Sạp B5', c: 'B5', b: 19.8, m: 0.119, k: 4.1, debt: 49.6, cust: 11, staff: 2, lots: 21, old: 4, shift: 'Chưa chốt', ok: 0 },
{ n: 'Sạp C3', c: 'C3', b: 20.7, m: 0.121, k: 2.9, debt: 40.7, cust: 9, staff: 1, lots: 16, old: 2, shift: 'Đã chốt 05:58', ok: 1 }
];
const rev = (s, d) => S[s].b * (1 + 0.14 * Math.sin(d * 0.9 + s * 1.7) + 0.09 * Math.cos(d * 0.41 + s) + 0.004 * (d - 30));
const F = {
rev: (s, d) => rev(s, d),
hub: (s, d) => rev(s, d) * 0.056 * (1 + 0.18 * Math.sin(d * 0.7 + s)),
sp: (s, d) => rev(s, d) * S[s].m,
orders: (s, d) => Math.round(rev(s, d) / 0.59),
cash: (s, d) => rev(s, d) * (0.95 + 0.012 * Math.sin(d * 0.5 + s))
};
const use = sel < 0 ? [0, 1, 2, 3] : [sel];
const day = (d, k) => use.reduce((x, s) => x + F[k](s, d), 0);
const span = (from, to) => { const r = []; for (let d = from; d <= to; d++) r.push(d); return r; };
const cur = span(a, b);
const prev = span(a - n, a - 1);
const tot = (ds, k) => ds.reduce((x, d) => x + day(d, k), 0);
const dec = (v, p) => v.toFixed(p).replace('.', ',');
const f1 = (v) => v.toFixed(1);
const dots = (v) => String(Math.round(v)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
const money = (v) => (v >= 1000 ? dec(v / 1000, 2) + ' tỷ' : dec(v, 1) + ' triệu');
const fmt = (k, v) => (k === 'orders' ? dots(v) + ' đơn' : money(v));
const D = (d) => new Date(Date.UTC(2026, 11, d - 52));
const p2 = (x) => (x < 10 ? '0' + x : '' + x);
const dm = (d) => p2(D(d).getUTCDate()) + '/' + p2(D(d).getUTCMonth() + 1);
const dmy = (d) => dm(d) + '/' + D(d).getUTCFullYear();
const WD = ['Chủ nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy'];
const periodText = n === 1 ? dmy(a) : dmy(a) + ' – ' + dmy(b);
const compareText = n === 1 ? 'ngày ' + dm(a - 1) : n + ' ngày trước đó, ' + dm(a - n) + ' – ' + dm(a - 1);
const up = 'background:#E6F4EC;color:#0B6B47';
const down = 'background:#FDECEC;color:#B42318';
const cd = n === 1 ? span(b - 6, b) : cur;
const L = cd.length;
const spark = (vals) => {
const mn = Math.min.apply(null, vals);
const sp = (Math.max.apply(null, vals) - mn) || 1;
return vals.map((v, i) => f1(1 + i / (vals.length - 1) * 42) + ',' + f1(21 - (v - mn) / sp * 18)).join(' ');
};
const kpi = (k) => {
const c = tot(cur, k);
const p = tot(prev, k);
const pc = (c - p) / p * 100;
return { raw: c, value: fmt(k, c), delta: (pc >= 0 ? '▲ ' : '▼ ') + dec(Math.abs(pc), 1) + '%', chip: pc >= 0 ? up : down, spark: spark(cd.map((d) => day(d, k))) };
};
const kRev = kpi('rev');
const kHub = kpi('hub');
const kSp = kpi('sp');
const kCash = kpi('cash');
const kOrd = kpi('orders');
kRev.sub = kOrd.value;
kHub.sub = '2 dòng thiếu giá';
kSp.sub = 'biên ' + dec(kSp.raw / kRev.raw * 100, 1) + '%';
kCash.sub = Math.round(kCash.raw / kRev.raw * 100) + '% doanh thu';
const debtTot = use.reduce((x, s) => x + S[s].debt, 0);
const kDebt = { value: money(debtTot), delta: 'Hiện tại', chip: 'background:#EEF2F0;color:#3A4741', sub: use.reduce((x, s) => x + S[s].cust, 0) + ' khách sỉ', spark: spark(cd.map((d, i) => debtTot * (0.9 + 0.1 * i / (L - 1) + 0.015 * Math.sin(i * 1.3)))) };
const pd = cd.map((d) => d - L);
const cv = cd.map((d) => day(d, metric));
const pv = pd.map((d) => day(d, metric));
const mx = Math.max(Math.max.apply(null, cv), Math.max.apply(null, pv));
const raw = mx / 4;
const mag = Math.pow(10, Math.floor(Math.log10(raw)));
const nm = raw / mag;
const step = (nm <= 1 ? 1 : nm <= 1.5 ? 1.5 : nm <= 2 ? 2 : nm <= 2.5 ? 2.5 : nm <= 3 ? 3 : nm <= 4 ? 4 : nm <= 5 ? 5 : nm <= 6 ? 6 : nm <= 8 ? 8 : 10) * mag;
const top = step * 4;
const tick = (v) => (metric === 'orders' ? dots(v) : dec(v, step < 1 ? 2 : (step % 1 !== 0 ? 1 : 0)));
const yTicks = [4, 3, 2, 1, 0].map((i) => tick(step * i));
const pathOf = (vals) => {
const P = vals.map((v, i) => [(i + 0.5) / vals.length * 1000, 240 - v / top * 240]);
let d = 'M' + f1(P[0][0]) + ' ' + f1(P[0][1]);
for (let i = 0; i < P.length - 1; i++) {
const q0 = P[i - 1] || P[i];
const q1 = P[i];
const q2 = P[i + 1];
const q3 = P[i + 2] || q2;
d += ' C' + f1(q1[0] + (q2[0] - q0[0]) / 6) + ' ' + f1(q1[1] + (q2[1] - q0[1]) / 6) + ' ' + f1(q2[0] - (q3[0] - q1[0]) / 6) + ' ' + f1(q2[1] - (q3[1] - q1[1]) / 6) + ' ' + f1(q2[0]) + ' ' + f1(q2[1]);
}
return { d: d, area: d + ' L' + f1(P[P.length - 1][0]) + ' 240 L' + f1(P[0][0]) + ' 240 Z' };
};
const curPath = pathOf(cv);
const prevPath = pathOf(pv);
const key = a + '-' + b + '-' + sel + '-' + metric;
let hi = cv.indexOf(Math.max.apply(null, cv));
if (st.hk === key && st.hover !== undefined && st.hover < L) hi = st.hover;
const leftPct = (hi + 0.5) / L * 100;
const topPct = (1 - cv[hi] / top) * 100;
const tipTop = Math.min(78, Math.max(16, topPct));
const mk = {
x: 'left:' + f1(leftPct) + '%',
dot: 'left:' + f1(leftPct) + '%;top:' + f1(topPct) + '%',
tip: 'left:' + f1(leftPct) + '%;top:' + f1(tipTop) + '%;transform:translate(' + (leftPct > 62 ? 'calc(-100% - 14px)' : '14px') + ',-50%)',
date: WD[D(cd[hi]).getUTCDay()] + ', ' + dm(cd[hi]),
cur: fmt(metric, cv[hi]),
prev: fmt(metric, pv[hi]),
prevDate: dm(pd[hi])
};
const labStep = L <= 14 ? 1 : (L <= 31 ? 5 : 7);
const days = cd.map((d, i) => ({ label: (L - 1 - i) % labStep === 0 ? dm(d) : '', hover: () => set({ hover: i, hk: key }) }));
const mTot = tot(cd, metric);
const mPrev = tot(pd, metric);
const mPc = (mTot - mPrev) / mPrev * 100;
const M = [['rev', 'Doanh thu sạp', 'triệu đồng'], ['hub', 'Lợi nhuận đầu mối', 'triệu đồng'], ['sp', 'Lợi nhuận sạp', 'triệu đồng'], ['orders', 'Số đơn', 'đơn']];
const on = 'background:#fff;color:#14201A;box-shadow:0 1px 2px rgba(16,41,31,.16)';
const off = 'background:transparent;color:#55635C';
const metrics = M.map((x) => ({ label: x[1], css: x[0] === metric ? on : off, pick: () => set({ metric: x[0] }) }));
const unit = M.filter((x) => x[0] === metric)[0][2];
const PR = [['Hôm qua', 59, 59, 'Hôm qua'], ['7 ngày qua', 53, 59, '7 ngày'], ['14 ngày qua', 46, 59, '14 ngày'], ['30 ngày qua', 30, 59, '30 ngày'], ['Tháng này', 53, 59, 'Tháng này'], ['Tháng trước', 23, 52, 'Tháng trước']];
let ap = -1;
if (st.p === undefined) { if (a === 53 && b === 59) ap = 1; } else if (st.p >= 0 && PR[st.p][1] === a && PR[st.p][2] === b) ap = st.p;
const presetAll = PR.map((x, i) => ({ label: x[0], range: dm(x[1]) + (x[1] === x[2] ? '' : ' – ' + dm(x[2])), css: i === ap ? 'background:#E6F4EC;color:#0B6B47;font-weight:600' : 'background:transparent;color:#14201A', pick: () => set({ a: x[1], b: x[2], p: i, picking: false, open: false }) }));
const presets = [0, 1, 3, 5].map((i) => ({ label: PR[i][3], css: i === ap ? on : off, pick: () => set({ a: PR[i][1], b: PR[i][2], p: i, picking: false, open: false }) }));
const noop = () => {};
const cal = (y, m) => {
const lead = (new Date(Date.UTC(y, m, 1)).getUTCDay() + 6) % 7;
const nd = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
const cells = [];
for (let i = 0; i < lead; i++) cells.push({ label: '', css: 'visibility:hidden', pick: noop });
for (let dd = 1; dd <= nd; dd++) {
const idx = Math.round((Date.UTC(y, m, dd) - Date.UTC(2026, 11, 7)) / 864e5) + 59;
const dis = idx > END;
let css = 'background:transparent;color:#14201A';
if (dis) css = 'background:transparent;color:#A9B4AE;cursor:default';
else if (idx === a || idx === b) css = 'background:#0D8558;color:#fff;font-weight:600';
else if (idx > a && idx < b) css = 'background:#E6F4EC;color:#0B6B47';
cells.push({ label: '' + dd, css: css, pick: dis ? noop : () => { if (!picking) set({ a: idx, b: idx, picking: true, p: -1 }); else set({ a: Math.min(a, idx), b: Math.max(a, idx), picking: false, p: -1 }); } });
}
return cells;
};
const cOn = 'background:#fff;color:#14201A;box-shadow:0 1px 2px rgba(16,41,31,.16)';
const stalls = [{ label: 'Tất cả sạp', css: sel < 0 ? cOn : off, pick: () => set({ stall: -1 }) }].concat(S.map((x, s) => ({ label: x.n, css: sel === s ? cOn : off, pick: () => set({ stall: s }) })));
const per = [0, 1, 2, 3].map((s) => ({ r: cur.reduce((x, d) => x + rev(s, d), 0), o: cur.reduce((x, d) => x + F.orders(s, d), 0), c: cur.reduce((x, d) => x + F.cash(s, d), 0) }));
const totR = per.reduce((x, y) => x + y.r, 0);
const mxR = Math.max.apply(null, per.map((x) => x.r));
const rows = per.map((x, s) => ({
name: S[s].n, code: S[s].c, staff: S[s].staff + ' nhân viên', rev: money(x.r), w: f1(x.r / mxR * 100) + '%', share: Math.round(x.r / totR * 100) + '%',
orders: dots(x.o), profit: money(x.r * S[s].m), cash: Math.round(x.c / x.r * 100) + '%', debt: money(S[s].debt), lots: S[s].lots + ' lô',
old: S[s].old ? S[s].old + ' lô quá 2 ngày' : 'Không có lô cũ', oldCss: S[s].old >= 3 ? 'color:#B42318;font-weight:500' : 'color:#55635C',
waste: Math.round(S[s].k * n) + ' kg', shift: S[s].shift, shiftCss: S[s].ok ? 'background:#E6F4EC;color:#0B6B47' : 'background:#FFEFE2;color:#9A3412',
rowCss: sel === s ? 'background:#F1F8F4' : 'background:transparent'
}));
const shares = [0.24, 0.19, 0.17, 0.14, 0.26];
const prod = shares.map((x) => money(kRev.raw * x));
return {
periodText: periodText, compareText: compareText, dayCount: n + ' ngày',
open: open, calToggle: () => set({ open: !open, picking: false }), calDone: () => set({ open: false, picking: false }),
calHint: picking ? 'Bấm ngày kết thúc của khoảng' : 'Bấm một ngày để bắt đầu chọn khoảng',
presets: presets, presetAll: presetAll, calA: cal(2026, 10), calB: cal(2026, 11), stalls: stalls,
rev: kRev, hub: kHub, sp: kSp, cash: kCash, debt: kDebt,
metrics: metrics, unit: unit, chartTotal: fmt(metric, mTot), chartDelta: (mPc >= 0 ? '▲ ' : '▼ ') + dec(Math.abs(mPc), 1) + '%', chartChip: mPc >= 0 ? up : down,
curRange: dm(cd[0]) + ' – ' + dm(cd[L - 1]), prevRange: dm(pd[0]) + ' – ' + dm(pd[L - 1]),
yTicks: yTicks, days: days, curD: curPath.d, curArea: curPath.area, prevD: prevPath.d, mk: mk,
t0: rows[0], t1: rows[1], t2: rows[2], t3: rows[3],
p0: prod[0], p1: prod[1], p2: prod[2], p3: prod[3], p4: prod[4], prodTotal: kRev.value
};
}
