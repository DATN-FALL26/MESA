<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MESA - Hệ thống quản trị nhà hàng</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body { font-family: "Be Vietnam Pro", sans-serif; }
        .landing-slide { opacity: 0; transform: scale(1.02); transition: opacity 700ms ease, transform 700ms ease; }
        .landing-slide.active { opacity: 1; transform: scale(1); }
        .landing-dot { transition: width 200ms ease, background-color 200ms ease; }
        .landing-dot.active { width: 2rem; background: #f59e0b; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
    <main class="flex min-h-screen flex-col">
        <header class="border-b border-slate-200 bg-white">
            <div class="mx-auto flex w-full max-w-7xl items-center justify-between px-5 py-4 sm:px-8">
                <a href="{{ url('/') }}" class="flex items-center gap-3" aria-label="Trang chủ MESA">
                    <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-slate-950 text-xl font-extrabold text-amber-400 shadow-sm">M</span>
                    <span>
                        <span class="block text-lg font-extrabold tracking-tight text-slate-950">MESA</span>
                        <span class="block text-xs font-medium text-slate-500">Restaurant Management</span>
                    </span>
                </a>
                <a href="{{ route('login') }}"
                    class="rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-800 transition hover:border-slate-950 hover:bg-slate-950 hover:text-white">
                    Đăng nhập
                </a>
            </div>
        </header>

        <section class="mx-auto w-full max-w-7xl px-5 py-6 sm:px-8 lg:py-8">
            <div id="landing-carousel" class="relative h-[360px] overflow-hidden rounded-3xl bg-slate-950 shadow-xl shadow-slate-900/10 sm:h-[440px]">
                @foreach ([
                    ['file' => 'banner1nen.png', 'label' => 'Quản trị tập trung'],
                    ['file' => 'banner2nen.png', 'label' => 'Vận hành bếp thông minh'],
                    ['file' => 'banner3nen.png', 'label' => 'Bán hàng chuyên nghiệp'],
                ] as $index => $banner)
                    <div class="landing-slide {{ $index === 0 ? 'active' : '' }} absolute inset-0"
                        data-slide="{{ $index }}"
                        aria-hidden="{{ $index === 0 ? 'false' : 'true' }}">
                        <img src="{{ asset('images/' . $banner['file']) }}"
                            alt="{{ $banner['label'] }}"
                            class="h-full w-full object-cover">
                        <div class="absolute inset-0 bg-gradient-to-r from-slate-950/80 via-slate-950/30 to-transparent"></div>
                        <div class="absolute inset-x-0 bottom-0 p-6 text-white sm:p-10">
                            <p class="mb-2 text-xs font-bold uppercase tracking-[0.25em] text-amber-300">Hệ thống MESA</p>
                            <h1 class="max-w-xl text-2xl font-extrabold leading-tight sm:text-4xl">{{ $banner['label'] }}</h1>
                        </div>
                    </div>
                @endforeach

                <div class="absolute bottom-5 right-5 flex items-center gap-2 sm:bottom-8 sm:right-8" aria-label="Điều hướng banner">
                    @for ($i = 0; $i < 3; $i++)
                        <button type="button"
                            class="landing-dot {{ $i === 0 ? 'active' : '' }} h-2 w-2 rounded-full bg-white/70"
                            data-slide-to="{{ $i }}"
                            aria-label="Chuyển đến banner {{ $i + 1 }}"></button>
                    @endfor
                </div>
            </div>
        </section>

        <section class="mx-auto w-full max-w-7xl px-5 pb-10 sm:px-8">
            <div class="mb-5 flex items-end justify-between gap-4">
                <div>
                    <p class="text-sm font-bold uppercase tracking-[0.18em] text-amber-600">Chọn khu vực</p>
                    <h2 class="mt-1 text-2xl font-extrabold text-slate-950">Bắt đầu đăng nhập</h2>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @php
                    $areas = [
                        ['area' => 'admin', 'title' => 'Quản trị hệ thống', 'description' => 'Người dùng, vai trò và quyền', 'icon' => 'M9 12.75 11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 0 1-1.043 3.296 3.745 3.745 0 0 1-3.296 1.043A3.745 3.745 0 0 1 12 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 0 1-3.296-1.043 3.745 3.745 0 0 1-1.043-3.296A3.745 3.745 0 0 1 3 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 0 1 1.043-3.296 3.746 3.746 0 0 1 3.296-1.043A3.746 3.746 0 0 1 12 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 0 1 3.296 1.043 3.745 3.745 0 0 1 1.043 3.296A3.745 3.745 0 0 1 21 12Z'],
                        ['area' => 'kitchen', 'title' => 'Quản lý bếp', 'description' => 'Phiếu bếp và trạng thái món', 'icon' => 'M12 3v18M5.25 3v18M18.75 3v18M3 8.25h18'],
                        ['area' => 'inventory', 'title' => 'Quản lý kho', 'description' => 'Tồn kho và nhà cung cấp', 'icon' => 'M21 7.5 12 12.35 3 7.5m18 0L12 2.65 3 7.5m18 0v9L12 21.35 3 16.5v-9m9 4.85V21.35'],
                        ['area' => 'sales', 'title' => 'Bán hàng', 'description' => 'Bàn, đơn hàng và thanh toán', 'icon' => 'M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437m0 0L7.86 14.91a2.25 2.25 0 0 0 2.183 1.715h6.807a2.25 2.25 0 0 0 2.183-1.715l1.42-6.637H6.106m.386 0H19.5M9 21h.008v.008H9V21Zm7.5 0h.008v.008H16.5V21Z'],
                    ];
                @endphp

                @foreach ($areas as $item)
                    <a href="{{ route('login', ['area' => $item['area']]) }}"
                        class="group rounded-2xl border border-slate-200 bg-white p-5 shadow-sm transition duration-200 hover:-translate-y-1 hover:border-amber-400 hover:shadow-lg">
                        <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-slate-950 text-amber-400 transition group-hover:bg-amber-500 group-hover:text-slate-950">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                            </svg>
                        </div>
                        <h3 class="font-bold text-slate-950">{{ $item['title'] }}</h3>
                        <p class="mt-1 text-sm leading-6 text-slate-500">{{ $item['description'] }}</p>
                        <span class="mt-4 inline-flex items-center gap-2 text-sm font-bold text-slate-700 transition group-hover:text-amber-700">
                            Đăng nhập
                            <span aria-hidden="true">&rarr;</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </section>

        <footer class="mt-auto border-t border-slate-200 bg-white">
            <div class="mx-auto flex w-full max-w-7xl flex-col gap-2 px-5 py-5 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between sm:px-8">
                <p><strong class="text-slate-800">MESA</strong> - Hệ thống quản trị nhà hàng</p>
                <p>&copy; {{ date('Y') }} MESA. Liên hệ quản trị viên để được hỗ trợ.</p>
            </div>
        </footer>
    </main>

    <script>
        (() => {
            const carousel = document.getElementById('landing-carousel');
            if (!carousel) return;

            const slides = Array.from(carousel.querySelectorAll('[data-slide]'));
            const dots = Array.from(carousel.querySelectorAll('[data-slide-to]'));
            let current = 0;
            let timer;

            const showSlide = (index) => {
                current = (index + slides.length) % slides.length;
                slides.forEach((slide, slideIndex) => {
                    const active = slideIndex === current;
                    slide.classList.toggle('active', active);
                    slide.setAttribute('aria-hidden', active ? 'false' : 'true');
                });
                dots.forEach((dot, dotIndex) => dot.classList.toggle('active', dotIndex === current));
            };

            const restartTimer = () => {
                window.clearInterval(timer);
                timer = window.setInterval(() => showSlide(current + 1), 5000);
            };

            dots.forEach((dot) => {
                dot.addEventListener('click', () => {
                    showSlide(Number(dot.dataset.slideTo));
                    restartTimer();
                });
            });

            restartTimer();
        })();
    </script>
</body>
</html>
