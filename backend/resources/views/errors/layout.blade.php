{{--
    Khung chung của các trang lỗi (403, 404, 429, 500, 502, 503 và 4xx, 5xx còn lại).

    Tự đứng một mình: CSS, hình và mã đều nằm trong tệp, không dùng Vite, cơ sở dữ liệu hay phiên.
    Nhờ vậy trang vẫn hiện được khi lỗi nằm ở chính các phần đó, lúc đang triển khai (503) và cả ở
    bản tĩnh public_html/errors/502.html mà nginx trả khi PHP không trả lời (lệnh market:error-pages).
    Màu lấy theo biến của resources/css/app.css, có giao diện tối theo cookie hay lựa chọn "appearance".

    Biến: code, tone (brand, caution, danger, info), eyebrow, title, description, note (không bắt buộc),
    actions (mảng ['label', 'href' hoặc 'do' => reload|back, 'primary']), retry (số giây tự tải lại),
    stamp (true thì in thời điểm ở chân trang), brand (tên hiển thị, mặc định APP_NAME).
--}}
@php
    $brand = $brand ?? config('app.name', 'Nông Sản Số');
    $tone = $tone ?? 'brand';
    $actions = $actions ?? [];
    $retry = isset($retry) && $retry !== null ? max(5, min(120, (int) $retry)) : null;
    $isStatic = $isStatic ?? false;
    $appearanceCookie = $isStatic ? null : request()->cookie('appearance');
    $now = $isStatic ? null : now(config('market.timezone', 'Asia/Ho_Chi_Minh'));
