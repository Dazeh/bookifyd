@props(['text', 'label' => 'Copy', 'copiedLabel' => 'Copied!'])

{{--
    Copies $text to the clipboard. The Clipboard API only exists on secure pages
    (https or localhost), so on plain http (e.g. a local *.localtest.me site) fall back
    to the older copy command, and as a last resort show the text to copy by hand.
--}}
<flux:button
    {{ $attributes }}
    x-data="{
        copied: false,
        copy(text) {
            const done = () => { this.copied = true; clearTimeout(this.timer); this.timer = setTimeout(() => this.copied = false, 2000) };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(text).then(done, () => this.fallback(text, done));
            } else {
                this.fallback(text, done);
            }
        },
        fallback(text, done) {
            const field = document.createElement('textarea');
            field.value = text;
            field.setAttribute('readonly', '');
            field.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
            document.body.appendChild(field);
            field.select();
            let ok = false;
            try { ok = document.execCommand('copy') } catch (e) {}
            field.remove();
            ok ? done() : window.prompt('Copy this link:', text);
        },
    }"
    x-on:click="copy({{ \Illuminate\Support\Js::from($text) }})"
>
    <span x-text="copied ? @js($copiedLabel) : @js($label)">{{ $label }}</span>
</flux:button>
