<!DOCTYPE html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Production Monitoring · Departemen Repro</title>
    <x-favicons />
    <script>
        try { var t = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light'); document.documentElement.setAttribute('data-theme', t); } catch (e) {}
    </script>
    @vite(['resources/css/app.css'])
</head>
<body class="login-page min-h-screen">
<div class="brand-strip" aria-hidden="true"></div>
<button type="button" class="icon-btn login-theme fixed top-3 right-3 z-20" title="Ganti mode terang / gelap" aria-label="Ganti mode terang / gelap"
        onclick="var h=document.documentElement,n=h.getAttribute('data-theme')==='dark'?'light':'dark';h.setAttribute('data-theme',n);try{localStorage.setItem('theme',n)}catch(e){}">
    <x-icon name="moon" :size="18" class="theme-ico-light" /><x-icon name="sun" :size="18" class="theme-ico-dark" />
</button>

<main class="min-h-screen grid lg:grid-cols-[1.1fr_1fr]">

    {{-- Foto --}}
    <section class="login-hero relative h-[240px] sm:h-[300px] lg:h-auto lg:min-h-screen overflow-hidden">
        <img src="{{ asset('login-photo1.webp') }}" alt="Jalur pipa di area produksi"
             class="login-hero-img absolute inset-0 w-full h-full object-cover" draggable="false">
        <div class="login-hero-shade absolute inset-0" aria-hidden="true"></div>

        <img src="{{ asset('brand/spindo-logo-dark.png') }}" alt="SPINDO" class="lg:hidden absolute left-5 top-5 sm:left-8 sm:top-7 h-9 sm:h-11 w-auto" draggable="false">

        <div class="absolute inset-x-5 bottom-9 sm:inset-x-8 sm:bottom-12 lg:inset-x-12 lg:bottom-12 text-white">
            <div class="login-eyebrow">Departemen Repro</div>
            <div class="mt-3 text-[22px] sm:text-[28px] lg:text-[36px] font-semibold leading-[1.15] tracking-tight max-w-[540px]">
                Monitoring hasil produksi, kualitas, dan downtime dalam satu tempat.
            </div>
            <ul class="mt-6 hidden lg:flex flex-wrap gap-2.5">
                <li class="login-chip"><x-icon name="factory" :size="16" /> Produksi</li>
                <li class="login-chip"><x-icon name="shield-check" :size="16" /> Kualitas</li>
                <li class="login-chip"><x-icon name="timer" :size="16" /> Downtime</li>
                <li class="login-chip"><x-icon name="clipboard-list" :size="16" /> Laporan Karu</li>
            </ul>
        </div>
    </section>

    {{-- Form --}}
    <section class="login-panel relative flex flex-col px-6 pt-8 pb-6 sm:px-12 lg:px-16 lg:py-10">
        <div class="w-full max-w-[420px] mx-auto my-auto py-4 lg:py-4">
            <div class="hidden lg:block"><x-brand-logo class="h-12" /></div>

            <h1 class="lg:mt-8 text-[28px] sm:text-[30px] font-semibold tracking-tight leading-tight">Selamat datang kembali</h1>
            <p class="text-[14.5px] mt-2" style="color:var(--muted)">Masuk untuk membuka Production Monitoring Departemen Repro.</p>

            <form method="POST" action="{{ url('/login') }}" id="login-form" class="mt-8 space-y-5">
                @csrf
                <div>
                    <label class="label !text-[13px]" for="login">Username / Kode Karu</label>
                    <div class="relative">
                        <x-icon name="user-round" :size="18" class="absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" style="color:var(--muted)" />
                        <input id="login" name="login" type="text" value="{{ old('login') }}" required autofocus autocapitalize="characters"
                               autocomplete="username" placeholder="mis. KA044" class="input login-input w-full !h-12 !pl-11 !text-[15px]">
                    </div>
                </div>
                <div>
                    <label class="label !text-[13px]" for="password">Password</label>
                    <div class="relative">
                        <x-icon name="key-round" :size="18" class="absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" style="color:var(--muted)" />
                        <input id="password" name="password" type="password" required autocomplete="current-password"
                               class="input login-input w-full !h-12 !pl-11 !pr-12 !text-[15px]">
                        <button type="button" class="absolute right-1.5 top-1/2 -translate-y-1/2 icon-btn" aria-label="Tampilkan password" title="Tampilkan / sembunyikan password"
                                onclick="var i=document.getElementById('password'),s=i.type==='password';i.type=s?'text':'password';this.querySelector('.pw-show').style.display=s?'none':'';this.querySelector('.pw-hide').style.display=s?'':'none'">
                            <x-icon name="eye" :size="18" class="pw-show" /><x-icon name="eye-off" :size="18" class="pw-hide" style="display:none" />
                        </button>
                    </div>
                </div>

                @error('login')
                    <div class="alert alert-crit text-[13px]">{{ $message }}</div>
                @enderror

                <label class="flex items-center gap-2 text-[13.5px] select-none" style="color:var(--ink-2)">
                    <input type="checkbox" name="remember" value="1" class="login-check w-4 h-4"> Ingat saya di perangkat ini
                </label>

                <button id="login-submit" class="btn login-btn w-full !h-12 !text-[15px] !mt-7 disabled:opacity-70 disabled:cursor-wait">
                    <svg class="login-spin animate-spin" style="display:none" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/>
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                    </svg>
                    <span class="login-label">Masuk</span>
                    <x-icon name="chevron-right" :size="18" class="login-arrow" />
                </button>
            </form>
            <script>
                // Kunci tombol saat form dikirim agar tidak terkirim berkali-kali; dibuka lagi bila kembali lewat tombol Back.
                (function () {
                    var form = document.getElementById('login-form'), btn = document.getElementById('login-submit');
                    var setLoading = function (on) {
                        btn.disabled = on;
                        btn.setAttribute('aria-busy', on ? 'true' : 'false');
                        btn.querySelector('.login-spin').style.display = on ? '' : 'none';
                        btn.querySelector('.login-label').textContent = on ? 'Memproses…' : 'Masuk';
                        btn.querySelector('.login-arrow').style.display = on ? 'none' : '';
                    };
                    form.addEventListener('submit', function (e) {
                        if (btn.disabled) { e.preventDefault(); return; }
                        setLoading(true);
                    });
                    window.addEventListener('pageshow', function () { setLoading(false); });
                })();
            </script>

            @php
                $admin = config('production.admin_contact');
                $waText = rawurlencode('Halo Admin '.$admin['name'].', saya lupa password akun Production Monitoring Repro. Username / kode karu saya: ');
            @endphp
            <a href="https://wa.me/{{ $admin['whatsapp'] }}?text={{ $waText }}" target="_blank" rel="noopener"
               class="login-help mt-8 flex items-center gap-3 rounded-xl border px-4 py-3.5 transition-colors">
                <span class="grid place-items-center w-9 h-9 rounded-full shrink-0" style="background:#25d366;color:#fff"><x-icon name="message-circle" :size="18" /></span>
                <span class="min-w-0 flex-1">
                    <span class="block text-[13.5px] font-semibold">Lupa password?</span>
                    <span class="block text-[12.5px]" style="color:var(--muted)">Hubungi Admin Master {{ $admin['name'] }} via WhatsApp · {{ $admin['whatsapp_display'] }}</span>
                </span>
                <x-icon name="chevron-right" :size="18" class="shrink-0" style="color:var(--muted)" />
            </a>
        </div>

        <div class="w-full max-w-[420px] mx-auto pt-6 text-[12px]" style="color:var(--muted)">© {{ date('Y') }} SPINDO · Departemen Repro</div>
    </section>
</main>
</body>
</html>
