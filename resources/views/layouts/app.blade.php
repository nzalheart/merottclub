<!DOCTYPE html>
<html lang="en" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', \App\Support\Brand::name()) - Dynamic ELO Rankings</title>
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Outfit:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    
    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                        heading: ['Outfit', 'sans-serif'],
                    },
                    colors: {
                        primary: 'var(--color-primary)',
                        secondary: 'var(--color-secondary)',
                        ink: 'var(--color-ink)',
                        surface: 'var(--color-surface)',
                    }
                }
            }
        }
    </script>
    
    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <style>
        [x-cloak] { display: none !important; }

        :root {
            --color-bg: #ffffff;
            --color-ink: #0f172a;
            --color-muted: #64748b;
            --color-surface: #f8fafc;
            --color-border: #e2e8f0;
            --color-primary: {{ $theme->primary_color ?? '#DC143C' }};
            --color-secondary: {{ $theme->secondary_color ?? '#003893' }};
        }

        body {
            font-family: 'Inter', sans-serif;
            -webkit-tap-highlight-color: transparent;
            background: var(--color-bg);
            color: var(--color-ink);
        }
        h1, h2, h3, .font-heading {
            font-family: 'Outfit', sans-serif;
        }

        .surface-card {
            background: var(--color-bg);
            border: 1px solid var(--color-border);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .dock-bar {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(16px);
            border-top: 1px solid var(--color-border);
        }

        .bg-primary { background-color: var(--color-primary); }
        .bg-secondary { background-color: var(--color-secondary); }
        .bg-primary-soft { background-color: color-mix(in srgb, var(--color-primary) 12%, white); }
        .bg-secondary-soft { background-color: color-mix(in srgb, var(--color-secondary) 12%, white); }
        .text-primary { color: var(--color-primary); }
        .text-secondary { color: var(--color-secondary); }
        .text-muted { color: var(--color-muted); }
        .border-primary { border-color: var(--color-primary); }
        .border-secondary { border-color: var(--color-secondary); }
        .border-theme { border-color: var(--color-border); }
        .ring-primary-soft { box-shadow: 0 0 0 2px color-mix(in srgb, var(--color-primary) 35%, transparent); }
        .ring-secondary-soft { box-shadow: 0 0 0 2px color-mix(in srgb, var(--color-secondary) 35%, transparent); }
        .shadow-primary { box-shadow: 0 8px 20px -8px color-mix(in srgb, var(--color-primary) 45%, transparent); }
        .shadow-secondary { box-shadow: 0 8px 20px -8px color-mix(in srgb, var(--color-secondary) 45%, transparent); }

        .pill-active {
            background-color: var(--color-primary);
            color: #fff;
            border-color: var(--color-primary);
            box-shadow: 0 8px 20px -8px color-mix(in srgb, var(--color-primary) 45%, transparent);
        }
        .pill-idle {
            background-color: var(--color-surface);
            color: var(--color-ink);
            border-color: var(--color-border);
        }
        .pill-idle:hover {
            border-color: color-mix(in srgb, var(--color-secondary) 40%, var(--color-border));
            color: var(--color-secondary);
        }

        .nav-link-active {
            background-color: color-mix(in srgb, var(--color-secondary) 10%, white);
            color: var(--color-secondary);
        }
        .nav-link-idle {
            color: var(--color-muted);
        }
        .nav-link-idle:hover {
            color: var(--color-ink);
            background-color: var(--color-surface);
        }

        .app-shell-bg {
            background:
                radial-gradient(ellipse 70% 40% at 50% -10%, color-mix(in srgb, var(--color-primary) 8%, white), transparent),
                radial-gradient(ellipse 50% 30% at 100% 0%, color-mix(in srgb, var(--color-secondary) 6%, white), transparent),
                var(--color-bg);
        }
    </style>
</head>
<body class="h-full antialiased selection:bg-primary selection:text-white app-shell-bg">

    <div class="min-h-screen w-full flex justify-center">
        <div class="w-full max-w-md lg:max-w-6xl min-h-screen bg-white flex flex-col relative pb-24 lg:pb-10 shadow-sm border-x border-theme lg:border-slate-200/80">
            
            <!-- App Top Bar Header -->
            <header class="sticky top-0 z-30 bg-white/95 backdrop-blur-md px-5 py-4 lg:px-8 border-b border-theme flex items-center justify-between gap-4">
                <a href="{{ route('leaderboard') }}" class="flex items-center gap-3 min-w-0 hover:opacity-90 transition">
                    @if($logoUrl = \App\Support\Brand::logoUrl())
                        <img src="{{ $logoUrl }}" alt="{{ \App\Support\Brand::name() }}" class="w-10 h-10 shrink-0 rounded-xl object-cover shadow-sm">
                    @else
                        <div class="w-10 h-10 shrink-0 rounded-xl p-0.5 shadow-sm" style="background: linear-gradient(135deg, var(--color-primary), var(--color-secondary));">
                            <div class="w-full h-full bg-white rounded-[10px] flex items-center justify-center font-heading font-black text-xl text-primary">
                                TT
                            </div>
                        </div>
                    @endif
                    <h1 class="min-w-0 font-heading font-bold text-lg leading-none tracking-tight text-ink truncate">{{ \App\Support\Brand::name() }}</h1>
                </a>

                @php($showAdminLinks = ! auth()->check() || auth()->user()->canEnterAdmin())

                {{-- Desktop horizontal nav --}}
                <nav class="hidden lg:flex items-center gap-1 flex-1 justify-center">
                    <a href="{{ route('leaderboard') }}" class="px-4 py-2 rounded-xl text-sm font-medium transition {{ request()->routeIs('leaderboard') ? 'nav-link-active' : 'nav-link-idle' }}">
                        Rankings
                    </a>
                    <a href="{{ route('matches') }}" class="px-4 py-2 rounded-xl text-sm font-medium transition {{ request()->routeIs('matches') ? 'nav-link-active' : 'nav-link-idle' }}">
                        Scores
                    </a>
                    @auth
                        <a href="{{ route('matches.requests') }}" class="px-4 py-2 rounded-xl text-sm font-medium transition {{ request()->routeIs('matches.requests', 'matches.challenge', 'matches.start') ? 'nav-link-active' : 'nav-link-idle' }}">
                            Matches
                            @if(($openMatchCount ?? 0) > 0)
                                <span class="ml-1 inline-flex min-w-[1.25rem] justify-center rounded-full bg-primary px-1.5 text-[10px] font-bold text-white">{{ $openMatchCount }}</span>
                            @endif
                        </a>
                    @endauth
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                        <button type="button"
                                @click="open = !open"
                                class="px-4 py-2 rounded-xl text-sm font-medium transition inline-flex items-center gap-1 {{ request()->routeIs('tournaments.*') ? 'nav-link-active' : 'nav-link-idle' }}"
                                aria-haspopup="true"
                                :aria-expanded="open">
                            Tournaments
                            <svg class="w-3.5 h-3.5 opacity-70" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                        </button>
                        <div x-show="open" x-cloak class="absolute left-1/2 -translate-x-1/2 mt-2 w-72 rounded-xl border border-theme bg-white shadow-lg py-1 z-50">
                            <a href="{{ route('tournaments.index') }}" class="block px-3 py-2 text-sm font-semibold text-secondary hover:bg-surface">
                                All tournaments
                            </a>
                            <div class="border-t border-theme my-1"></div>
                            @forelse($navTournaments ?? [] as $navTournament)
                                <a href="{{ route('tournaments.show', $navTournament) }}" class="block px-3 py-2 hover:bg-surface">
                                    <div class="text-sm font-medium text-ink truncate">{{ $navTournament->name }}</div>
                                    <div class="mt-1">
                                        @include('tournaments.partials.status-pill', [
                                            'label' => $navTournament->statusLabel(),
                                            'classes' => $navTournament->statusPillClasses(),
                                        ])
                                    </div>
                                </a>
                            @empty
                                <div class="px-3 py-3 text-sm text-muted">No tournaments yet.</div>
                            @endforelse
                        </div>
                    </div>
                    <a href="{{ route('head-to-head') }}" class="px-4 py-2 rounded-xl text-sm font-medium transition {{ request()->routeIs('head-to-head') ? 'nav-link-active' : 'nav-link-idle' }}">
                        Head-to-Head
                    </a>
                    @if($showAdminLinks)
                        <a href="/admin/match-records/create" class="px-4 py-2 rounded-xl text-sm font-medium text-primary hover:bg-primary-soft transition">
                            + Score Match
                        </a>
                    @endif
                </nav>
                
                <div class="shrink-0 flex items-center gap-2">
                    @guest
                        <a href="{{ route('apply') }}" class="px-3 py-1.5 lg:px-4 lg:py-2 rounded-lg text-xs lg:text-sm font-semibold bg-primary-soft text-primary border border-primary hover:bg-primary hover:text-white transition">
                            Apply
                        </a>
                    @endguest
                    @if($showAdminLinks)
                        <a href="/admin/login" class="px-3 py-1.5 lg:px-4 lg:py-2 rounded-lg text-xs lg:text-sm font-semibold bg-secondary-soft text-secondary border border-secondary hover:bg-secondary hover:text-white transition flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"></path></svg>
                            Portal
                        </a>
                    @endif
                    @auth
                        <span class="max-w-[7.5rem] sm:max-w-[14rem] truncate text-sm font-semibold text-ink" title="{{ auth()->user()->name }}">{{ auth()->user()->name }}</span>
                        <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                            @if(($openMatchCount ?? 0) > 0)
                                <span class="absolute -top-0.5 -right-0.5 z-10 w-2.5 h-2.5 rounded-full bg-primary border-2 border-white pointer-events-none"></span>
                            @endif
                            <button type="button" @click="open = !open" class="w-9 h-9 rounded-full overflow-hidden border border-secondary bg-secondary-soft text-secondary flex items-center justify-center font-heading font-bold text-sm" aria-label="Account menu" aria-haspopup="true" :aria-expanded="open">
                                @if($avatarUrl = auth()->user()->avatarPublicUrl())
                                    <img src="{{ $avatarUrl }}" alt="" class="w-full h-full object-cover">
                                @else
                                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                                @endif
                            </button>
                            <div x-show="open" x-cloak class="absolute right-0 mt-2 w-52 rounded-xl border border-theme bg-white shadow-lg py-1 z-50">
                                <a href="{{ route('matches.requests') }}" class="block px-3 py-2 text-sm font-medium text-ink hover:bg-surface">
                                    Matches
                                    @if(($openMatchCount ?? 0) > 0)
                                        <span class="text-primary">({{ $openMatchCount }})</span>
                                    @endif
                                </a>
                                <a href="{{ route('profile.edit') }}" class="block px-3 py-2 text-sm font-medium text-ink hover:bg-surface">Profile</a>
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="w-full text-left px-3 py-2 text-sm font-medium text-ink hover:bg-surface">Sign out</button>
                                </form>
                            </div>
                        </div>
                    @endauth
                </div>
            </header>

            <!-- Main Scrollable Content Area -->
            <main class="flex-1 px-4 py-5 lg:px-8 lg:py-8 w-full bg-white">
                @if(session('status'))
                    <div class="mb-4 rounded-xl border border-secondary bg-secondary-soft px-4 py-3 text-sm text-secondary">
                        {{ session('status') }}
                    </div>
                @endif
                @auth
                    @if(($openMatchCount ?? 0) > 0 && ! request()->routeIs('matches.requests', 'matches.challenge'))
                        <a href="{{ route('matches.requests') }}" class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-primary bg-primary-soft px-4 py-3 text-sm text-primary">
                            <span>
                                <strong>{{ $openMatchCount }}</strong>
                                open match {{ $openMatchCount === 1 ? 'request' : 'requests' }}.
                                Refresh after someone accepts — updates are not live.
                            </span>
                            <span class="shrink-0 font-semibold">Review</span>
                        </a>
                    @endif
                @endauth
                @yield('content')
            </main>

            <!-- Mobile App Fixed Bottom Dock -->
            <nav class="fixed bottom-0 z-40 w-full max-w-md dock-bar px-2 py-2 flex items-center justify-around lg:hidden left-1/2 -translate-x-1/2">
                <a href="{{ route('leaderboard') }}" class="flex flex-col items-center gap-1 p-2 rounded-xl text-xs font-medium transition {{ request()->routeIs('leaderboard') ? 'text-secondary font-semibold' : 'text-muted hover:text-ink' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"></path></svg>
                    <span>Rankings</span>
                </a>

                <a href="{{ route('matches') }}" class="flex flex-col items-center gap-1 p-2 rounded-xl text-xs font-medium transition {{ request()->routeIs('matches') ? 'text-secondary font-semibold' : 'text-muted hover:text-ink' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                    <span>Scores</span>
                </a>

                <a href="{{ route('matches.requests') }}" class="relative flex flex-col items-center gap-1 p-2 rounded-xl text-xs font-medium transition {{ request()->routeIs('matches.requests', 'matches.challenge', 'matches.start') ? 'text-secondary font-semibold' : 'text-muted hover:text-ink' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"></path></svg>
                    @if(($openMatchCount ?? 0) > 0)
                        <span class="absolute top-1 right-1 min-w-[1.05rem] h-[1.05rem] px-1 rounded-full bg-primary text-white text-[10px] font-bold leading-none inline-flex items-center justify-center">{{ $openMatchCount }}</span>
                    @endif
                    <span>Matches</span>
                </a>

                <a href="{{ route('tournaments.index') }}" class="flex flex-col items-center gap-1 p-2 rounded-xl text-xs font-medium transition {{ request()->routeIs('tournaments.*') ? 'text-secondary font-semibold' : 'text-muted hover:text-ink' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    <span>Events</span>
                </a>

                <a href="{{ route('head-to-head') }}" class="flex flex-col items-center gap-1 p-2 rounded-xl text-xs font-medium transition {{ request()->routeIs('head-to-head') ? 'text-secondary font-semibold' : 'text-muted hover:text-ink' }}">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"></path></svg>
                    <span>H2H</span>
                </a>

                @if($showAdminLinks)
                    <a href="/admin/match-records/create" class="flex flex-col items-center gap-1 p-2 rounded-xl text-xs font-medium text-primary hover:opacity-80 transition">
                        <div class="w-7 h-7 rounded-lg bg-primary-soft text-primary flex items-center justify-center font-bold">
                            +
                        </div>
                        <span>Score</span>
                    </a>
                @endif
            </nav>

        </div>
    </div>

</body>
</html>
