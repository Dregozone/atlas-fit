<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Atlas Fit – A free training, nutrition and weight tracker. Follow a structured weekly split, log workouts fast, hit your macro targets and track your weight.">
        <meta name="theme-color" content="#0a0a0a">

        <title>{{ config('app.name', 'Atlas Fit') }} – Transform Your Body, Elevate Your Life</title>

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700,800" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        <style>
            @keyframes float {
                0%, 100% { transform: translateY(0px); }
                50% { transform: translateY(-20px); }
            }
            @keyframes pulse-glow {
                0%, 100% { box-shadow: 0 0 20px rgba(16, 185, 129, 0.3); }
                50% { box-shadow: 0 0 60px rgba(16, 185, 129, 0.6); }
            }
            @keyframes gradient-shift {
                0% { background-position: 0% 50%; }
                50% { background-position: 100% 50%; }
                100% { background-position: 0% 50%; }
            }
            .float { animation: float 6s ease-in-out infinite; }
            .float-delay-1 { animation: float 6s ease-in-out 1s infinite; }
            .float-delay-2 { animation: float 6s ease-in-out 2s infinite; }
            .reveal {
                opacity: 0;
                transform: translateY(40px);
                transition: opacity 0.8s ease, transform 0.8s ease;
            }
            .reveal.visible { opacity: 1; transform: translateY(0); }
            .reveal-delay-1 { transition-delay: 0.1s; }
            .reveal-delay-2 { transition-delay: 0.2s; }
            .reveal-delay-3 { transition-delay: 0.3s; }
            .reveal-delay-4 { transition-delay: 0.45s; }
            .gradient-text {
                background: linear-gradient(135deg, #10b981, #06b6d4, #a78bfa);
                background-size: 200% 200%;
                animation: gradient-shift 6s ease infinite;
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
            }
            .glass-card {
                background: rgba(255, 255, 255, 0.04);
                backdrop-filter: blur(12px);
                border: 1px solid rgba(255, 255, 255, 0.08);
            }
            .mesh-bg {
                background:
                    radial-gradient(ellipse at 20% 50%, rgba(16, 185, 129, 0.12) 0%, transparent 50%),
                    radial-gradient(ellipse at 80% 20%, rgba(6, 182, 212, 0.12) 0%, transparent 50%),
                    radial-gradient(ellipse at 60% 100%, rgba(139, 92, 246, 0.08) 0%, transparent 50%),
                    #0a0a0a;
            }
            #navbar { transition: background 0.3s ease, box-shadow 0.3s ease; }
            #navbar.scrolled {
                background: rgba(10, 10, 10, 0.95);
                backdrop-filter: blur(20px);
                box-shadow: 0 1px 0 rgba(255, 255, 255, 0.08);
            }
            #mobile-menu { max-height: 0; overflow: hidden; transition: max-height 0.4s ease; }
            #mobile-menu.open { max-height: 420px; }
            .faq-answer { max-height: 0; overflow: hidden; transition: max-height 0.4s ease; }
            .faq-answer.open { max-height: 500px; }
            .faq-icon { transition: transform 0.3s ease; }
            .faq-item.open .faq-icon { transform: rotate(45deg); }
            .glow-btn { animation: pulse-glow 3s ease-in-out infinite; }
            #cookie-banner { transition: transform 0.5s ease, opacity 0.5s ease; }
            #cookie-banner.hidden { display: none; }
        </style>
    </head>

    <body class="bg-[#0a0a0a] text-white antialiased overflow-x-hidden">

        <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-4 focus:left-4 focus:z-[100] focus:px-4 focus:py-2 focus:bg-emerald-500 focus:text-black focus:rounded-lg focus:font-semibold">
            Skip to main content
        </a>

        <nav id="navbar" class="fixed top-0 left-0 right-0 z-50 px-6 py-4" role="navigation" aria-label="Main navigation">
            <div class="max-w-7xl mx-auto flex items-center justify-between">
                <a href="{{ route('home') }}" class="flex items-center gap-3 group" aria-label="Atlas Fit - go to homepage">
                    <div class="flex items-center justify-center w-9 h-9 rounded-xl bg-emerald-500 group-hover:bg-emerald-400 transition-colors" aria-hidden="true">
                        <x-app-logo-icon class="size-5 fill-current text-white" />
                    </div>
                    <span class="text-lg font-bold text-white">Atlas<span class="text-emerald-400">Fit</span></span>
                </a>

                <ul class="hidden md:flex items-center gap-8 list-none" role="menubar">
                    <li role="none"><a href="#features" class="text-sm text-zinc-400 hover:text-white transition-colors" role="menuitem">Features</a></li>
                    <li role="none"><a href="#how-it-works" class="text-sm text-zinc-400 hover:text-white transition-colors" role="menuitem">How It Works</a></li>
                    <li role="none"><a href="#free" class="text-sm text-zinc-400 hover:text-white transition-colors" role="menuitem">Free to use</a></li>
                    <li role="none"><a href="#faq" class="text-sm text-zinc-400 hover:text-white transition-colors" role="menuitem">FAQ</a></li>
                </ul>

                <div class="hidden md:flex items-center gap-3">
                    @auth
                        <a href="{{ route('dashboard') }}" class="px-4 py-2 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-500 rounded-lg transition-colors">Dashboard</a>
                    @else
                        @if (Route::has('login'))
                            <a href="{{ route('login') }}" class="px-4 py-2 text-sm font-medium text-zinc-300 hover:text-white transition-colors">Log in</a>
                        @endif
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="px-5 py-2 text-sm font-semibold text-black bg-emerald-400 hover:bg-emerald-300 rounded-lg transition-all glow-btn">Start Free</a>
                        @endif
                    @endauth
                </div>

                <button id="mobile-menu-btn" class="md:hidden flex flex-col gap-1.5 p-2 rounded-lg hover:bg-white/10 transition-colors" aria-expanded="false" aria-controls="mobile-menu" aria-label="Toggle mobile menu" type="button">
                    <span class="block w-5 h-0.5 bg-white rounded transition-all" aria-hidden="true"></span>
                    <span class="block w-5 h-0.5 bg-white rounded transition-all" aria-hidden="true"></span>
                    <span class="block w-5 h-0.5 bg-white rounded transition-all" aria-hidden="true"></span>
                </button>
            </div>

            <div id="mobile-menu" role="menu" aria-label="Mobile navigation">
                <div class="max-w-7xl mx-auto mt-4 pb-4 flex flex-col gap-1 border-t border-white/10 pt-4">
                    <a href="#features" class="text-sm text-zinc-400 hover:text-white py-2 transition-colors" role="menuitem">Features</a>
                    <a href="#how-it-works" class="text-sm text-zinc-400 hover:text-white py-2 transition-colors" role="menuitem">How It Works</a>
                    <a href="#free" class="text-sm text-zinc-400 hover:text-white py-2 transition-colors" role="menuitem">Free to use</a>
                    <a href="#faq" class="text-sm text-zinc-400 hover:text-white py-2 transition-colors" role="menuitem">FAQ</a>
                    <div class="flex gap-3 mt-3">
                        @auth
                            <a href="{{ route('dashboard') }}" class="flex-1 text-center px-4 py-2.5 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-500 rounded-lg transition-colors">Dashboard</a>
                        @else
                            @if (Route::has('login'))
                                <a href="{{ route('login') }}" class="flex-1 text-center px-4 py-2.5 text-sm font-medium text-zinc-300 border border-white/20 hover:border-white/40 rounded-lg transition-colors">Log in</a>
                            @endif
                            @if (Route::has('register'))
                                <a href="{{ route('register') }}" class="flex-1 text-center px-4 py-2.5 text-sm font-semibold text-black bg-emerald-400 hover:bg-emerald-300 rounded-lg transition-colors">Start Free</a>
                            @endif
                        @endauth
                    </div>
                </div>
            </div>
        </nav>

        <main id="main-content">

            <section class="relative min-h-screen mesh-bg flex items-center justify-center overflow-hidden pt-20" aria-labelledby="hero-heading">
                <div class="absolute top-1/4 left-1/4 w-96 h-96 bg-emerald-500/10 rounded-full blur-3xl float pointer-events-none" aria-hidden="true"></div>
                <div class="absolute bottom-1/4 right-1/4 w-80 h-80 bg-cyan-500/10 rounded-full blur-3xl float-delay-1 pointer-events-none" aria-hidden="true"></div>
                <div class="absolute top-1/2 right-1/3 w-64 h-64 bg-violet-500/10 rounded-full blur-3xl float-delay-2 pointer-events-none" aria-hidden="true"></div>
                <div class="absolute inset-0 opacity-[0.03] pointer-events-none" aria-hidden="true" style="background-image: linear-gradient(rgba(255,255,255,.6) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.6) 1px, transparent 1px); background-size: 60px 60px;"></div>

                <div class="relative z-10 max-w-7xl mx-auto px-6 py-20 text-center">
                    <div class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-sm font-medium mb-8 reveal">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse" aria-hidden="true"></span>
                        Free training, nutrition &amp; weight tracker
                    </div>

                    <h1 id="hero-heading" class="text-5xl md:text-7xl lg:text-8xl font-black leading-none mb-6 reveal reveal-delay-1">
                        Transform Your Body.<br>
                        <span class="gradient-text">Elevate Your Life.</span>
                    </h1>

                    <p class="max-w-2xl mx-auto text-lg md:text-xl text-zinc-400 leading-relaxed mb-10 reveal reveal-delay-2">
                        Atlas Fit gives you a structured weekly training plan, quick workout logging, macro targets for your goal and weight tracking with projections &#8212; all in one free app.
                    </p>

                    <div class="flex flex-col sm:flex-row items-center justify-center gap-4 mb-16 reveal reveal-delay-3">
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="w-full sm:w-auto px-8 py-4 text-base font-bold text-black bg-emerald-400 hover:bg-emerald-300 rounded-xl transition-all hover:scale-105 hover:shadow-[0_0_40px_rgba(16,185,129,0.5)] glow-btn" aria-label="Create your free Atlas Fit account">
                                Start for Free &#8594;
                            </a>
                        @endif
                        <a href="#how-it-works" class="w-full sm:w-auto px-8 py-4 text-base font-medium text-white border border-white/20 hover:border-white/40 rounded-xl transition-all hover:bg-white/5">
                            See how it works
                        </a>
                    </div>

                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 md:gap-6 max-w-3xl mx-auto reveal reveal-delay-4">
                        <div class="glass-card rounded-2xl p-5 text-center">
                            <div class="text-3xl md:text-4xl font-black text-white mb-1">Free</div>
                            <div class="text-xs text-zinc-500 uppercase tracking-widest">No plans or card</div>
                        </div>
                        <div class="glass-card rounded-2xl p-5 text-center">
                            <div class="text-3xl md:text-4xl font-black text-emerald-400 mb-1">3-week</div>
                            <div class="text-xs text-zinc-500 uppercase tracking-widest">Sets &amp; reps rotation</div>
                        </div>
                        <div class="glass-card rounded-2xl p-5 text-center">
                            <div class="text-3xl md:text-4xl font-black text-cyan-400 mb-1">Macros</div>
                            <div class="text-xs text-zinc-500 uppercase tracking-widest">From your weight &amp; goal</div>
                        </div>
                        <div class="glass-card rounded-2xl p-5 text-center">
                            <div class="text-3xl md:text-4xl font-black text-violet-400 mb-1">API</div>
                            <div class="text-xs text-zinc-500 uppercase tracking-widest">For your own tools</div>
                        </div>
                    </div>
                </div>

                <div class="absolute bottom-8 left-1/2 -translate-x-1/2 flex flex-col items-center gap-2 text-zinc-600 animate-bounce" aria-hidden="true">
                    <span class="text-xs uppercase tracking-widest">Scroll</span>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </div>
            </section>

            <section id="features" class="py-24 px-6" aria-labelledby="features-heading">
                <div class="max-w-7xl mx-auto">
                    <div class="text-center mb-16 reveal">
                        <span class="text-emerald-400 text-sm font-semibold uppercase tracking-widest">Everything you need</span>
                        <h2 id="features-heading" class="text-4xl md:text-5xl font-black text-white mt-3 mb-4">Your complete fitness arsenal</h2>
                        <p class="text-zinc-400 max-w-xl mx-auto leading-relaxed">A training plan, a workout log, macro targets and weight tracking &#8212; the tools you need, in one place.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <div class="glass-card rounded-2xl p-8 transition-all group reveal reveal-delay-1 hover:bg-white/[0.07]">
                            <div class="w-12 h-12 rounded-xl bg-emerald-500/20 flex items-center justify-center mb-6" aria-hidden="true">
                                <svg class="w-6 h-6 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-white mb-3">Quick Workout Logging</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Log a set in a few taps between sets. Plate buttons add the weight for you, and your recent workouts are always one glance away.</p>
                        </div>

                        <div class="glass-card rounded-2xl p-8 transition-all group reveal reveal-delay-2">
                            <div class="w-12 h-12 rounded-xl bg-cyan-500/20 flex items-center justify-center mb-6" aria-hidden="true">
                                <svg class="w-6 h-6 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-white mb-3">Macro Targets</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Get carb, protein, fat and calorie targets from your weight and goal. Log meals from a traffic-light food catalogue and see what&#8217;s left for today.</p>
                        </div>

                        <div class="glass-card rounded-2xl p-8 transition-all group reveal reveal-delay-3">
                            <div class="w-12 h-12 rounded-xl bg-violet-500/20 flex items-center justify-center mb-6" aria-hidden="true">
                                <svg class="w-6 h-6 text-violet-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-white mb-3">A Structured Weekly Split</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Train on a weekly split with a 3-week sets and reps rotation. Make it yours: choose each day&#8217;s session and switch off exercises you don&#8217;t want.</p>
                        </div>

                        <div class="glass-card rounded-2xl p-8 transition-all group reveal reveal-delay-1">
                            <div class="w-12 h-12 rounded-xl bg-orange-500/20 flex items-center justify-center mb-6" aria-hidden="true">
                                <svg class="w-6 h-6 text-orange-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-white mb-3">Body Weight Goals</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Log your weigh-ins, set a target weight and follow your trend on charts. Projections show when you&#8217;re on course to reach your goal.</p>
                        </div>

                        <div class="glass-card rounded-2xl p-8 transition-all group reveal reveal-delay-2">
                            <div class="w-12 h-12 rounded-xl bg-pink-500/20 flex items-center justify-center mb-6" aria-hidden="true">
                                <svg class="w-6 h-6 text-pink-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-white mb-3">Achievements</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Unlock achievements as your big lifts climb, and see your personal bests for the overhead press, bench press, squat and deadlift on your dashboard.</p>
                        </div>

                        <div class="glass-card rounded-2xl p-8 transition-all group reveal reveal-delay-3">
                            <div class="w-12 h-12 rounded-xl bg-yellow-500/20 flex items-center justify-center mb-6" aria-hidden="true">
                                <svg class="w-6 h-6 text-yellow-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4"/></svg>
                            </div>
                            <h3 class="text-lg font-bold text-white mb-3">An API for Your Own Tools</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Create a personal API token and read your upcoming workouts and macro targets from your own scripts, widgets or spreadsheets.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section id="how-it-works" class="py-24 px-6 border-y border-white/5" style="background:rgba(255,255,255,0.02)" aria-labelledby="how-it-works-heading">
                <div class="max-w-7xl mx-auto">
                    <div class="text-center mb-16 reveal">
                        <span class="text-emerald-400 text-sm font-semibold uppercase tracking-widest">Simple setup</span>
                        <h2 id="how-it-works-heading" class="text-4xl md:text-5xl font-black text-white mt-3 mb-4">Get started in 3 steps</h2>
                        <p class="text-zinc-400 max-w-xl mx-auto">From sign-up to your first logged workout in a few minutes. No complicated setup.</p>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-10">
                        <div class="text-center reveal reveal-delay-1">
                            <div class="relative inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-emerald-500/20 border border-emerald-500/30 mb-6 mx-auto">
                                <span class="text-2xl font-black text-emerald-400" aria-hidden="true">1</span>
                                <div class="absolute -top-2 -right-2 w-5 h-5 bg-emerald-500 rounded-full flex items-center justify-center" aria-hidden="true">
                                    <svg class="w-3 h-3 text-black" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                </div>
                            </div>
                            <h3 class="text-xl font-bold text-white mb-3">Create your account</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Sign up free. Add your body weight and goal to your profile and your macro targets are worked out for you.</p>
                        </div>

                        <div class="text-center reveal reveal-delay-2">
                            <div class="relative inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-cyan-500/20 border border-cyan-500/30 mb-6 mx-auto">
                                <span class="text-2xl font-black text-cyan-400" aria-hidden="true">2</span>
                            </div>
                            <h3 class="text-xl font-bold text-white mb-3">Make the plan yours</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Start on the built-in weekly split. Choose the session for each day and switch off any exercise you don&#8217;t want to do.</p>
                        </div>

                        <div class="text-center reveal reveal-delay-3">
                            <div class="relative inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-violet-500/20 border border-violet-500/30 mb-6 mx-auto">
                                <span class="text-2xl font-black text-violet-400" aria-hidden="true">3</span>
                            </div>
                            <h3 class="text-xl font-bold text-white mb-3">Track &amp; improve</h3>
                            <p class="text-zinc-400 text-sm leading-relaxed">Log workouts, meals and weigh-ins. Follow your charts, beat your personal bests and unlock achievements along the way.</p>
                        </div>
                    </div>
                </div>
            </section>

            <section id="free" class="py-24 px-6 border-y border-white/5" style="background:rgba(255,255,255,0.02)" aria-labelledby="free-heading">
                <div class="max-w-3xl mx-auto text-center reveal">
                    <span class="text-emerald-400 text-sm font-semibold uppercase tracking-widest">No catch</span>
                    <h2 id="free-heading" class="text-4xl md:text-5xl font-black text-white mt-3 mb-4">Free to use</h2>
                    <p class="text-zinc-400 max-w-xl mx-auto mb-10">Atlas Fit has no paid plans, no trials and no card details. Every feature on this page is included when you sign up.</p>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-left max-w-xl mx-auto mb-10" role="list" aria-label="Included features">
                        @foreach (['Weekly split with a 3-week rotation', 'Quick workout logging', 'Macro targets and food catalogue', 'Weight tracking, goals and charts', 'Achievements for the big lifts', 'Personal API token'] as $feature)
                            <li class="flex items-center gap-3 text-sm text-zinc-300">
                                <svg class="w-4 h-4 text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                {{ $feature }}
                            </li>
                        @endforeach
                    </ul>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="inline-block px-8 py-3 rounded-xl bg-emerald-500 text-black font-bold hover:bg-emerald-400 transition-colors">Create your free account &#8594;</a>
                    @endif
                </div>
            </section>

            <section id="faq" class="py-24 px-6" aria-labelledby="faq-heading">
                <div class="max-w-3xl mx-auto">
                    <div class="text-center mb-16 reveal">
                        <span class="text-emerald-400 text-sm font-semibold uppercase tracking-widest">Got questions?</span>
                        <h2 id="faq-heading" class="text-4xl md:text-5xl font-black text-white mt-3 mb-4">Frequently asked</h2>
                    </div>

                    @php
                        $faqs = [
                            ['q' => 'Is Atlas Fit really free?', 'a' => 'Yes. Atlas Fit is free to use. There are no paid plans, no trials and no credit card required.'],
                            ['q' => 'What does the training plan look like?', 'a' => 'You follow a weekly split with a 3-week rotation of sets and reps. You can choose which session you do on each day and switch off exercises you don&#8217;t want, from the Schedule page.'],
                            ['q' => 'How are my macro targets worked out?', 'a' => 'From the body weight and goal (bulking, maintaining or cutting) on your profile. The nutrition page shows your carb, protein, fat and calorie targets and what you have eaten today.'],
                            ['q' => 'How does Atlas Fit handle my personal data?', 'a' => 'Your data is used only to run the app and is never sold. You can delete your account and its data at any time from your profile settings.'],
                            ['q' => 'Does Atlas Fit work on mobile devices?', 'a' => 'Yes. Atlas Fit works in the browser on phones, tablets and desktops, so you can log a set between sets at the gym.'],
                            ['q' => 'Is there an API?', 'a' => 'Yes. Create a personal API token in Settings and read your upcoming workouts and macro targets from your own tools.'],
                        ];
                    @endphp

                    <div class="space-y-3">
                        @foreach ($faqs as $idx => $faq)
                            <div class="faq-item glass-card rounded-2xl overflow-hidden reveal">
                                <button class="w-full flex items-center justify-between p-6 text-left transition-colors" aria-expanded="false" aria-controls="faq-answer-{{ $idx }}" type="button">
                                    <span class="text-white font-semibold text-sm md:text-base pr-4">{{ $faq['q'] }}</span>
                                    <svg class="faq-icon w-5 h-5 text-zinc-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                                    </svg>
                                </button>
                                <div id="faq-answer-{{ $idx }}" class="faq-answer" role="region">
                                    <p class="px-6 pb-6 text-zinc-400 text-sm leading-relaxed">{!! $faq['a'] !!}</p>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="py-32 px-6" aria-labelledby="cta-heading">
                <div class="max-w-4xl mx-auto text-center reveal">
                    <h2 id="cta-heading" class="text-5xl md:text-7xl font-black text-white mb-6">
                        Ready to become<br>
                        <span class="gradient-text">unstoppable?</span>
                    </h2>
                    <p class="text-zinc-400 text-lg mb-10 max-w-xl mx-auto">Sign up free, follow the plan and log your first workout today.</p>
                    <div class="flex flex-col sm:flex-row items-center justify-center gap-4">
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="w-full sm:w-auto px-10 py-4 text-base font-bold text-black bg-emerald-400 hover:bg-emerald-300 rounded-xl transition-all hover:scale-105 hover:shadow-[0_0_40px_rgba(16,185,129,0.5)]" aria-label="Create your free Atlas Fit account">
                                Create your free account &#8594;
                            </a>
                        @endif
                        @if (Route::has('login'))
                            <a href="{{ route('login') }}" class="w-full sm:w-auto px-10 py-4 text-base font-medium text-zinc-300 border border-white/20 hover:border-white/40 rounded-xl transition-all hover:bg-white/5">
                                Already have an account?
                            </a>
                        @endif
                    </div>
                    <p class="text-zinc-600 text-xs mt-6">Free to use. No credit card required.</p>
                </div>
            </section>

        </main>

        <footer class="border-t border-white/10" style="background:rgba(0,0,0,0.5)" role="contentinfo">
            <div class="max-w-7xl mx-auto px-6 py-16">
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-10 mb-12">
                    <div class="lg:col-span-2">
                        <div class="flex items-center gap-3 mb-4">
                            <div class="flex items-center justify-center w-8 h-8 rounded-xl bg-emerald-500" aria-hidden="true">
                                <x-app-logo-icon class="size-4 fill-current text-white" />
                            </div>
                            <span class="text-base font-bold text-white">Atlas<span class="text-emerald-400">Fit</span></span>
                        </div>
                        <p class="text-zinc-500 text-sm leading-relaxed mb-6 max-w-xs">Your free training, nutrition and weight tracker. Built for real people with real goals.</p>
                        {{-- Social links: replace # with real URLs when social profiles are set up --}}
                        <div class="flex gap-3">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center" style="background:rgba(255,255,255,0.05)" aria-label="Follow Atlas Fit on X (Twitter) — coming soon">
                                <svg class="w-4 h-4 text-zinc-600" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                            </span>
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center" style="background:rgba(255,255,255,0.05)" aria-label="Follow Atlas Fit on Instagram — coming soon">
                                <svg class="w-4 h-4 text-zinc-600" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
                            </span>
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center" style="background:rgba(255,255,255,0.05)" aria-label="Connect with Atlas Fit on LinkedIn — coming soon">
                                <svg class="w-4 h-4 text-zinc-600" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
                            </span>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-white font-semibold text-sm mb-4">Product</h3>
                        <ul class="space-y-3">
                            <li><a href="#features" class="text-zinc-500 hover:text-zinc-300 text-sm transition-colors">Features</a></li>
                            <li><a href="#free" class="text-zinc-500 hover:text-zinc-300 text-sm transition-colors">Free to use</a></li>
                            <li><a href="#how-it-works" class="text-zinc-500 hover:text-zinc-300 text-sm transition-colors">How it works</a></li>
                            <li><a href="{{ route('register') }}" class="text-zinc-500 hover:text-zinc-300 text-sm transition-colors">Sign up free</a></li>
                            <li><a href="{{ route('login') }}" class="text-zinc-500 hover:text-zinc-300 text-sm transition-colors">Log in</a></li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-white font-semibold text-sm mb-4">Company</h3>
                        {{-- These links will be replaced with real routes as pages are built --}}
                        <ul class="space-y-3">
                            <li><span class="text-zinc-600 text-sm cursor-default">About us</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">Blog</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">Careers</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">Press</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">Contact</span></li>
                        </ul>
                    </div>

                    <div>
                        <h3 class="text-white font-semibold text-sm mb-4">Legal</h3>
                        {{-- These links will be replaced with real routes as legal pages are built --}}
                        <ul class="space-y-3">
                            <li><span class="text-zinc-600 text-sm cursor-default">Privacy Policy</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">Terms of Service</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">Cookie Policy</span></li>
                            <li><span class="text-zinc-600 text-sm cursor-default">GDPR</span></li>
                            <li><button id="cookie-settings-btn" class="text-zinc-500 hover:text-zinc-300 text-sm transition-colors text-left" type="button">Cookie Settings</button></li>
                        </ul>
                    </div>
                </div>

                <div class="border-t border-white/10 pt-8 flex flex-col md:flex-row items-center justify-between gap-4">
                    <p class="text-zinc-600 text-xs">&copy; {{ date('Y') }} {{ config('app.name', 'Atlas Fit') }}. All rights reserved.</p>
                    <p class="text-zinc-700 text-xs text-center md:text-right max-w-md">Atlas Fit is a health and fitness tracking platform &#8212; not a medical device. Always consult a healthcare professional before starting any new exercise or nutrition programme.</p>
                </div>
            </div>
        </footer>

        <div id="cookie-banner" class="fixed bottom-0 left-0 right-0 z-50 p-4 md:p-6" role="dialog" aria-modal="false" aria-label="Cookie consent" aria-describedby="cookie-description">
            <div class="max-w-4xl mx-auto rounded-2xl p-6 md:p-8 shadow-2xl" style="background:#111;border:1px solid rgba(255,255,255,0.1)">
                <div class="flex flex-col md:flex-row items-start md:items-center gap-6">
                    <div class="flex-1">
                        <div class="flex items-center gap-2 mb-2">
                            <svg class="w-5 h-5 text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            <h3 class="text-white font-bold text-sm">We value your privacy</h3>
                        </div>
                        <p id="cookie-description" class="text-zinc-400 text-xs leading-relaxed">
                            We use cookies to enhance your experience, analyse site traffic and personalise content. By clicking &#8220;Accept All&#8221;, you consent to our use of cookies as described in our
                            <a href="#" class="text-emerald-400 hover:text-emerald-300 underline underline-offset-2" aria-label="View Cookie Policy (page coming soon)">Cookie Policy</a>.
                            You may manage your preferences or withdraw consent at any time.
                        </p>
                    </div>
                    <div class="flex flex-col sm:flex-row gap-3 shrink-0 w-full md:w-auto">
                        <button id="cookie-reject-btn" class="px-5 py-2.5 text-sm text-zinc-400 rounded-lg transition-colors whitespace-nowrap" style="border:1px solid rgba(255,255,255,0.15)" aria-label="Reject all non-essential cookies" type="button">Reject All</button>
                        <button id="cookie-preferences-btn" class="px-5 py-2.5 text-sm text-white rounded-lg transition-colors whitespace-nowrap" style="border:1px solid rgba(255,255,255,0.25)" aria-label="Manage cookie preferences" type="button">Manage Preferences</button>
                        <button id="cookie-accept-btn" class="px-5 py-2.5 text-sm font-semibold text-black bg-emerald-400 hover:bg-emerald-300 rounded-lg transition-colors whitespace-nowrap" aria-label="Accept all cookies" type="button">Accept All</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var navbar = document.getElementById('navbar');
                window.addEventListener('scroll', function () {
                    navbar.classList.toggle('scrolled', window.scrollY > 60);
                }, { passive: true });

                var mobileMenuBtn = document.getElementById('mobile-menu-btn');
                var mobileMenu    = document.getElementById('mobile-menu');
                if (mobileMenuBtn && mobileMenu) {
                    mobileMenuBtn.addEventListener('click', function () {
                        var open = mobileMenu.classList.toggle('open');
                        mobileMenuBtn.setAttribute('aria-expanded', String(open));
                    });
                    mobileMenu.querySelectorAll('a').forEach(function (a) {
                        a.addEventListener('click', function () {
                            mobileMenu.classList.remove('open');
                            mobileMenuBtn.setAttribute('aria-expanded', 'false');
                        });
                    });
                }

                document.querySelectorAll('a[href^="#"]').forEach(function (a) {
                    a.addEventListener('click', function (e) {
                        var id = this.getAttribute('href');
                        if (!id || id === '#') { e.preventDefault(); return; }
                        var el = document.querySelector(id);
                        if (el) { e.preventDefault(); el.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
                    });
                });

                var revealEls = document.querySelectorAll('.reveal');
                if ('IntersectionObserver' in window) {
                    var obs = new IntersectionObserver(function (entries) {
                        entries.forEach(function (e) { if (e.isIntersecting) e.target.classList.add('visible'); });
                    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
                    revealEls.forEach(function (el) { obs.observe(el); });
                } else {
                    revealEls.forEach(function (el) { el.classList.add('visible'); });
                }

                document.querySelectorAll('.faq-item button').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        var item   = this.closest('.faq-item');
                        var wasOpen = item.classList.contains('open');
                        document.querySelectorAll('.faq-item').forEach(function (it) {
                            it.classList.remove('open');
                            it.querySelector('.faq-answer').classList.remove('open');
                            it.querySelector('button').setAttribute('aria-expanded', 'false');
                        });
                        if (!wasOpen) {
                            item.classList.add('open');
                            item.querySelector('.faq-answer').classList.add('open');
                            this.setAttribute('aria-expanded', 'true');
                        }
                    });
                });

                var banner   = document.getElementById('cookie-banner');
                var consent  = null;
                try { consent = localStorage.getItem('atlas_cookie_consent'); } catch (e) {}
                if (consent) banner.classList.add('hidden');

                function dismiss(val) {
                    try { localStorage.setItem('atlas_cookie_consent', val); } catch (e) {}
                    banner.style.transform = 'translateY(100%)';
                    banner.style.opacity   = '0';
                    setTimeout(function () { banner.classList.add('hidden'); }, 500);
                }

                var a = document.getElementById('cookie-accept-btn');
                var r = document.getElementById('cookie-reject-btn');
                var p = document.getElementById('cookie-preferences-btn');
                var s = document.getElementById('cookie-settings-btn');
                if (a) a.addEventListener('click', function () { dismiss('accepted'); });
                if (r) r.addEventListener('click', function () { dismiss('rejected'); });
                if (p) p.addEventListener('click', function () { dismiss('preferences'); });
                if (s) s.addEventListener('click', function () {
                    try { localStorage.removeItem('atlas_cookie_consent'); } catch (e) {}
                    banner.style.transform = '';
                    banner.style.opacity   = '';
                    banner.classList.remove('hidden');
                });
            });
        </script>

    </body>
</html>