@endphp
<!DOCTYPE html>
<html lang="vi" @class(['dark' => $appearanceCookie === 'dark'])>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#0d8558">
    <title>{{ $code }} · {{ $eyebrow }} · {{ $brand }}</title>
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <script>
        (function () {
            var a = @js($appearanceCookie ?? 'system');
            try {
                var saved = localStorage.getItem('appearance');
                if (saved === 'light' || saved === 'dark' || saved === 'system') { a = saved; }
            } catch (e) {}
            var dark = a === 'dark' || (a === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>
    <style>
        :root {
            --canvas: #f3f6f4; --card: #ffffff; --subtle: #f7f9f8; --border: #dfe6e2; --line: #edf1ef; --field: #cbd6d0;
            --ink: #14201a; --ink-2: #3a4741; --ink-3: #55635c; --ink-4: #6b7872; --ink-5: #a9b4ae;
            --brand: #0d8558; --brand-strong: #0b6b47;
            --shadow: 0 1px 2px rgba(16, 41, 31, .04), 0 18px 40px -18px rgba(16, 41, 31, .18);
            --tone-bg: #e6f4ec; --tone-fg: #0b6b47; --tone-line: #9cc8b2;
        }
        .tone-caution { --tone-bg: #fff4e0; --tone-fg: #7a4a00; --tone-line: #d9a24a; }
        .tone-danger { --tone-bg: #fdecec; --tone-fg: #b42318; --tone-line: #e8b4ae; }
        .tone-info { --tone-bg: #e7effe; --tone-fg: #1d4ed8; --tone-line: #b6cbf8; }
        .dark {
            color-scheme: dark;
            --canvas: #0e1412; --card: #151c19; --subtle: #1a221f; --border: #2b3732; --line: #232d29; --field: #3d4b45;
            --ink: #e3ebe7; --ink-2: #c4cfc9; --ink-3: #a3b0aa; --ink-4: #8d9a94; --ink-5: #5f6c66;
            --brand-strong: #5fd0a0;
            --shadow: 0 1px 2px rgba(0, 0, 0, .3), 0 18px 40px -18px rgba(0, 0, 0, .6);
            --tone-bg: #143326; --tone-fg: #5fd0a0; --tone-line: #2f6a50;
        }
        .dark .tone-caution { --tone-bg: #2e2413; --tone-fg: #f0cd8e; --tone-line: #8a6a2c; }
        .dark .tone-danger { --tone-bg: #3a1a18; --tone-fg: #ff9b91; --tone-line: #6b2f2a; }
        .dark .tone-info { --tone-bg: #182742; --tone-fg: #9ab6ff; --tone-line: #2f4a7d; }

        *, *::before, *::after { box-sizing: border-box; }
        html { background: var(--canvas); color: var(--ink); -webkit-text-size-adjust: 100%; }
        body {
            margin: 0; min-height: 100vh; min-height: 100svh; display: flex; flex-direction: column;
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased; -moz-osx-font-smoothing: grayscale;
        }

        .top { display: flex; align-items: center; gap: 12px; padding: 20px clamp(16px, 4vw, 36px); }
        .logo {
            display: flex; flex: none; align-items: center; justify-content: center;
            width: 40px; height: 40px; border-radius: 12px; background: var(--brand); color: #fff;
        }
        .brand-name { display: block; font-size: 15.5px; font-weight: 600; line-height: 1.25; color: var(--ink); }
        .brand-sub { display: block; font-size: 12.5px; color: var(--ink-3); }

        main { flex: 1; display: flex; align-items: center; justify-content: center; padding: 4px clamp(14px, 4vw, 36px) 28px; }
        .card {
            width: 100%; max-width: 560px; padding: clamp(26px, 5vw, 42px) clamp(20px, 5vw, 44px) clamp(26px, 5vw, 38px);
            border: 1px solid var(--border); border-radius: 22px; background: var(--card); box-shadow: var(--shadow);
            text-align: center; animation: up .5s cubic-bezier(.2, .7, .2, 1) backwards;
        }

        .tag { display: block; width: 230px; max-width: 70%; height: auto; margin: 0 auto 6px; overflow: visible; }
        .tag .swing { transform-origin: 120px 12px; animation: swing 3.6s ease-in-out infinite; }
        .tag .code { font-size: 44px; font-weight: 700; letter-spacing: -1.5px; font-variant-numeric: tabular-nums; fill: var(--tone-fg); }

        .eyebrow {
            display: inline-flex; align-items: center; gap: 7px; height: 26px; padding: 0 11px; border-radius: 999px;
            background: var(--tone-bg); color: var(--tone-fg); font-size: 12.5px; font-weight: 600;
        }
        .eyebrow i { width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
        h1 { margin: 14px 0 0; font-size: clamp(22px, 3.6vw, 28px); line-height: 1.25; font-weight: 650; letter-spacing: -.02em; color: var(--ink); text-wrap: balance; }
        .desc { margin: 10px auto 0; max-width: 450px; font-size: 15px; line-height: 1.6; color: var(--ink-3); text-wrap: pretty; }

        .note {
            display: flex; gap: 10px; align-items: flex-start; margin: 22px 0 0; padding: 12px 14px;
            border: 1px solid var(--line); border-radius: 12px; background: var(--subtle);
            text-align: left; font-size: 13.5px; line-height: 1.55; color: var(--ink-2);
        }
        .note svg { flex: none; margin-top: 1px; color: var(--ink-4); }

        .retry { margin: 22px auto 0; max-width: 360px; font-size: 13.5px; color: var(--ink-3); }
        .retry b { color: var(--ink); font-variant-numeric: tabular-nums; }
        .bar { height: 6px; margin-top: 9px; overflow: hidden; border-radius: 999px; background: var(--line); }
        .bar span { display: block; height: 100%; width: 100%; border-radius: inherit; background: var(--tone-fg); transform-origin: left; }

        .actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; margin-top: 26px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 40px; padding: 0 16px;
            border: 1px solid transparent; border-radius: 9px; font: inherit; font-size: 14px; line-height: 1;
            text-decoration: none; cursor: pointer; transition: filter .15s, transform .12s;
        }
        .btn-primary { background: var(--brand); color: #fff; font-weight: 600; }
        .btn-secondary { border-color: var(--field); background: var(--card); color: var(--ink); font-weight: 500; }
        .btn:hover { filter: brightness(.96); }
        .dark .btn:hover { filter: brightness(1.12); }
        .btn:active { transform: translateY(1px); }
        .btn:focus-visible { outline: 2px solid var(--brand); outline-offset: 2px; }

        footer { padding: 6px clamp(16px, 4vw, 36px) 22px; text-align: center; font-size: 12.5px; color: var(--ink-4); font-variant-numeric: tabular-nums; }

        @keyframes up { from { opacity: 0; transform: translateY(10px); } }
        @keyframes swing { 0%, 100% { transform: rotate(-4deg); } 50% { transform: rotate(3deg); } }
        @keyframes drain { from { transform: scaleX(1); } to { transform: scaleX(0); } }
        @media (prefers-reduced-motion: reduce) {
            .card, .tag .swing { animation: none; }
        }
        @media (max-width: 480px) {
            .actions .btn { flex: 1 1 100%; }
        }
    </style>
</head>
<body>
    <header class="top">
        <span class="logo" aria-hidden="true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
        </span>
        <span>
            <span class="brand-name">{{ $brand }}</span>
            <span class="brand-sub">Hệ thống quản trị</span>
        </span>
    </header>

    <main>
        <section class="card tone-{{ $tone }}" aria-labelledby="error-title">
            {{-- Thẻ giá treo như ở vựa, ghi mã lỗi. --}}
            <svg class="tag" viewBox="0 0 240 132" aria-hidden="true">
                <circle cx="120" cy="12" r="4.5" fill="var(--ink-5)"/>
                <g class="swing">
                    <path d="M120 12 C 104 30, 70 52, 57 86" fill="none" stroke="var(--ink-5)" stroke-width="1.5" stroke-linecap="round"/>
                    <path d="M33 96 L58 67.5 Q60.5 65 64 65 H197 Q208 65 208 76 V116 Q208 127 197 127 H64 Q60.5 127 58 124.5 Z" fill="var(--tone-bg)" stroke="var(--tone-line)" stroke-width="1.5" stroke-linejoin="round"/>
                    <circle cx="57" cy="96" r="5.5" fill="var(--card)" stroke="var(--tone-line)" stroke-width="1.5"/>
                    <line x1="79" y1="72" x2="79" y2="120" stroke="var(--tone-line)" stroke-width="1.5" stroke-dasharray="3 4" stroke-linecap="round"/>
                    <text class="code" x="143" y="112" text-anchor="middle">{{ $code }}</text>
                </g>
            </svg>

            <span class="eyebrow"><i aria-hidden="true"></i>{{ $eyebrow }}</span>
            <h1 id="error-title">{{ $title }}</h1>
            <p class="desc">{{ $description }}</p>

            @if (! empty($note))
                <p class="note">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/></svg>
                    <span>{{ $note }}</span>
                </p>
            @endif

            @if ($retry !== null)
                <div class="retry" data-retry="{{ $retry }}" role="status">
                    Tự tải lại sau <b data-left>{{ $retry }}</b> giây
                    <div class="bar"><span style="animation: drain {{ $retry }}s linear forwards"></span></div>
                </div>
            @endif

            @if ($actions !== [])
                <div class="actions">
                    @foreach ($actions as $action)
                        @php $class = ($action['primary'] ?? false) ? 'btn btn-primary' : 'btn btn-secondary'; @endphp
                        @if (($action['do'] ?? null) === 'reload')
                            <button type="button" class="{{ $class }}" onclick="location.reload()">{{ $action['label'] }}</button>
                        @elseif (($action['do'] ?? null) === 'back')
                            <button type="button" class="{{ $class }}" data-back onclick="history.length > 1 ? history.back() : (location.href = '/')">{{ $action['label'] }}</button>
                        @else
                            <a class="{{ $class }}" href="{{ $action['href'] ?? '/' }}">{{ $action['label'] }}</a>
                        @endif
                    @endforeach
                </div>
            @endif
        </section>
    </main>

    <footer>
        @if ($stamp ?? true)
            Mã lỗi {{ $code }} · lúc <span data-now>{{ $now?->format('H:i, d/m/Y') }}</span>
        @else
            Mã lỗi {{ $code }}
        @endif
    </footer>

    <script>
        (function () {
            var now = document.querySelector('[data-now]');
            if (now && !now.textContent) {
                var d = new Date(), p = function (n) { return (n < 10 ? '0' : '') + n; };
                now.textContent = p(d.getHours()) + ':' + p(d.getMinutes()) + ', ' + p(d.getDate()) + '/' + p(d.getMonth() + 1) + '/' + d.getFullYear();
            }
            var box = document.querySelector('[data-retry]');
            if (box) {
                var left = parseInt(box.getAttribute('data-retry'), 10), out = box.querySelector('[data-left]');
                var timer = setInterval(function () {
                    left -= 1;
                    out.textContent = Math.max(left, 0);
                    if (left <= 0) { clearInterval(timer); location.reload(); }
                }, 1000);
            }
        })();
    </script>
</body>
</html>
