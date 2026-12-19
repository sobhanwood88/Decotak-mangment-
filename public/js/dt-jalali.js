/* تقویم شمسی دکوتاک (بدون وابستگی). تبدیل‌ها از الگوریتم jalaali-js. */
(function () {
    var div = function (a, b) { return ~~(a / b); };
    var mod = function (a, n) { return ((a % n) + n) % n; };
    var breaks = [-61, 9, 38, 199, 426, 686, 756, 818, 1111, 1181, 1210, 1635, 2060, 2097, 2192, 2262, 2324, 2394, 2456, 3178];

    function jalCal(jy) {
        var bl = breaks.length, gy = jy + 621, leapJ = -14, jp = breaks[0], jm, jump = 0, leap, leapG, march, n, i;
        for (i = 1; i < bl; i += 1) {
            jm = breaks[i]; jump = jm - jp;
            if (jy < jm) break;
            leapJ += div(jump, 33) * 8 + div(mod(jump, 33), 4); jp = jm;
        }
        n = jy - jp;
        leapJ += div(n, 33) * 8 + div(mod(n, 33) + 3, 4);
        if (mod(jump, 33) === 4 && jump - n === 4) leapJ += 1;
        leapG = div(gy, 4) - div((div(gy, 100) + 1) * 3, 4) - 150;
        march = 20 + leapJ - leapG;
        if (jump - n < 6) n = n - jump + div(jump + 4, 33) * 33;
        leap = mod(mod(n + 1, 33) - 1, 4);
        if (leap === -1) leap = 4;
        return { leap: leap, gy: gy, march: march };
    }
    function g2d(gy, gm, gd) {
        var d = div((gy + div(gm - 8, 6) + 100100) * 1461, 4) + div(153 * mod(gm + 9, 12) + 2, 5) + gd - 34840408;
        return d - div(div(gy + 100100 + div(gm - 8, 6), 100) * 3, 4) + 752;
    }
    function d2g(jdn) {
        var j = 4 * jdn + 139361631;
        j = j + div(div(4 * jdn + 183187720, 146097) * 3, 4) * 4 - 3908;
        var i = div(mod(j, 1461), 4) * 5 + 308;
        var gd = div(mod(i, 153), 5) + 1, gm = mod(div(i, 153), 12) + 1;
        return { gy: div(j, 1461) - 100100 + div(8 - gm, 6), gm: gm, gd: gd };
    }
    function j2d(jy, jm, jd) {
        var r = jalCal(jy);
        return g2d(r.gy, 3, r.march) + (jm - 1) * 31 - div(jm, 7) * (jm - 7) + jd - 1;
    }
    function d2j(jdn) {
        var g = d2g(jdn), jy = g.gy - 621, r = jalCal(jy), jdn1f = g2d(g.gy, 3, r.march), k = jdn - jdn1f, jm, jd;
        if (k >= 0) {
            if (k <= 185) return { jy: jy, jm: 1 + div(k, 31), jd: mod(k, 31) + 1 };
            k -= 186;
        } else {
            jy -= 1; k += 179;
            if (r.leap === 1) k += 1;
        }
        jm = 7 + div(k, 30); jd = mod(k, 30) + 1;
        return { jy: jy, jm: jm, jd: jd };
    }
    var Jal = {
        toJalali: function (gy, gm, gd) { return d2j(g2d(gy, gm, gd)); },
        toGregorian: function (jy, jm, jd) { return d2g(j2d(jy, jm, jd)); },
        monthLength: function (jy, jm) {
            if (jm <= 6) return 31;
            if (jm <= 11) return 30;
            return jalCal(jy).leap === 0 ? 30 : 29;
        },
        /* روز هفته‌ی اولِ ماه: ۰ = شنبه ... ۶ = جمعه */
        firstWeekday: function (jy, jm) { return mod(j2d(jy, jm, 1) + 2, 7); }
    };
    window.DtJalali = Jal;

    var months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
    var wd = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
    var fa = function (s) { return String(s).replace(/\d/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'[d]; }); };
    var en = function (s) {
        return String(s).replace(/[۰-۹]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); });
    };
    var pad = function (n) { return (n < 10 ? '0' : '') + n; };

    function parse(s) {
        var m = /^(\d{4})[\/\-](\d{1,2})[\/\-](\d{1,2})$/.exec(en(s || '').trim());
        if (!m) return null;
        var y = +m[1], mo = +m[2], d = +m[3];
        if (mo < 1 || mo > 12 || d < 1 || d > Jal.monthLength(y, mo)) return null;
        return { y: y, m: mo, d: d };
    }
    function today() {
        var n = new Date(), j = Jal.toJalali(n.getFullYear(), n.getMonth() + 1, n.getDate());
        return { y: j.jy, m: j.jm, d: j.jd };
    }

    var css = '.dt-jal{position:relative}.dt-pop{position:absolute;z-index:60;inset-inline-start:0;top:100%;margin-top:.35rem;width:19rem;max-width:92vw;padding:.75rem;border:1px solid rgba(128,128,128,.35);border-radius:.75rem;background:#fff;color:#1f2937;box-shadow:0 10px 30px rgba(0,0,0,.18)}' +
        '.dark .dt-pop{background:#1f2937;color:#f3f4f6}.dt-grid{display:grid;grid-template-columns:repeat(7,1fr);gap:2px;text-align:center}' +
        '.dt-grid button,.dt-nav button,.dt-foot button{border:0;background:transparent;color:inherit;cursor:pointer;border-radius:.5rem;padding:.45rem 0;font:inherit}' +
        '.dt-grid button:hover,.dt-nav button:hover,.dt-foot button:hover{background:rgba(20,184,166,.15)}.dt-grid .dt-sel{background:#0f9d8f;color:#fff}.dt-grid .dt-today{outline:1px solid #0f9d8f}' +
        '.dt-wd{opacity:.6;font-size:.8rem;padding:.3rem 0}.dt-nav{display:flex;align-items:center;justify-content:space-between;margin-bottom:.5rem;font-weight:600}.dt-foot{display:flex;justify-content:space-between;margin-top:.5rem;font-size:.85rem}' +
        '.dt-row{display:flex;gap:.4rem;align-items:center}.dt-row input{flex:1}.dt-cal-btn{border:1px solid rgba(128,128,128,.4);background:transparent;color:inherit;border-radius:.5rem;padding:.4rem .6rem;cursor:pointer}';
    var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

    document.addEventListener('alpine:init', function () {
        window.Alpine.data('dtJalali', function (cfg) {
            return {
                state: cfg.state, open: false, vy: 0, vm: 0, text: '', months: months, wd: wd, fa: fa,
                init: function () {
                    var self = this;
                    this.sync();
                    this.$watch('state', function () { self.sync(); });
                },
                sync: function () {
                    var p = parse(this.state);
                    this.text = p ? fa(p.y + '/' + pad(p.m) + '/' + pad(p.d)) : (this.state ? fa(this.state) : '');
                    var v = p || today(); this.vy = v.y; this.vm = v.m;
                },
                typed: function () {
                    var p = parse(this.text);
                    this.state = p ? p.y + '/' + pad(p.m) + '/' + pad(p.d) : (this.text.trim() === '' ? null : en(this.text));
                },
                toggle: function () { this.open = !this.open; if (this.open) this.sync(); },
                move: function (delta) {
                    var m = this.vm + delta, y = this.vy;
                    while (m > 12) { m -= 12; y += 1; }
                    while (m < 1) { m += 12; y -= 1; }
                    this.vy = y; this.vm = m;
                },
                days: function () {
                    var out = [], lead = Jal.firstWeekday(this.vy, this.vm), len = Jal.monthLength(this.vy, this.vm), i;
                    for (i = 0; i < lead; i += 1) out.push(0);
                    for (i = 1; i <= len; i += 1) out.push(i);
                    return out;
                },
                isSel: function (d) { var p = parse(this.state); return !!p && p.y === this.vy && p.m === this.vm && p.d === d; },
                isToday: function (d) { var t = today(); return t.y === this.vy && t.m === this.vm && t.d === d; },
                pick: function (d) { this.state = this.vy + '/' + pad(this.vm) + '/' + pad(d); this.open = false; },
                setToday: function () { var t = today(); this.state = t.y + '/' + pad(t.m) + '/' + pad(t.d); this.open = false; },
                clear: function () { this.state = null; this.open = false; }
            };
        });
    });
})();
