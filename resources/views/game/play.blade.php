<x-bare-layout>
    @php
        $assetPaths = [
            'sounds' => [
                'wrong' => asset('audio/game/windows-xp-error.mp3'),
            ],
            'badgeboard' => asset('images/game/badgeboard'),
            'checkboxes' => asset('images/game/checkboxes'),
            'themes' => [
                1 => asset('images/game/themes/duurzaamheid.png'),
                2 => asset('images/game/themes/ict.png'),
                3 => asset('images/game/themes/inclusie.png'),
                4 => asset('images/game/themes/wereldburger.png'),
            ],
            'led' => [
                'red' => asset('images/game/led/klaver.png'),
                'blue' => asset('images/game/led/duim.png'),
                'pink' => asset('images/game/led/regenboog.png'),
                'yellow' => asset('images/game/led/vuur.png'),
                'green' => asset('images/game/led/feest.png'),
            ],
        ];
    @endphp

    <x-site-menu />
    <div class="game-page"
         x-data='gameApp(@json($categories), @json($themes), @json($ledKrans), @json($assetPaths), { spinCost: @json($spinCost) })'
         @start-game-tutorial.window="startTutorial()"
         @save-game-progress.window="saveProgress(true)"
         @game-settings-changed.window="setUserMotionPreference($event.detail.animationsEnabled); setSoundEnabled($event.detail.soundEnabled)"
         @preview-game-sound.window="previewSound($event.detail)"
         @keydown.escape.window="tutorialActive && finishTutorial()"
         @dev-show-answers.window="devShowAnswers = $event.detail">
        <div class="game-confetti-layer" aria-hidden="true">
            <template x-for="id in [flashId]" :key="id">
                <div class="game-flash" x-show="celebration !== null"></div>
            </template>
            <template x-for="piece in confetti" :key="piece.id">
        <span class="game-confetti-piece"
              :class="{ 'is-cannon': piece.cannon }"
              :style="piece.style"
              x-text="piece.emoji"></span>
            </template>
        </div>

        <!-- The machine: one picture of 1006 x 1656 from the design (TOTAAL SPIN-1START). Everything on it is placed
             in the design's own pixels with style="--x;--y;--w;--h" (see .st in app.css), so it scales as one piece. -->
        <div class="game-cabinet game-stage text-white spin-font"
             :class="{ 'game-spinning': spinning, 'game-celebrating': celebration !== null }">
            <img src="{{ asset('images/game/stage/base.png') }}" class="game-stage-base" alt="" draggable="false">

            <div class="game-confetti-layer" aria-hidden="true">
                <template x-for="id in [flashId]" :key="id">
                    <div class="game-flash" x-show="celebration !== null"></div>
                </template>
                <template x-for="piece in confetti" :key="piece.id">
            <span class="game-confetti-piece"
                  :class="{ 'is-cannon': piece.cannon }"
                  :style="piece.style"
                  x-text="piece.emoji"></span>
                </template>
            </div>

            <template x-if="started">
                <div>
                    <!-- BLOK 6: KROON (the logo is part of the base picture) -->
                    @foreach ([[1, 62, 67, 171, 152, 100, 227], [3, 793, 69, 168, 150, 837, 229], [2, 35, 247, 210, 208, 96, 437], [4, 801, 276, 160, 161, 838, 437]] as [$theme, $x, $y, $w, $h, $checkX, $checkY])
                        <img :src="themeIconUrl({{ $theme }})" class="st" style="--x:{{ $x }};--y:{{ $y }};--w:{{ $w }};--h:{{ $h }}" :class="themeImgClasses({{ $theme }})" alt="">
                        @foreach ([1, 2, 3] as $check)
                            <img :src="checkboxUrl({{ $theme }}, {{ $check }})" class="st" style="--x:{{ $checkX + ($check - 1) * 31 }};--y:{{ $checkY }};--w:24;--h:23" alt="">
                        @endforeach
                    @endforeach

                    <!-- BLOK 5: BADGEBOARD -->
                    <div class="st badge-grid" style="--x:258;--y:404;--w:486;--h:334">
                        <template x-for="row in [1,2,3,4]" :key="'row'+row">
                            <template x-for="col in [1,2,3,4,5]" :key="'cell'+row+'-'+col">
                                <div class="badge-cell">
                                    <template x-if="col === 3">
                                        <img :src="badgeMiddleUrl(row)" :class="themeSpinRow === row ? 'pulse-glow' : ''" alt="">
                                    </template>
                                    <template x-if="col !== 3">
                                        <img :src="categoryIconUrl(categoryAt(row,col))" :class="badgeOn(row,col) ? 'badge-on' : 'badge-off'" alt="">
                                    </template>
                                </div>
                            </template>
                        </template>
                    </div>

                    <!-- BLOK 4: SCORE -->
                    <div data-tutorial-target="score" class="st score-display" style="--x:419;--y:782;--w:170;--h:69" role="status" aria-live="polite" aria-atomic="true">
                        <div class="game-point-bursts" aria-hidden="true">
                            <template x-for="burst in pointBursts" :key="burst.id">
                                <span class="game-point-burst" :class="burst.delta > 0 ? 'text-green-300' : 'text-orange-300'"
                                      x-text="(burst.delta > 0 ? '+' : '') + burst.delta"></span>
                            </template>
                        </div>
                        <span class="sr-only" x-text="@js(__('Jouw punten:')) + ' ' + score"></span>
                        <template x-for="(d, di) in scoreDigits" :key="'sd'+di">
                            <div class="digit-7seg" aria-hidden="true">
                                <template x-for="seg in SEG_LIST" :key="seg">
                                    <div class="seg" :class="'seg-'+seg+' '+(segOn(d,seg)?'':'off')"></div>
                                </template>
                            </div>
                        </template>
                    </div>

                    <!-- BLOK 3: LED KRANS + MESSAGEBOARD. Tile indexes run clockwise: top 0-8, right 9, bottom 10-18 (shown right->left), left 19. -->
                    <div class="st led-grid" style="--x:175;--y:875;--w:650;--h:196" :class="ledActive ? 'led-chasing' : ''">
                        <template x-for="i in [0,1,2,3,4,5,6,7,8]" :key="'ledtop'+i">
                            <div class="led-tile" :class="ledTileClass(i)" :style="ledTileStyle(i)">
                                <img :src="ledIconUrl(i)" class="led-tile-icon" alt="">
                            </div>
                        </template>

                        <div class="led-tile" :class="ledTileClass(19)" :style="ledTileStyle(19)">
                            <img :src="ledIconUrl(19)" class="led-tile-icon" alt="">
                        </div>
                        <div class="led-message" :class="boardMessage.length > 16 ? 'led-message--long' : ''">
                            <span x-text="boardMessage"></span>
                        </div>
                        <div class="led-tile" :class="ledTileClass(9)" :style="ledTileStyle(9)">
                            <img :src="ledIconUrl(9)" class="led-tile-icon" alt="">
                        </div>

                        <template x-for="i in [18,17,16,15,14,13,12,11,10]" :key="'ledbot'+i">
                            <div class="led-tile" :class="ledTileClass(i)" :style="ledTileStyle(i)">
                                <img :src="ledIconUrl(i)" class="led-tile-icon" alt="">
                            </div>
                        </template>
                    </div>

                    <!-- BLOK 2: REELS, under the design's frame -->
                    <template x-for="(reel, i) in reels" :key="'reelbox'+i">
                        <div class="st reel-window"
                             :style="'--x:' + [225, 421, 616][i] + ';--y:1138;--w:170;--h:286'"
                             :class="{ 'is-spinning': reel.spinning, 'is-held': reel.held || (!spinning && bonusHeldReels.includes(i + 1)), 'reel-match': !spinning && hasReelResult && matchType !== 'none' && reels.filter(other => other.items[1] === reel.items[1]).length > 1 }">
                            <div class="reel-strip" :style="reelStripStyle(reel)">
                                <template x-for="(itemId, idx) in reel.items" :key="'item'+idx">
                                    <div class="reel-item">
                                        <img :src="categoryIconUrl(itemId)" alt="">
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>
                    <img data-tutorial-target="reels" src="{{ asset('images/game/stage/reel-outline.png') }}" class="st pointer-events-none" style="--x:186;--y:1108;--w:634;--h:344" alt="">

                    <!-- Level and what a right answer pays -->
                    @foreach ([[3, 96, 1151, 69, 91], [2, 40, 1231, 66, 96], [1, 112, 1284, 50, 98]] as [$n, $x, $y, $w, $h])
                        <img src="{{ asset('images/game/stage/level-'.$n.'.png') }}" class="st stage-light" style="--x:{{ $x }};--y:{{ $y }};--w:{{ $w }};--h:{{ $h }}" :class="level === {{ $n }} ? 'is-lit' : 'is-dim'" alt="">
                    @endforeach
                    @foreach ([[50, 834, 1130, 93, 51], [40, 852, 1185, 100, 49], [30, 861, 1240, 94, 49], [20, 851, 1295, 95, 50], [10, 839, 1350, 79, 50]] as [$points, $x, $y, $w, $h])
                        <img src="{{ asset('images/game/stage/points-'.$points.'.png') }}" class="st stage-light" style="--x:{{ $x }};--y:{{ $y }};--w:{{ $w }};--h:{{ $h }}" :class="pointsLightClass({{ $points }})" alt="">
                    @endforeach

                    <!-- Buttons -->
                    <x-game-button image="level" label="{{ __('Level kiezen') }}" :x="72" :y="1409" :w="114" :h="90" x-on:click="cycleLevel()" x-bind:disabled="!canChangeLevel()" />
                    <x-game-button image="stop" label="Stop" :x="821" :y="1409" :w="114" :h="90" x-on:click="pressStop()" x-bind:disabled="!stopEnabled()" />
                    <x-game-button image="reject" label="Reject" :x="365" :y="1454" :w="99" :h="63" x-on:click="reject()" x-bind:disabled="!hasQuestion || isThemeQuestion || !!feedback || submitting || questionActionPending" />
                    <x-game-button image="skip" label="Skip" :x="542" :y="1462" :w="98" :h="54" x-on:click="skip()" x-bind:disabled="!hasQuestion || isThemeQuestion || !!feedback || submitting || questionActionPending" />
                    <x-game-button data-tutorial-target="menu" image="menu" label="Menu" cap :x="39" :y="1518" :w="147" :h="109" x-on:click="$dispatch('toggle-site-menu', { sessionId, score, scoreHistory })" />
                    @foreach ([255, 435, 615] as $reelIndex => $x)
                        <x-game-button data-tutorial-target="hold" image="hold" label="Hold {{ $reelIndex + 1 }}" cap :x="$x" :y="1525" :w="144" :h="97"
                                       x-on:click="toggleHold({{ $reelIndex }})"
                                       x-bind:class="reels[{{ $reelIndex }}].held ? 'is-held' : ''"
                                       x-bind:disabled="reels[{{ $reelIndex }}].held ? !canUnhold({{ $reelIndex }}) : !canHold({{ $reelIndex }})" />
                    @endforeach
                    <x-game-button data-tutorial-target="spin" image="spin" label="Spin" cap :x="782" :y="1499" :w="190" :h="127" x-on:click="spin()" x-bind:disabled="!canSpin()" />

                    <div x-show="score < spinCost && bonusSpinsRemaining === 0 && !hasQuestion && !spinning && !isWon" x-cloak class="st stage-note" style="--x:150;--y:900;--w:706;--h:500">
                        <p class="stage-note-title">{{ __('Geen punten meer!') }}</p>
                        <button type="button" class="stage-note-btn arcade-btn" @click="discardSavedProgress(); location.reload()">{{ __('Start nieuw spel') }}</button>
                    </div>

                    <!-- QUESTION MODAL -->
                    <div x-show="question" x-cloak class="st z-30 flex items-center justify-center bg-black/85 p-4" style="--x:14;--y:15;--w:971;--h:1398">
                        <section role="dialog" aria-modal="true" aria-labelledby="question-title"
                                 class="flex max-h-full w-full flex-col overflow-hidden rounded-xl border-2 border-fuchsia-600 bg-[#1a1a2e] text-xs shadow-[0_24px_80px_rgba(0,0,0,0.75),0_0_28px_rgba(192,38,211,0.22)]">
                            <div class="min-h-0 overflow-y-auto p-5">
                                <div class="text-yellow-300 mb-2" x-show="isThemeQuestion">🎯 {{ __('THEMAVRAAG') }} <span x-text="themeSlot"></span>/3</div>
                                <div class="text-cyan-300 mb-1" x-text="question?.category_name ?? question?.theme_name"></div>
                                <div class="mb-3 flex flex-wrap justify-between gap-2 text-xs">
                                    <span class="text-green-300" x-show="!feedback">{{ __('Goed antwoord:') }} <strong x-text="'+' + questionPoints + ' ' + @js(__('punten'))"></strong></span>
                                    <span class="text-cyan-200">{{ __('Jouw punten:') }} <strong x-text="score"></strong></span>
                                </div>
                                <h2 id="question-title" class="mb-4 text-base font-black leading-relaxed text-white" x-text="question?.text"></h2>

                            <template x-if="hasQuestionImage()">
                                <div class="mb-4 flex flex-col gap-2">
                                    <p x-show="!questionImageLoaded && !questionImageError" class="text-slate-300" role="status">Afbeelding laden...</p>
                                    <div x-show="questionImageError" class="rounded-lg border border-orange-400/50 bg-orange-950/40 p-3 text-orange-100" role="status">
                                        <p>De afbeelding voor deze vraag is nog niet beschikbaar of kon niet worden geladen.</p>
                                        <button type="button" x-show="questionImageUrl() && !feedback" @click="retryQuestionImage()"
                                                :disabled="submitting || questionActionPending"
                                                class="mt-2 rounded border border-orange-300 px-3 py-2 font-bold focus:outline-none focus:ring-2 focus:ring-orange-300 disabled:opacity-40">Opnieuw laden</button>
                                        <button type="button" x-show="!feedback" @click="questionImageActionError ? retryQuestionAnswer() : skipUnavailableImage()" :disabled="submitting || questionActionPending"
                                                class="mt-2 rounded bg-orange-800 px-3 py-2 font-bold focus:outline-none focus:ring-2 focus:ring-orange-300 disabled:opacity-40">Verder zonder punten</button>
                                        <p x-show="questionImageActionError" class="mt-2" role="alert" x-text="questionImageActionError"></p>
                                    </div>
                                    <template x-for="version in (questionImageUrl() ? [questionMediaVersion] : [])" :key="version">
                                        <div class="relative overflow-hidden rounded-lg border border-white/20 bg-black"
                                             :class="question?.type === 'hotspot' ? 'cursor-crosshair focus:outline-none focus:ring-2 focus:ring-cyan-300' : ''"
                                             :role="question?.type === 'hotspot' ? 'button' : null"
                                             :tabindex="question?.type === 'hotspot' && canAnswerQuestion() ? 0 : -1"
                                             :aria-disabled="question?.type === 'hotspot' ? !canAnswerQuestion() : null"
                                             :aria-label="question?.type === 'hotspot' ? 'Kies een plek op de afbeelding' : null"
                                             :aria-describedby="question?.type === 'hotspot' ? 'hotspot-instructions' : null"
                                             @click="clickHotspot($event)" @focus="focusHotspot()"
                                             @keydown="moveHotspotCursor($event)"
                                             @keydown.enter.prevent="question?.type === 'hotspot' && submitHotspot()"
                                             @keydown.space.prevent="question?.type === 'hotspot' && submitHotspot()">
                                            <img :src="questionImageUrl()" alt="Afbeelding bij de vraag" draggable="false"
                                                 class="block h-auto w-full select-none"
                                                 :class="questionImageError ? 'hidden' : ''"
                                                 :style="{ transform: 'scale(' + questionZoom + ')', transition: question?.type === 'zoom' && !reducedMotion ? 'transform 8s linear' : 'none' }"
                                                 x-on:load="questionImageDidLoad($event, version)" x-on:error="questionImageDidFail(version)">
                                            <template x-for="(polygon, index) in devHotspotPolygons()" :key="index">
                                                <div class="pointer-events-none absolute inset-0 bg-yellow-300/50" :style="{ clipPath: polygon }" aria-hidden="true"></div>
                                            </template>
                                            <div x-show="question?.type === 'hotspot' && hotspotCursor && questionImageLoaded"
                                                 class="pointer-events-none absolute h-5 w-5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-white bg-fuchsia-600/70 shadow-[0_0_0_2px_#000]"
                                                 :style="{ left: (hotspotCursor?.x ?? 50) + '%', top: (hotspotCursor?.y ?? 50) + '%' }" aria-hidden="true"></div>
                                        </div>
                                    </template>
                                    <p id="hotspot-instructions" x-show="question?.type === 'hotspot'" class="text-[11px] leading-relaxed text-slate-300">Klik of tik op de juiste plek. Met het toetsenbord: focus de afbeelding, verplaats de stip met de pijltjestoetsen en bevestig met Enter. Houd Shift ingedrukt voor grotere stappen.</p>
                                    <p x-show="question?.type === 'zoom' && !reducedMotion" class="text-[11px] text-slate-300">De foto zoomt langzaam uit. Herken jij het al?</p>
                                    <template x-if="question?.type === 'blitz'">
                                        <div class="flex flex-col gap-2 rounded-lg border border-cyan-300/30 bg-cyan-950/40 p-3">
                                            <div class="flex items-center justify-between gap-3 font-bold">
                                                <span x-text="blitzExpired ? 'Tijd verstreken' : blitzStarted ? 'Blitzvraag' : '10 seconden zodra de afbeelding geladen is'"></span>
                                                <span role="timer" aria-label="Resterende antwoordtijd" class="text-lg tabular-nums"
                                                      :class="blitzSeconds <= 3 ? 'text-orange-300' : 'text-cyan-200'" x-text="blitzSeconds + ' s'"></span>
                                            </div>
                                            <progress class="h-2 w-full accent-cyan-300" :value="blitzSeconds" :max="blitzLimit" aria-label="Resterende tijd"></progress>
                                            <p x-show="blitzStarting" role="status" class="text-slate-300">Timer starten...</p>
                                            <div x-show="blitzError" role="alert" class="text-orange-200">
                                                <p x-text="blitzError"></p>
                                                <button type="button" :disabled="submitting || questionActionPending || blitzStarting"
                                                        @click="blitzStarted ? retryQuestionAnswer() : startBlitzClock()"
                                                        class="mt-2 rounded border border-orange-300 px-3 py-2 font-bold disabled:opacity-40">Opnieuw proberen</button>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <template x-if="feedback">
                                <div class="game-answer-feedback mb-3 p-2 rounded" :class="feedback.correct ? 'bg-green-900/50 text-green-300' : 'bg-red-900/50 text-red-300'">
                                    <div x-text="feedback.correct ? '✓ ' + @js(__('Correct!')) : '✗ ' + @js(__('Helaas'))"></div>
                                    <div class="mt-1 text-gray-200" x-text="feedback.text"></div>
                                    <div class="mt-2 text-sm font-bold" x-text="feedback.correct ? '+' + feedback.points + ' ' + @js(__('punten verdiend!')) : @js(__('Geen punten erbij.'))"></div>
                                </div>
                            </template>

                            <template x-if="!feedback">
                            <div>
                                {{-- DEV-CHEAT (tijdelijk, weghalen) --}}
                                <div x-show="devHint()" class="mb-2 rounded border border-dashed border-yellow-400/60 px-2 py-1 text-yellow-300">⭐ DEV: <span x-text="devHint()"></span></div>
                                <template x-if="['mc_1goed','waar_niet','foto','blitz','zoom'].includes(question?.type)">
                                    <div class="flex flex-col gap-2">
                                        <template x-for="opt in question.options" :key="opt.key">
                                            <button type="button" class="px-3 py-2 rounded border text-left disabled:cursor-not-allowed disabled:opacity-40"
                                                    :class="draft === opt.key ? 'bg-gray-500 border-gray-400' : 'border-gray-600 hover:border-cyan-400'"
                                                    :disabled="!canAnswerQuestion()" @click="chooseQuestionOption(opt.key)">
                                                <span x-text="opt.text"></span><span class="text-yellow-300" x-text="devMark(opt.key)"></span>
                                            </button>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="['mc_2goed','mc_3goed'].includes(question?.type)">
                                    <div class="flex flex-col gap-2">
                                        <template x-for="opt in question.options" :key="opt.key">
                                            <button type="button" class="px-3 py-2 rounded border text-left"
                                                    :class="(draft||[]).includes(opt.key) ? 'bg-gray-500 border-gray-400' : 'border-gray-600 hover:border-cyan-400'"
                                                    @click="toggleMulti(opt.key)">
                                                <span x-text="opt.text"></span><span class="text-yellow-300" x-text="devMark(opt.key)"></span>
                                            </button>
                                        </template>
                                        <button type="button" class="mt-1 px-3 py-2 rounded bg-fuchsia-600" @click="submit()">{{ __('Bevestig') }}</button>
                                    </div>
                                </template>

                                <template x-if="question?.type === 'volgorde'">
                                    <div>
                                        <div class="flex flex-wrap gap-1 mb-2">
                                            <template x-for="(k,idx) in (draft||[])" :key="'ord'+idx">
                                                <span class="px-2 py-1 rounded bg-cyan-700 text-[10px]" x-text="(idx+1)+'. '+optionText(k)"></span>
                                            </template>
                                        </div>
                                        <div class="flex flex-col gap-2">
                                            <template x-for="opt in question.options" :key="opt.key">
                                                <button type="button" class="px-3 py-2 rounded border text-left"
                                                        :class="(draft||[]).includes(opt.key) ? 'opacity-30 border-gray-700' : 'border-gray-600 hover:border-cyan-400'"
                                                        :disabled="(draft||[]).includes(opt.key)"
                                                        @click="addToOrder(opt.key)">
                                                    <span x-text="opt.text"></span><span class="text-yellow-300" x-text="devMark(opt.key)"></span>
                                                </button>
                                            </template>
                                        </div>
                                        <button type="button" class="mt-2 px-3 py-2 rounded bg-fuchsia-600 disabled:opacity-30"
                                                :disabled="(draft||[]).length !== question.options.length" @click="submit()">{{ __('Bevestig volgorde') }}</button>
                                    </div>
                                </template>

                                <template x-if="['matching','sleep'].includes(question?.type)">
                                    <div @keydown.escape.window="cancelPairDrag(); pairPending = null"
                                         @blur.window="cancelPairDrag()">
                                        <p id="pair-instructions" class="mb-3 text-[11px] leading-relaxed text-slate-300">Sleep een antwoord van links naar de bijpassende optie rechts. Je kunt ook links en daarna rechts klikken, of Tab en Enter gebruiken. Sleep opnieuw om een koppeling te wijzigen.</p>
                                        <div class="grid grid-cols-2 gap-3">
                                            <section class="rounded-xl border border-white/10 bg-black/20 p-3" aria-label="{{ __('Antwoorden om te koppelen') }}">
                                                <p class="mb-2 text-[10px] font-black uppercase tracking-[0.18em] text-fuchsia-200">1 · Sleep links</p>
                                                <div class="grid gap-2">
                                                <template x-for="opt in question.options.left" :key="'l'+opt.key">
                                                    <button type="button" class="min-h-11 touch-none select-none cursor-grab rounded-lg border px-3 py-2 text-left text-[11px] leading-snug transition focus:outline-none focus:ring-2 focus:ring-fuchsia-300 disabled:cursor-not-allowed disabled:opacity-40"
                                                            :class="pairClass('from', opt.key)"
                                                            :disabled="!canEditPairs()"
                                                            :aria-pressed="pairPending === opt.key"
                                                            aria-describedby="pair-instructions"
                                                            @pointerdown="startPairDrag($event, opt.key)"
                                                            @pointermove="movePairDrag($event)"
                                                            @pointerup="endPairDrag($event)"
                                                            @pointercancel="cancelPairDrag($event)"
                                                            @lostpointercapture="cancelPairDrag($event)"
                                                            @dragstart.prevent
                                                            @click="pickPair('from', opt.key, $event)">
                                                        <span class="block font-bold" x-text="opt.text"></span><span class="text-yellow-300" x-text="devMark(opt.key, 'from')"></span>
                                                        <span x-show="pairedWithLabel('from', opt.key)" class="mt-1 block text-[10px] text-cyan-200" x-text="pairedWithLabel('from', opt.key)"></span>
                                                    </button>
                                                </template>
                                                </div>
                                            </section>
                                            <section class="rounded-xl border border-white/10 bg-black/20 p-3" aria-label="{{ __('Bijpassende antwoorden') }}">
                                                <p class="mb-2 text-[10px] font-black uppercase tracking-[0.18em] text-cyan-200">2 · Laat rechts los</p>
                                                <div class="grid gap-2">
                                                <template x-for="opt in question.options.right" :key="'r'+opt.key">
                                                    <button type="button" class="min-h-11 rounded-lg border px-3 py-2 text-left text-[11px] leading-snug transition focus:outline-none focus:ring-2 focus:ring-cyan-300"
                                                            :class="pairClass('to', opt.key)"
                                                            :data-pair-target="opt.key"
                                                            :disabled="!canEditPairs()"
                                                            aria-describedby="pair-instructions"
                                                            @click="pickPair('to', opt.key, $event)">
                                                        <span class="block font-bold" x-text="opt.text"></span><span class="text-yellow-300" x-text="devMark(opt.key, 'to')"></span>
                                                        <span x-show="pairedWithLabel('to', opt.key)" class="mt-1 block text-[10px] text-cyan-200" x-text="pairedWithLabel('to', opt.key)"></span>
                                                        <span x-show="pairDrag?.active || !pairedWithLabel('to', opt.key)" class="mt-1 block text-[10px] text-slate-300"
                                                              x-text="pairDrag?.active && pairDropTarget === opt.key ? 'Laat hier los' : 'Sleep hierheen'"></span>
                                                    </button>
                                                </template>
                                                </div>
                                            </section>
                                        </div>
                                        <div class="mt-3 flex items-center justify-between gap-3 rounded-lg bg-white/5 p-3">
                                            <div class="text-[10px] text-slate-300">{{ __('Gekoppeld:') }} <strong class="text-white" x-text="(draft||[]).length"></strong> / <span x-text="question.options.left.length"></span></div>
                                            <button type="button" class="min-h-11 rounded-lg bg-fuchsia-600 px-4 py-2 font-black text-white transition hover:bg-fuchsia-500 focus:outline-none focus:ring-2 focus:ring-fuchsia-300 disabled:cursor-not-allowed disabled:opacity-30"
                                                    :disabled="!canEditPairs() || !pairsComplete() || !!pairDrag" @click="submit()">{{ __('Bevestig koppelingen') }}</button>
                                        </div>
                                        <p class="sr-only" role="status" x-text="pairAnnouncement"></p>
                                        <template x-teleport="body">
                                            <div x-show="pairDrag?.active" x-cloak aria-hidden="true"
                                                 class="pointer-events-none fixed z-[90] max-w-[12rem] rounded-lg border-2 border-fuchsia-300 bg-fuchsia-950 px-3 py-2 text-xs font-bold text-fuchsia-50 shadow-xl"
                                                 :style="{ left: ((pairDrag?.x ?? 0) + 12) + 'px', top: ((pairDrag?.y ?? 0) + 12) + 'px' }"
                                                 x-text="pairDrag?.text ?? ''"></div>
                                        </template>
                                    </div>
                                </template>

                                <template x-if="question?.type === 'schatting'">
                                    <div class="flex gap-2">
                                        <input type="number" x-model="draft" class="flex-1 bg-gray-800 border border-gray-600 rounded px-2 py-1 text-white">
                                        <button type="button" class="px-3 py-2 rounded bg-fuchsia-600" @click="submit()">OK</button>
                                    </div>
                                </template>

                                <template x-if="question?.type === 'invulzin'">
                                    <div class="flex gap-2">
                                        <input type="text" x-model="draft" class="flex-1 bg-gray-800 border border-gray-600 rounded px-2 py-1 text-white">
                                        <button type="button" class="px-3 py-2 rounded bg-fuchsia-600" @click="submit()">OK</button>
                                    </div>
                                </template>

                            </div>
                            </template>
                            </div>

                            <div x-show="!feedback && !isThemeQuestion" class="flex items-center gap-2 border-t border-white/10 bg-black/20 px-5 py-3">
                                <p class="mr-auto text-[10px] leading-relaxed text-slate-400">{{ __('Wil je deze vraag niet beantwoorden?') }}</p>
                                <button type="button" class="arcade-btn min-h-11 rounded-lg bg-orange-600 px-4 py-2 text-[10px] font-black text-white disabled:cursor-not-allowed disabled:opacity-40"
                                        @click="reject()" :disabled="submitting || questionActionPending">
                                    REJECT <span class="block text-[9px] font-medium text-orange-100">{{ __('-10 punten') }}</span>
                                </button>
                                <button type="button" class="arcade-btn min-h-11 rounded-lg bg-sky-600 px-4 py-2 text-[10px] font-black text-white disabled:cursor-not-allowed disabled:opacity-40"
                                        @click="skip()" :disabled="submitting || questionActionPending">
                                    SKIP <span class="block text-[9px] font-medium text-sky-100">{{ __('-20 punten') }}</span>
                                </button>
                            </div>
                        </section>
                    </div>

                    <div x-show="tutorialActive" x-cloak class="pointer-events-none fixed inset-0 z-[70]" aria-live="polite">
                        <div class="absolute inset-0 bg-black/70"></div>
                        <section role="dialog" aria-modal="true" aria-labelledby="tutorial-title"
                                 class="pointer-events-auto fixed z-[80] rounded-2xl border-2 border-cyan-300 bg-[#17172f] p-5 text-left text-white shadow-[0_20px_70px_rgba(0,0,0,0.8),0_0_28px_rgba(34,211,238,0.45)]"
                                 :style="tutorialPosition">
                            <div class="mb-3 flex items-start justify-between gap-4">
                                <div>
                                    <p class="text-[10px] font-black uppercase tracking-[0.22em] text-cyan-300" x-text="@js(__('Stap')) + ' ' + (tutorialIndex + 1) + ' ' + @js(__('van')) + ' ' + tutorialSteps.length"></p>
                                    <h2 id="tutorial-title" class="mt-1 text-base font-black" x-text="tutorialStep.title"></h2>
                                </div>
                                <button type="button" class="rounded p-1 text-slate-300 hover:bg-white/10 hover:text-white focus:outline-none focus:ring-2 focus:ring-cyan-300" @click="finishTutorial()" aria-label="{{ __('Rondleiding sluiten') }}">X</button>
                            </div>
                            <p class="text-sm leading-relaxed text-slate-200" x-text="tutorialStep.text"></p>
                            <div class="mt-4 flex items-center justify-between gap-3">
                                <button type="button" class="rounded-lg px-3 py-2 text-xs font-bold text-slate-300 hover:bg-white/10 disabled:invisible" :disabled="tutorialIndex === 0" @click="previousTutorialStep()">{{ __('Vorige') }}</button>
                                <button type="button" class="rounded-lg bg-fuchsia-600 px-4 py-2 text-xs font-black text-white hover:bg-fuchsia-500 focus:outline-none focus:ring-2 focus:ring-fuchsia-300" @click="nextTutorialStep()" x-text="tutorialIndex === tutorialSteps.length - 1 ? @js(__('Klaar')) : @js(__('Volgende'))"></button>
                            </div>
                        </section>
                    </div>

                    <!-- WIN MODAL -->
                    <div x-show="isWon && !bonusPending && !hasQuestion" x-cloak class="absolute inset-0 z-40 flex items-center justify-center bg-black/90 p-4">
                        <div class="border-4 border-yellow-400 rounded-2xl p-8 text-center max-w-sm neon-box text-yellow-300">
                            <div class="text-3xl mb-2">🏆 {{ __('YOU WON!') }} 🏆</div>
                            <div class="mb-4">{{ __('Final score:') }} <span x-text="score"></span></div>
                            <button type="button" class="px-4 py-2 rounded bg-fuchsia-600 text-white" @click="location.reload()">{{ __('Speel opnieuw') }}</button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</x-bare-layout>
