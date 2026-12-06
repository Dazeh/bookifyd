{{--
    "Install the app" banner for phones (the dashboard is installable: manifest + public/sw.js).
    Android browsers: the menu steps, then (once the browser offers it) our button opens its own install dialog (the beforeinstallprompt
    event, caught early in layouts/app/sidebar). iPhone: Apple has no install button for websites,
    so it shows the Share → Add to Home Screen steps. Hidden once installed, and for 30 days after "Not now".
--}}
<div x-data="{
        mode: null,
        init() {
            const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
            let snoozed = 0;
            try { snoozed = Number(localStorage.getItem('install-app-snoozed') || 0) } catch {}
            if (installed || snoozed > Date.now()) return;

            const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            if (ios) { this.mode = 'ios'; return; }

            // Other phones: the browser menu's install option, until the browser offers its own dialog
            // (it waits until the site has been used a little, and needs https). Computers: only once offered.
            const phone = /android|mobile/i.test(navigator.userAgent);
            this.mode = window.installPrompt ? 'prompt' : (phone ? 'menu' : null);
            window.addEventListener('install-available', () => this.mode = 'prompt');
            window.addEventListener('appinstalled', () => this.mode = null);
        },
        async install() {
            const prompt = window.installPrompt;
            if (! prompt) return;
            prompt.prompt();
            await prompt.userChoice;
            window.installPrompt = null;
            this.mode = null;
        },
        snooze() {
            try { localStorage.setItem('install-app-snoozed', Date.now() + 30 * 864e5) } catch {}
            this.mode = null;
        },
    }" x-show="mode" x-cloak>
    <div class="flex items-start gap-3 rounded-xl border border-violet-200 bg-violet-50 p-4 dark:border-violet-900 dark:bg-violet-950/30">
        <img src="/icons/icon-192.png" alt="" class="size-11 shrink-0 rounded-xl">
        <div class="min-w-0 flex-1">
            <div class="font-medium">Get the {{ config('app.name') }} app</div>

            <template x-if="mode === 'prompt'">
                <div>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-300">Your diary on your home screen, one tap away.</p>
                    <div class="mt-3 flex gap-2">
                        <flux:button size="sm" variant="primary" icon="arrow-down-tray" x-on:click="install()">Install</flux:button>
                        <flux:button size="sm" variant="ghost" x-on:click="snooze()">Not now</flux:button>
                    </div>
                </div>
            </template>

            <template x-if="mode === 'menu'">
                <div>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-300">
                        Tap your browser's menu <strong>⋮</strong>, then <strong>Install app</strong> (or <strong>Add to Home screen</strong>).
                    </p>
                    <flux:button size="sm" variant="ghost" class="mt-2 -ml-2" x-on:click="snooze()">Not now</flux:button>
                </div>
            </template>

            <template x-if="mode === 'ios'">
                <div>
                    <p class="mt-0.5 text-sm text-zinc-600 dark:text-zinc-300">
                        In Safari, tap
                        <svg viewBox="0 0 24 24" class="inline size-4 -translate-y-0.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-label="Share"><path d="M12 3v12M8 7l4-4 4 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>
                        <strong>Share</strong>, then <strong>Add to Home Screen</strong>.
                    </p>
                    <flux:button size="sm" variant="ghost" class="mt-2 -ml-2" x-on:click="snooze()">Not now</flux:button>
                </div>
            </template>
        </div>
    </div>
</div>
