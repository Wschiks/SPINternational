<div class="fixed left-3 top-3 z-50 sm:left-5 sm:top-5"
     x-data="siteMenu"
     @auth data-history-url="{{ route('game.history') }}" @endauth
     @keydown.escape.window="menuOpen && closeMenu()"
     @toggle-site-menu.window="toggleMenu($event.detail)"
     @game-state-updated.window="updateGameState($event.detail)">
    <button type="button"
            x-ref="menuButton"
            @click="toggleMenu()"
            :aria-expanded="menuOpen.toString()"
            :aria-label="menuOpen ? @js(__('Menu sluiten')) : @js(__('Menu openen'))"
            aria-controls="site-menu-panel"
            class="arcade-btn relative z-50 flex h-11 items-center gap-3 border border-cyan-300/70 bg-[#17142f] px-3 text-cyan-100 shadow-[0_0_18px_rgba(34,211,238,0.25)] focus:outline-none focus:ring-2 focus:ring-fuchsia-400 sm:px-4">
        <span class="flex w-5 flex-col gap-1" aria-hidden="true">
            <span class="h-0.5 w-5 rounded bg-cyan-200 transition-transform" :class="menuOpen ? 'translate-y-1.5 rotate-45' : ''"></span>
            <span class="h-0.5 w-5 rounded bg-cyan-200 transition-opacity" :class="menuOpen ? 'opacity-0' : ''"></span>
            <span class="h-0.5 w-5 rounded bg-cyan-200 transition-transform" :class="menuOpen ? '-translate-y-1.5 -rotate-45' : ''"></span>
        </span>
        <span class="hidden text-xs font-black tracking-[0.2em] sm:inline">MENU</span>
    </button>

    <div x-show="menuOpen" x-cloak x-transition.opacity
         class="fixed inset-0 z-40 bg-[#050511]/80 backdrop-blur-sm"
         @click="closeMenu()"></div>

    <nav id="site-menu-panel" aria-label="{{ __('Spelmenu') }}"
         x-ref="menuPanel" tabindex="-1"
         x-show="menuOpen" x-cloak
         x-transition:enter="transition duration-200 ease-out"
         x-transition:enter-start="-translate-x-3 opacity-0"
         x-transition:enter-end="translate-x-0 opacity-100"
         x-transition:leave="transition duration-150 ease-in"
         x-transition:leave-start="translate-x-0 opacity-100"
         x-transition:leave-end="-translate-x-3 opacity-0"
         class="absolute left-0 top-14 z-50 flex max-h-[calc(100vh-5rem)] w-[min(23rem,calc(100vw-1.5rem))] flex-col overflow-hidden rounded-2xl border border-indigo-400/70 bg-[#14142d] text-white shadow-[0_20px_60px_rgba(0,0,0,0.7),0_0_26px_rgba(99,102,241,0.35)] focus:outline-none">
        <div class="flex items-center gap-3 border-b border-white/10 px-5 py-4">
            <button type="button" x-show="activePanel !== 'main'" @click="showPanel('main')"
                    class="rounded-lg border border-white/10 px-2.5 py-2 text-xs font-black text-cyan-200 transition hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300"
                    aria-label="{{ __('Terug naar menu') }}">&larr;</button>
            <img x-show="activePanel === 'main'" src="{{ asset('images/game/logo.png') }}" alt="" class="h-11 w-14 object-contain">
            <div class="min-w-0">
                <p x-ref="panelHeading" tabindex="-1" class="truncate text-xs font-black tracking-wider text-white focus:outline-none"
                   x-text="activePanel === 'main' ? 'SPINternational' : { rules: @js(__('Spelregels')), tutorial: 'Tutorial', history: @js(__('Scorehistorie')), settings: @js(__('Instellingen')) }[activePanel]"></p>
                <p class="text-[10px] uppercase tracking-[0.2em] text-cyan-300" x-text="activePanel === 'main' ? @js(__('Spelmenu')) : 'Menu'"></p>
            </div>
            <button type="button" @click="closeMenu()" class="ml-auto rounded-lg p-2 text-slate-300 hover:bg-white/10 hover:text-white focus:outline-none focus:ring-2 focus:ring-cyan-300" aria-label="{{ __('Menu sluiten') }}">X</button>
        </div>

        <div class="min-h-0 overflow-y-auto p-3">
            <div x-show="activePanel === 'main'" class="flex flex-col gap-2">
                <button type="button" @click="showPanel('rules')" class="flex w-full items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-left transition hover:border-cyan-300/40 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-cyan-400/15 text-sm font-black text-cyan-200" aria-hidden="true">?</span>
                    <span><span class="block text-sm font-black">{{ __('Spelregels') }}</span><span class="block text-xs text-slate-400">{{ __('Zo speel en win je') }}</span></span>
                    <span class="ml-auto text-cyan-300" aria-hidden="true">&rarr;</span>
                </button>
                <button type="button" @click="showPanel('tutorial')" class="flex w-full items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-left transition hover:border-fuchsia-300/40 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-fuchsia-300">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-fuchsia-400/15 text-[10px] font-black text-fuchsia-200" aria-hidden="true">1-5</span>
                    <span><span class="block text-sm font-black">Tutorial</span><span class="block text-xs text-slate-400">{{ __('Rondleiding met tooltips') }}</span></span>
                    <span class="ml-auto text-fuchsia-300" aria-hidden="true">&rarr;</span>
                </button>
                <button type="button" @click="showPanel('history')" class="flex w-full items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-left transition hover:border-amber-300/40 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-amber-300">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-amber-400/15 text-sm font-black text-amber-200" aria-hidden="true">+/-</span>
                    <span><span class="block text-sm font-black">{{ __('Scorehistorie') }}</span><span class="block text-xs text-slate-400">{{ __('Bekijk je laatste mutaties') }}</span></span>
                    <span class="ml-auto text-amber-300" aria-hidden="true">&rarr;</span>
                </button>
                <button type="button" @click="showPanel('settings')" class="flex w-full items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-left transition hover:border-emerald-300/40 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-emerald-300">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-400/15 text-sm font-black text-emerald-200" aria-hidden="true">UI</span>
                    <span><span class="block text-sm font-black">{{ __('Instellingen') }}</span><span class="block text-xs text-slate-400">{{ __('Pas de spelweergave aan') }}</span></span>
                    <span class="ml-auto text-emerald-300" aria-hidden="true">&rarr;</span>
                </button>
                <button type="button" @click="$dispatch('save-game-progress')" :disabled="!sessionId" class="flex w-full items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-4 py-3 text-left transition hover:border-cyan-300/40 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300 disabled:cursor-not-allowed disabled:opacity-40">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-cyan-400/15 text-[10px] font-black text-cyan-200" aria-hidden="true">SAVE</span>
                    <span><span class="block text-sm font-black">{{ __('VOORTGANG OPSLAAN') }}</span><span class="block text-xs text-slate-400">{{ __('Bewaar dit spel lokaal') }}</span></span>
                </button>
            </div>

            <section x-show="activePanel === 'rules'" class="flex flex-col gap-3 px-1 py-2 text-sm leading-relaxed text-slate-200">
                <div class="rounded-xl bg-white/5 p-3"><strong class="text-cyan-200">1. Spin</strong><span class="mt-1 block text-xs text-slate-300">{{ __('Een normale ronde heeft twee betaalde spins van 10 punten; de derde start een nieuwe ronde. Bij twee gelijke krijg je drie gratis spins: het paar blijft staan en alleen de andere rol draait. De bonus stopt bij drie gelijke.') }}</span></div>
                <div class="rounded-xl bg-white/5 p-3"><strong class="text-fuchsia-200">2. Hold</strong><span class="mt-1 block text-xs text-slate-300">{{ __('Elke HOLD opent een vraag van de gekozen rol. Je hoeft geen drie gelijke symbolen te hebben.') }}</span></div>
                <div class="rounded-xl bg-white/5 p-3"><strong class="text-amber-200">{{ __('3. Verdien punten') }}</strong><span class="mt-1 block text-xs text-slate-300">{{ __('Een goed antwoord levert :level1, :level2 of :level3 punten op volgens je level; twee gelijke symbolen geven :pair en drie gelijke :triple punten. SKIP en REJECT kosten punten.', ['level1' => config('spin.question_points.single_level_1'), 'level2' => config('spin.question_points.single_level_2'), 'level3' => config('spin.question_points.single_level_3'), 'pair' => config('spin.question_points.pair'), 'triple' => config('spin.question_points.triple')]) }}</span></div>
                <div class="rounded-xl bg-white/5 p-3"><strong class="text-emerald-200">4. Win</strong><span class="mt-1 block text-xs text-slate-300">{{ __('Vul het badgeboard, activeer thema\'s en voltooi alle thema-opdrachten.') }}</span></div>
            </section>

            <section x-show="activePanel === 'tutorial'" class="flex flex-col gap-4 px-1 py-2">
                <div class="rounded-xl border border-fuchsia-300/20 bg-fuchsia-400/10 p-4">
                    <p class="text-sm font-black text-fuchsia-100">{{ __('Interactieve rondleiding') }}</p>
                    <p class="mt-2 text-xs leading-relaxed text-slate-300">{{ __('Vijf korte tooltips wijzen MENU, score, rollen, HOLD en SPIN op het speelveld aan.') }}</p>
                </div>
                @if (request()->routeIs('game.play', 'dashboard'))
                    <button type="button" @click="startTutorial()" :disabled="!sessionId" class="arcade-btn rounded-xl border-fuchsia-300 bg-fuchsia-600 px-4 py-3 text-sm font-black text-white disabled:cursor-not-allowed disabled:opacity-40 focus:outline-none focus:ring-2 focus:ring-fuchsia-300">Start tutorial</button>
                    <p x-show="!sessionId" class="text-xs leading-relaxed text-amber-200">{{ __('Start eerst een spel; daarna kan de tutorial de speelknoppen aanwijzen.') }}</p>
                @else
                    @auth
                        <a href="{{ route('game.play') }}" class="arcade-btn rounded-xl border-fuchsia-300 bg-fuchsia-600 px-4 py-3 text-center text-sm font-black text-white focus:outline-none focus:ring-2 focus:ring-fuchsia-300">{{ __('Ga naar het spel') }}</a>
                    @else
                        <a href="{{ route('login') }}" class="arcade-btn rounded-xl border-fuchsia-300 bg-fuchsia-600 px-4 py-3 text-center text-sm font-black text-white focus:outline-none focus:ring-2 focus:ring-fuchsia-300">{{ __('Log in om te spelen') }}</a>
                    @endauth
                @endif
            </section>

            <section x-show="activePanel === 'history'" class="flex flex-col gap-3 px-1 py-2">
                <div x-show="sessionId" class="flex items-center justify-between rounded-xl border border-amber-300/20 bg-amber-400/10 p-4">
                    <span class="text-xs font-bold uppercase tracking-wider text-amber-100">{{ __('Huidige score') }}</span>
                    <strong class="text-xl text-white" x-text="currentScore"></strong>
                </div>
                @auth
                    <div class="grid grid-cols-2 gap-1 rounded-xl border border-white/10 bg-white/5 p-1" role="group" aria-label="{{ __('Periode') }}">
                        @foreach (['today' => __('Vandaag'), 'all' => __('Alles')] as $historyFilter => $historyFilterLabel)
                            <button type="button" @click="historyFilter = '{{ $historyFilter }}'" :aria-pressed="(historyFilter === '{{ $historyFilter }}').toString()"
                                    class="rounded-lg px-3 py-2 text-xs font-black transition focus:outline-none focus:ring-2 focus:ring-amber-300"
                                    :class="historyFilter === '{{ $historyFilter }}' ? 'bg-amber-400 text-slate-950' : 'text-slate-300 hover:bg-white/10'">{{ $historyFilterLabel }}</button>
                        @endforeach
                    </div>
                    <p x-show="historyLoading && historyEvents.length === 0" class="rounded-xl bg-white/5 p-4 text-xs text-slate-300">{{ __('Laden…') }}</p>
                    <p x-show="!historyLoading && historyGroups.length === 0" class="rounded-xl bg-white/5 p-4 text-xs text-slate-300">{{ __('Er zijn nog geen scoremutaties.') }}</p>
                    <template x-for="group in historyGroups" :key="group.key">
                        <div class="flex flex-col gap-2">
                            <h3 class="px-1 pt-1 text-[10px] font-black uppercase tracking-[0.2em] text-amber-200" x-text="group.label"></h3>
                            <ol class="flex flex-col gap-2">
                                <template x-for="event in group.events" :key="event.id">
                                    <li class="grid grid-cols-[1fr_auto] items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-3 py-2.5">
                                        <span class="min-w-0"><span class="block truncate text-xs font-bold text-white" x-text="historyLabel(event.event_type)"></span><time class="block text-[10px] text-slate-400" x-text="formatEventTime(event.timestamp)"></time></span>
                                        <span class="text-right"><strong class="block text-sm" :class="event.points_delta >= 0 ? 'text-emerald-300' : 'text-orange-300'" x-text="`${event.points_delta > 0 ? '+' : ''}${event.points_delta}`"></strong><span class="block text-[10px] text-slate-400" x-text="event.cumulative_score + ' ' + @js(__('totaal'))"></span></span>
                                    </li>
                                </template>
                            </ol>
                        </div>
                    </template>
                @else
                    <p class="rounded-xl bg-white/5 p-4 text-xs leading-relaxed text-slate-300">{{ __('Log in om je scorehistorie te zien.') }}</p>
                @endauth
            </section>

            <section x-show="activePanel === 'settings'" class="flex flex-col gap-2 px-1 py-2">
                <template x-for="setting in [
                    { key: 'soundEnabled', label: @js(__('Geluid')), help: @js(__('Gokkastgeluiden, en een foutgeluid bij een fout antwoord')) },
                    { key: 'animationsEnabled', label: @js(__('Animaties')), help: @js(__('Confetti en bewegende effecten')) },
                    { key: 'buttonHintsEnabled', label: @js(__('Knophints')), help: @js(__('Korte uitleg bij aanwijzen of focussen')) },
                    { key: 'highContrastEnabled', label: @js(__('Hoog contrast')), help: @js(__('Extra duidelijke randen en focus')) },
                    { key: 'autoTutorialEnabled', label: @js(__('Tutorial bij eerste spel')), help: @js(__('Start de rondleiding automatisch')) },
                ]" :key="setting.key">
                    <button type="button" role="switch" :aria-checked="$data[setting.key].toString()" @click="toggleSetting(setting.key)" class="flex w-full items-center justify-between gap-4 rounded-xl border border-white/10 bg-white/5 p-3 text-left hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-emerald-300">
                        <span><span class="block text-sm font-bold text-white" x-text="setting.label"></span><span class="mt-0.5 block text-xs text-slate-400" x-text="setting.help"></span></span>
                        <span class="relative h-6 w-11 shrink-0 rounded-full transition" :class="$data[setting.key] ? 'bg-emerald-500' : 'bg-slate-600'" aria-hidden="true"><span class="absolute top-1 h-4 w-4 rounded-full bg-white transition-transform" :class="$data[setting.key] ? 'translate-x-6' : 'translate-x-1'"></span></span>
                    </button>
                </template>

                <div class="flex items-center justify-between gap-4 rounded-xl border border-white/10 bg-white/5 p-3">
                    <span><span class="block text-sm font-bold text-white">{{ __('Taal') }}</span><span class="mt-0.5 block text-xs text-slate-400">{{ __('Nederlands of Engels') }}</span></span>
                    <form method="POST" @submit="$dispatch('save-game-progress')" class="flex shrink-0 overflow-hidden rounded-lg border border-white/15">
                        @csrf
                        @foreach (['nl' => 'NL', 'en' => 'EN'] as $locale => $localeLabel)
                            <button type="submit" formaction="{{ route('language.switch', $locale) }}" aria-pressed="{{ app()->getLocale() === $locale ? 'true' : 'false' }}"
                                    class="px-3 py-1.5 text-xs font-black transition focus:outline-none focus:ring-2 focus:ring-emerald-300 {{ app()->getLocale() === $locale ? 'bg-emerald-500 text-white' : 'text-slate-300 hover:bg-white/10' }}">{{ $localeLabel }}</button>
                        @endforeach
                    </form>
                </div>

                <div x-show="sessionId" class="flex flex-wrap gap-2 pt-2">
                    <button type="button" @click="$dispatch('preview-game-sound', 'correct')" :disabled="!soundEnabled"
                            class="rounded-lg border border-cyan-300/30 px-3 py-2 text-xs font-bold text-cyan-200 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300 disabled:cursor-not-allowed disabled:opacity-40">{{ __('Test goed antwoord') }}</button>
                    <button type="button" @click="$dispatch('preview-game-sound', 'wrong')" :disabled="!soundEnabled"
                            class="rounded-lg border border-fuchsia-300/30 px-3 py-2 text-xs font-bold text-fuchsia-200 hover:bg-white/10 focus:outline-none focus:ring-2 focus:ring-fuchsia-300 disabled:cursor-not-allowed disabled:opacity-40">{{ __('Test fout antwoord') }}</button>
                </div>
            </section>
        </div>

        <div x-show="activePanel === 'main'" class="flex flex-col gap-1 border-t border-white/10 p-3">
            <a href="{{ route('home') }}" @click="closeMenu(false)" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-300 transition hover:bg-white/10 hover:text-cyan-200 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Startpagina') }}</a>
            @auth
                <a href="{{ route('game.play') }}" @click="closeMenu(false)" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-300 transition hover:bg-white/10 hover:text-cyan-200 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Speel het spel') }}</a>
                <a href="{{ route('profile.edit') }}" @click="closeMenu(false)" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-300 transition hover:bg-white/10 hover:text-cyan-200 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Mijn profiel') }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full rounded-lg px-3 py-2 text-left text-xs font-semibold text-orange-200 transition hover:bg-orange-400/10 focus:outline-none focus:ring-2 focus:ring-orange-300">{{ __('Uitloggen') }}</button>
                </form>
            @else
                <a href="{{ route('login') }}" @click="closeMenu(false)" class="rounded-lg bg-fuchsia-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-fuchsia-500 focus:outline-none focus:ring-2 focus:ring-fuchsia-300">{{ __('Inloggen') }}</a>
                <a href="{{ route('register') }}" @click="closeMenu(false)" class="rounded-lg px-3 py-2 text-xs font-semibold text-slate-300 transition hover:bg-white/10 hover:text-cyan-200 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Account aanmaken') }}</a>
            @endauth
        </div>
        <div class="hidden">
            <a href="{{ route('home') }}" @click="menuOpen = false"
               class="rounded-lg px-4 py-3 text-sm font-semibold text-slate-100 transition hover:bg-white/10 hover:text-cyan-200 focus:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Startpagina') }}</a>
            @auth
                <a href="{{ route('game.play') }}" @click="menuOpen = false"
                   class="rounded-lg bg-fuchsia-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-fuchsia-500 focus:outline-none focus:ring-2 focus:ring-fuchsia-300">{{ __('Speel het spel') }} <span aria-hidden="true">↗</span></a>
                <a href="{{ route('profile.edit') }}" @click="menuOpen = false"
                   class="rounded-lg px-4 py-3 text-sm font-semibold text-slate-100 transition hover:bg-white/10 hover:text-cyan-200 focus:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Mijn profiel') }}</a>
            @else
                <a href="{{ route('login') }}" @click="menuOpen = false"
                   class="rounded-lg bg-fuchsia-600 px-4 py-3 text-sm font-bold text-white transition hover:bg-fuchsia-500 focus:outline-none focus:ring-2 focus:ring-fuchsia-300">{{ __('Inloggen') }} <span aria-hidden="true">↗</span></a>
                <a href="{{ route('register') }}" @click="menuOpen = false"
                   class="rounded-lg px-4 py-3 text-sm font-semibold text-slate-100 transition hover:bg-white/10 hover:text-cyan-200 focus:bg-white/10 focus:outline-none focus:ring-2 focus:ring-cyan-300">{{ __('Account aanmaken') }}</a>
            @endauth
            @env('local')
                <button type="button"
                        x-data="{ on: localStorage.getItem('devShowAnswers') === '1' }"
                        @click="on = !on; localStorage.setItem('devShowAnswers', on ? '1' : '0'); $dispatch('dev-show-answers', on)"
                        class="rounded-lg border border-dashed border-yellow-400/60 px-4 py-3 text-left text-sm font-semibold text-yellow-200 transition hover:bg-yellow-400/10">
                    ⭐ DEV <span x-text="on ? 'AAN' : 'UIT'" :class="on ? 'text-green-300' : 'text-red-400'"></span>
                </button>
            @endenv
        </div>

    </nav>
</div>
