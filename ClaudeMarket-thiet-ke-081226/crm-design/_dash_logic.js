renderVals() {
const st = this.state || {};
const range = st.range || 7;
const sel = st.stall === undefined ? -1 : st.stall;
const S = [{ n: 'Sạp A1', b: 24.6, m: 0.128, k: 3.2 }, { n: 'Sạp A2', b: 21.3, m: 0.124, k: 2.6 }, { n: 'Sạp B5', b: 19.8, m: 0.119, k: 4.1 }, { n: 'Sạp C3', b: 20.7, m: 0.121, k: 2.9 }];
const rev = (s, d) => S[s].b * (1 + 0.14 * Math.sin(d * 0.9 + s * 1.7) + 0.09 * Math.cos(d * 0.41 + s) + 0.004 * (d - 30));
const fR = (s, d) => rev(s, d);
const fP = (s, d) => rev(s, d) * S[s].m;
const fH = (s, d) => rev(s, d) * 0.056 * (1 + 0.18 * Math.sin(d * 0.7 + s));
const use = sel < 0 ? [0, 1, 2, 3] : [sel];
const day = (d, f) => use.reduce((a, s) => a + f(s, d), 0);
const cur = [];
for (let d = 60 - range; d < 60; d++) cur.push(d);
const prev = cur.map((d) => d - range);
const sum = (ds, f) => ds.reduce((a, d) => a + day(d, f), 0);
const dec = (v, n) => v.toFixed(n).replace('.', ',');
const money = (v) => (v >= 1000 ? dec(v / 1000, 2) + ' tỷ' : dec(v, 1) + ' triệu');
const dots = (n) => String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
const spark = (vals) => {
const mn = Math.min.apply(null, vals);
const mx = Math.max.apply(null, vals);
const sp = mx - mn || 1;
return vals.map((v, i) => dec2(i / (vals.length - 1) * 100) + ',' + dec2(29 - (v - mn) / sp * 26)).join(' ');
};
const dec2 = (v) => v.toFixed(1);
const kpi = (f) => {
const c = sum(cur, f);
const p = sum(prev, f);
const pct = (c - p) / p * 100;
return { raw: c, value: money(c), short: money(c), delta: (pct >= 0 ? '▲ ' : '▼ ') + dec(Math.abs(pct), 1) + '%', color: pct >= 0 ? '#0B6B47' : '#B91C1C', spark: spark(cur.map((d) => day(d, f))) };
};
const kRev = kpi(fR);
const kSp = kpi(fP);
const kHub = kpi(fH);
const fC = (s, d) => rev(s, d) * (0.95 + 0.012 * Math.sin(d * 0.5 + s));
const kCash = kpi(fC);
kSp.margin = dec(kSp.raw / kRev.raw * 100, 1) + '%';
kCash.pct = Math.round(kCash.raw / kRev.raw * 100) + '%';
kCash.debt = money(kRev.raw - kCash.raw);
const orders = { value: dots(cur.reduce((a, d) => a + use.reduce((b, s) => b + Math.round(rev(s, d) / 0.59), 0), 0)) };
const dateOf = (d) => new Date(2026, 11, 7 - (59 - d));
const p2 = (n) => (n < 10 ? '0' + n : '' + n);
const dm = (d) => { const t = dateOf(d); return p2(t.getDate()) + '/' + p2(t.getMonth() + 1); };
const nice = (mx, steps) => { for (let i = 0; i < steps.length; i++) { if (steps[i] * 4 >= mx) return steps[i] * 4; } return Math.ceil(mx / 4) * 4; };
const rv = cur.map((d) => day(d, fR));
const hv = cur.map((d) => day(d, fH));
const topL = nice(Math.max.apply(null, rv), [2.5, 5, 7.5, 10, 12.5, 15, 20, 25, 30, 40, 50]);
const topR = nice(Math.max.apply(null, hv), [0.25, 0.5, 0.75, 1, 1.25, 1.5, 2, 2.5, 3]);
const axis = (top) => [4, 3, 2, 1, 0].map((i) => dec(top * i / 4, top * 0.25 % 1 === 0 ? 0 : (top * 0.25 * 10 % 1 === 0 ? 1 : 2)));
const n = cur.length;
const days = cur.map((d, i) => ({
h: dec2(rv[i] / topL * 100) + '%',
label: (range <= 14 || (n - 1 - i) % 5 === 0) ? dm(d) : '',
tip: dm(d) + ': doanh thu ' + money(rv[i]) + ', lợi nhuận đầu mối ' + money(hv[i])
}));
const pts = hv.map((v, i) => dec2((i + 0.5) / n * 1000) + ',' + dec2(240 - v / topR * 240));
const linePts = pts.join(' ');
const areaPts = dec2(0.5 / n * 1000) + ',240 ' + linePts + ' ' + dec2((n - 0.5) / n * 1000) + ',240';
const per = [0, 1, 2, 3].map((s) => ({ r: cur.reduce((a, d) => a + rev(s, d), 0), o: cur.reduce((a, d) => a + Math.round(rev(s, d) / 0.59), 0) }));
const mxS = Math.max.apply(null, per.map((x) => x.r));
const totS = per.reduce((a, x) => a + x.r, 0);
const stallRows = per.map((x, s) => ({ name: S[s].n, rev: money(x.r), w: dec2(x.r / mxS * 100) + '%', orders: dots(x.o), share: Math.round(x.r / totS * 100) + '%', profit: money(x.r * S[s].m) }));
const on = 'background:#fff;color:#0B6B47;box-shadow:0 1px 2px rgba(15,31,24,.12)';
const off = 'background:transparent;color:#33443C';
const ranges = [7, 14, 30].map((r) => ({ label: r + ' ngày', css: r === range ? on : off, pick: () => this.setState({ range: r }) }));
const cOn = 'background:#0D8558;color:#fff;border-color:#0D8558';
const cOff = 'background:#fff;color:#33443C;border-color:#D5E0DA';
const chips = [{ label: 'Tất cả sạp', css: sel < 0 ? cOn : cOff, pick: () => this.setState({ stall: -1 }) }].concat(S.map((x, s) => ({ label: x.n, css: sel === s ? cOn : cOff, pick: () => this.setState({ stall: s }) })));
const shifts = [['Đã chốt 06:12', 1], ['Đã chốt 06:40', 1], ['Chưa chốt', 0], ['Đã chốt 05:58', 1]];
const lots = [18, 15, 21, 16];
const old = [1, 0, 4, 2];
const inv = S.map((x, s) => ({ name: x.n, lots: lots[s] + ' lô', old: old[s] + ' lô', oldColor: old[s] >= 3 ? '#B91C1C' : '#1F2937', waste: Math.round(x.k * range) + ' kg', shift: shifts[s][0], shiftCss: shifts[s][1] ? 'background:#DDF3E8;color:#0B6B47' : 'background:#FFEDD5;color:#9A3412' }));
return {
periodText: dm(cur[0]) + ' – ' + dm(cur[n - 1]) + '/2026',
compareText: 'so với ' + range + ' ngày trước đó',
ranges: ranges, chips: chips,
rev: kRev, sp: kSp, hub: kHub, cash: kCash, orders: orders,
yL: axis(topL), yR: axis(topR),
days: days, linePts: linePts, areaPts: areaPts,
stallRows: stallRows, v0: inv[0], v1: inv[1], v2: inv[2], v3: inv[3]
};
}
