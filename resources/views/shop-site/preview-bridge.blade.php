{{--
    Only in the website builder's preview. The preview runs in a frame on the shop's own
    subdomain, so it talks to the builder with postMessage (checked against the builder's origin):
      → builder: "edit" (a section was clicked), "scroll" (where the visitor is), "ready"
      ← builder: "highlight" (outline the section being edited), "refresh" (redraw the sections)
--}}
@php
    $builder = parse_url(config('app.url'));
    $builderOrigin = ($builder['scheme'] ?? 'https').'://'.($builder['host'] ?? '').(isset($builder['port']) ? ':'.$builder['port'] : '');
@endphp

<style>
    [data-site-section] { position: relative; cursor: pointer; }
    [data-site-section]::after {
        content: ''; position: absolute; inset: 0; z-index: 20; pointer-events: none;
        outline-offset: -2px; transition: outline-color .15s;
    }
    [data-site-section]:hover::after { outline: 2px dashed #8b5cf6; }
    [data-site-section][data-editing]::after { outline: 3px solid #7c3aed; outline-offset: -3px; }
    [data-site-section]::before {
        content: attr(data-site-label); position: absolute; top: 8px; left: 8px; z-index: 21; pointer-events: none;
        padding: 2px 8px; border-radius: 6px; background: #7c3aed; color: #fff;
        font: 600 12px/1.6 ui-sans-serif, system-ui, sans-serif; text-transform: none; letter-spacing: 0;
        opacity: 0; transition: opacity .15s;
    }
    [data-site-section]:hover::before, [data-site-section][data-editing]::before { opacity: 1; }
    /* Straight after a click, while the builder opens the section's settings. */
    [data-site-section][data-opening]::before {
        content: 'Opening ' attr(data-site-label) '…'; opacity: 1; padding-left: 26px;
        background: #7c3aed url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Ccircle cx='12' cy='12' r='9' fill='none' stroke='%23fff' stroke-opacity='.35' stroke-width='3'/%3E%3Cpath d='M21 12a9 9 0 0 0-9-9' fill='none' stroke='%23fff' stroke-width='3' stroke-linecap='round'%3E%3CanimateTransform attributeName='transform' type='rotate' from='0 12 12' to='360 12 12' dur='.8s' repeatCount='indefinite'/%3E%3C/path%3E%3C/svg%3E") no-repeat 7px center / 13px;
    }
</style>

<script>
    (() => {
        const builder = @js($builderOrigin);
        const send = (message) => window.parent !== window && window.parent.postMessage({ source: 'bookifyd-preview', ...message }, builder);
        let editing = null;

        const mark = () => document.querySelectorAll('[data-site-section]')
            .forEach((el) => el.toggleAttribute('data-editing', el.dataset.siteSection === editing));

        // Keep the place the owner was looking at when the builder reloads the preview.
        const y = Number(new URL(location.href).searchParams.get('y'));
        if (y && !location.hash) {
            document.documentElement.style.scrollBehavior = 'auto';
            window.scrollTo(0, y);
            requestAnimationFrame(() => document.documentElement.style.scrollBehavior = '');
        }

        let timer;
        addEventListener('scroll', () => {
            clearTimeout(timer);
            timer = setTimeout(() => send({ type: 'scroll', y: Math.round(scrollY) }), 150);
        }, { passive: true });

        // Clicking a section opens it in the builder (instead of booking, playing a video and so on).
        document.addEventListener('click', (event) => {
            const section = event.target.closest('[data-site-section]');
            if (!section) return;
            event.preventDefault();
            event.stopPropagation();

            // Show it straight away; the builder confirms with "highlight" once the settings are open.
            editing = section.dataset.siteSection;
            mark();
            document.querySelectorAll('[data-opening]').forEach((el) => el.removeAttribute('data-opening'));
            section.setAttribute('data-opening', '');

            send({ type: 'edit', id: editing });
        }, true);

        addEventListener('message', (event) => {
            if (event.origin !== builder || event.data?.source !== 'bookifyd-builder') return;

            if (event.data.type === 'highlight') {
                document.querySelectorAll('[data-opening]').forEach((el) => el.removeAttribute('data-opening'));
                editing = event.data.id;
                mark();
                if (editing && event.data.scroll) {
                    document.querySelector(`[data-site-section="${CSS.escape(editing)}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            } else if (event.data.type === 'refresh') {
                window.Livewire?.dispatch('preview-refresh');
            }
        });

        // Sections are redrawn after a refresh; outline the one being edited again.
        document.addEventListener('livewire:init', () => {
            Livewire.hook('commit', ({ succeed }) => succeed(() => queueMicrotask(mark)));
        });

        send({ type: 'ready' });
    })();
</script>
