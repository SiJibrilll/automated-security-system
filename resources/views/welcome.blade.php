<!DOCTYPE html>
<html lang="id">
    <head>
        @include('partials.head', ['title' => 'Beranda'])
    </head>
    <body class="min-h-screen bg-[#FAFAF9] text-zinc-900 antialiased selection:bg-zinc-900 selection:text-white dark:bg-zinc-950 dark:text-zinc-100 dark:selection:bg-zinc-100 dark:selection:text-zinc-950">
        {{-- Top Bar --}}
        <header class="border-b border-zinc-200/80 dark:border-zinc-800/80">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-6">
                <a href="{{ route('home') }}" class="flex items-center gap-3 text-sm font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">
                    <span class="flex size-8 items-center justify-center rounded border border-zinc-300 bg-white text-zinc-900 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100">
                        <x-app-logo-icon class="size-4" aria-hidden="true" />
                    </span>
                    <span class="flex flex-col leading-none">
                        <span>{{ config('app.name', 'Automated Security System') }}</span>
                        <span class="mt-0.5 font-mono text-[11px] font-normal text-zinc-500 dark:text-zinc-400">SOC // Triase Insiden</span>
                    </span>
                </a>

                @if (Route::has('login'))
                    <nav class="flex items-center gap-2 text-sm">
                        @auth
                            <a
                                href="{{ route('incidents.index') }}"
                                class="rounded px-3 py-1.5 font-medium text-zinc-600 transition-colors hover:text-zinc-950 dark:text-zinc-400 dark:hover:text-zinc-100"
                            >
                                Data Insiden
                            </a>
                            <a
                                href="{{ route('dashboard') }}"
                                class="rounded border border-zinc-900 bg-zinc-900 px-3.5 py-1.5 font-medium text-white transition-colors hover:bg-zinc-800 dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                            >
                                Buka Dashboard
                            </a>
                        @else
                            <a
                                href="{{ route('login') }}"
                                class="rounded px-3.5 py-1.5 font-medium text-zinc-700 transition-colors hover:bg-zinc-200/60 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800/80 dark:hover:text-white"
                            >
                                Masuk
                            </a>

                            @if (Route::has('register'))
                                <a
                                    href="{{ route('register') }}"
                                    class="rounded border border-zinc-900 bg-zinc-900 px-3.5 py-1.5 font-medium text-white transition-colors hover:bg-zinc-800 dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                                >
                                    Daftar
                                </a>
                            @endif
                        @endauth
                    </nav>
                @endif
            </div>
        </header>

        <main>
            {{-- Hero Section --}}
            <section class="border-b border-zinc-200/80 dark:border-zinc-800/80">
                <div class="mx-auto grid max-w-6xl grid-cols-1 gap-12 px-6 py-16 lg:grid-cols-12 lg:items-start lg:gap-10 lg:py-24">
                    {{-- Left Column: Editorial Intro --}}
                    <div class="flex flex-col gap-6 lg:col-span-6 lg:pt-2">
                        <div class="flex items-center gap-2.5 font-mono text-xs uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                            <span class="size-2 rounded-full bg-emerald-600 dark:bg-emerald-500" aria-hidden="true"></span>
                            <span>Telemetri Hypervisor &amp; Triase Otomatis</span>
                        </div>

                        <h1 class="text-3xl font-semibold tracking-tight text-zinc-950 sm:text-4xl lg:text-[2.75rem] lg:leading-[1.12] dark:text-zinc-50">
                            Ubah peringatan sensor mentah menjadi keputusan insiden yang jelas.
                        </h1>

                        <p class="max-w-xl text-base leading-relaxed text-zinc-600 dark:text-zinc-400">
                            Kumpulkan log keamanan dari hypervisor dan sensor jaringan Anda, pisahkan alarm palsu secara otomatis, dan dapatkan langkah penanganan dalam bahasa yang mudah dipahami tanpa harus membongkar payload JSON satu per satu.
                        </p>

                        <div class="flex flex-wrap items-center gap-3 pt-2">
                            @auth
                                <a
                                    href="{{ route('dashboard') }}"
                                    class="inline-flex items-center gap-2 rounded border border-zinc-900 bg-zinc-900 px-5 py-2.5 text-sm font-medium text-white transition-colors hover:bg-zinc-800 dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                                >
                                    <span>Buka Dashboard Keamanan</span>
                                    <span aria-hidden="true">&rarr;</span>
                                </a>
                                <a
                                    href="{{ route('incidents.index') }}"
                                    class="inline-flex items-center gap-2 rounded border border-zinc-300 bg-white px-5 py-2.5 text-sm font-medium text-zinc-800 transition-colors hover:border-zinc-400 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-zinc-600 dark:hover:bg-zinc-800/80"
                                >
                                    Lihat Log Insiden
                                </a>
                            @else
                                @if (Route::has('login'))
                                    <a
                                        href="{{ route('login') }}"
                                        class="inline-flex items-center gap-2 rounded border border-zinc-900 bg-zinc-900 px-5 py-2.5 text-sm font-medium text-white transition-colors hover:bg-zinc-800 dark:border-zinc-100 dark:bg-zinc-100 dark:text-zinc-950 dark:hover:bg-white"
                                    >
                                        <span>Masuk ke Konsol</span>
                                        <span aria-hidden="true">&rarr;</span>
                                    </a>
                                @endif

                                @if (Route::has('register'))
                                    <a
                                        href="{{ route('register') }}"
                                        class="inline-flex items-center gap-2 rounded border border-zinc-300 bg-white px-5 py-2.5 text-sm font-medium text-zinc-800 transition-colors hover:border-zinc-400 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-zinc-600 dark:hover:bg-zinc-800/80"
                                    >
                                        Buat Akun Operator
                                    </a>
                                @endif
                            @endauth
                        </div>

                        {{-- Technical Metadata Row --}}
                        <dl class="mt-4 grid grid-cols-3 gap-6 border-t border-zinc-200 pt-6 dark:border-zinc-800">
                            <div>
                                <dt class="font-mono text-[11px] uppercase tracking-wider text-zinc-500 dark:text-zinc-500">Ingesti</dt>
                                <dd class="mt-1 font-mono text-sm font-medium text-zinc-900 dark:text-zinc-200">JSON API</dd>
                            </div>
                            <div>
                                <dt class="font-mono text-[11px] uppercase tracking-wider text-zinc-500 dark:text-zinc-500">Polling</dt>
                                <dd class="mt-1 font-mono text-sm font-medium text-zinc-900 dark:text-zinc-200">Tiap 5 Menit</dd>
                            </div>
                            <div>
                                <dt class="font-mono text-[11px] uppercase tracking-wider text-zinc-500 dark:text-zinc-500">Mesin AI</dt>
                                <dd class="mt-1 font-mono text-sm font-medium text-zinc-900 dark:text-zinc-200">Multi-LLM</dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Right Column: Authentic Incident Triage Readout --}}
                    <div class="lg:col-span-6">
                        <div class="overflow-hidden rounded-md border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900/70">
                            {{-- Window Bar --}}
                            <div class="flex items-center justify-between border-b border-zinc-200 bg-zinc-50 px-4 py-2.5 font-mono text-xs text-zinc-600 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400">
                                <span>INC-4082 &middot; proxmox-node-01</span>
                                <span class="text-zinc-400 dark:text-zinc-500">TCP :22</span>
                            </div>

                            {{-- Raw Sensor Input --}}
                            <div class="border-b border-zinc-200 p-5 dark:border-zinc-800">
                                <div class="mb-2.5 flex items-center justify-between">
                                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        1. Peringatan Sensor Masuk
                                    </span>
                                    <span class="rounded border border-red-200 bg-red-50 px-2 py-0.5 font-mono text-[11px] font-medium text-red-700 dark:border-red-900/60 dark:bg-red-950/60 dark:text-red-400">
                                        TINGKAT: TINGGI
                                    </span>
                                </div>
                                <p class="font-mono text-xs font-medium text-zinc-900 dark:text-zinc-100">
                                    ET SCAN Potential SSH Brute Force Attempt
                                </p>
                                <div class="mt-3 grid grid-cols-2 gap-x-4 gap-y-1.5 rounded border border-zinc-200/80 bg-zinc-50/80 p-3 font-mono text-xs text-zinc-600 dark:border-zinc-800 dark:bg-zinc-950/70 dark:text-zinc-400">
                                    <div><span class="text-zinc-400 dark:text-zinc-500">src_ip:</span> 185.220.101.4</div>
                                    <div><span class="text-zinc-400 dark:text-zinc-500">dest:</span> 10.0.4.12:22</div>
                                    <div><span class="text-zinc-400 dark:text-zinc-500">proto:</span> TCP</div>
                                    <div><span class="text-zinc-400 dark:text-zinc-500">status:</span> antre &rarr; dianalisis</div>
                                </div>
                            </div>

                            {{-- Structured Verdict Output --}}
                            <div class="p-5">
                                <div class="mb-3 flex items-center justify-between">
                                    <span class="font-mono text-[11px] font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        2. Hasil Analisis Triase
                                    </span>
                                    <div class="flex items-center gap-3 font-mono text-[11px]">
                                        <span class="text-zinc-500 dark:text-zinc-400">Keyakinan <strong class="text-zinc-900 dark:text-zinc-100">94%</strong></span>
                                        <span class="text-zinc-300 dark:text-zinc-700">|</span>
                                        <span class="text-emerald-700 dark:text-emerald-400">Ancaman Nyata</span>
                                    </div>
                                </div>

                                <p class="text-sm leading-relaxed text-zinc-700 dark:text-zinc-300">
                                    Terdeteksi percobaan login SSH gagal secara berulang dari alamat eksternal menuju host internal <code class="rounded bg-zinc-100 px-1.5 py-0.5 font-mono text-xs text-zinc-800 dark:bg-zinc-800 dark:text-zinc-200">10.0.4.12</code>. Bukan alarm palsu.
                                </p>

                                <div class="mt-4 border-t border-zinc-100 pt-3.5 dark:border-zinc-800/80">
                                    <div class="mb-2 font-mono text-[11px] uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
                                        Rekomendasi Tindakan
                                    </div>
                                    <ol class="flex flex-col gap-1.5 text-xs text-zinc-700 dark:text-zinc-300">
                                        <li class="flex items-baseline gap-2.5">
                                            <span class="font-mono text-zinc-400 dark:text-zinc-500">01</span>
                                            <span>Blokir IP sumber <span class="font-mono">185.220.101.4</span> pada firewall hypervisor.</span>
                                        </li>
                                        <li class="flex items-baseline gap-2.5">
                                            <span class="font-mono text-zinc-400 dark:text-zinc-500">02</span>
                                            <span>Pastikan login SSH berbasis kata sandi dinonaktifkan dan gunakan SSH key.</span>
                                        </li>
                                        <li class="flex items-baseline gap-2.5">
                                            <span class="font-mono text-zinc-400 dark:text-zinc-500">03</span>
                                            <span>Periksa log autentikasi pada <span class="font-mono">proxmox-node-01</span> untuk memastikan tidak ada sesi masuk yang berhasil.</span>
                                        </li>
                                    </ol>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Operational Pipeline Section --}}
            <section class="mx-auto max-w-6xl px-6 py-16 lg:py-20">
                <div class="mb-10 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p class="font-mono text-xs uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Cara Kerja Sistem</p>
                        <h2 class="mt-1 text-xl font-semibold tracking-tight text-zinc-950 dark:text-zinc-50">
                            Dirancang untuk operasional yang tenang, bukan tumpukan alarm.
                        </h2>
                    </div>
                    <p class="font-mono text-xs text-zinc-500 dark:text-zinc-400">
                        Hemat kuota &mdash; tanpa permintaan AI saat antrean kosong
                    </p>
                </div>

                <div class="grid grid-cols-1 divide-y divide-zinc-200 border border-zinc-200 bg-white md:grid-cols-3 md:divide-x md:divide-y-0 dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-900/50">
                    <article class="flex flex-col gap-3 p-6">
                        <span class="font-mono text-xs text-zinc-400 dark:text-zinc-500">01 / INGESTI</span>
                        <h3 class="text-base font-semibold text-zinc-950 dark:text-zinc-100">Log Insiden Terpusat</h3>
                        <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                            Sensor mengirim data JSON mentah langsung ke API sistem. Setiap signature, node hypervisor, alamat IP, port, dan payload asli tersimpan utuh untuk kebutuhan inspeksi teknis.
                        </p>
                    </article>

                    <article class="flex flex-col gap-3 p-6">
                        <span class="font-mono text-xs text-zinc-400 dark:text-zinc-500">02 / POLLING &amp; TRIASE</span>
                        <h3 class="text-base font-semibold text-zinc-950 dark:text-zinc-100">Analisis Terjadwal yang Tangguh</h3>
                        <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                            Proses latar memeriksa insiden yang belum dianalisis dan melewati pemanggilan AI saat tidak ada data baru. Jika terjadi gangguan HTTP pada penyedia AI, error dicatat di log dan insiden tetap menunggu antrean.
                        </p>
                    </article>

                    <article class="flex flex-col gap-3 p-6">
                        <span class="font-mono text-xs text-zinc-400 dark:text-zinc-500">03 / RESPONS</span>
                        <h3 class="text-base font-semibold text-zinc-950 dark:text-zinc-100">Panduan Bahasa Awam</h3>
                        <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-400">
                            Operator langsung melihat pemisahan antara ancaman nyata dan alarm palsu, skor keyakinan AI, serta daftar langkah mitigasi konkret&mdash;lengkap dengan analisis manual satu klik bila diperlukan.
                        </p>
                    </article>
                </div>
            </section>
        </main>

        {{-- Minimal Footer --}}
        <footer class="border-t border-zinc-200/80 dark:border-zinc-800/80">
            <div class="mx-auto flex max-w-6xl flex-col items-start justify-between gap-2 px-6 py-6 font-mono text-xs text-zinc-500 sm:flex-row sm:items-center dark:text-zinc-500">
                <span>{{ config('app.name', 'Automated Security System') }}</span>
                <span>Deteksi Insiden Otomatis &amp; Triase AI</span>
            </div>
        </footer>
    </body>
</html>
