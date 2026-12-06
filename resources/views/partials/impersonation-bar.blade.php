{{-- Shown on every page while a platform admin is logged in as someone else. --}}
@if (\App\Support\Impersonation::active())
    <div class="fixed inset-x-0 bottom-0 z-[60] flex flex-wrap items-center justify-center gap-x-4 gap-y-1 bg-red-600 px-4 py-2 text-sm text-white shadow-lg" role="status">
        <span>
            <strong>Viewing as {{ auth()->user()->name }}</strong> ({{ auth()->user()->email }}).
            Passwords, billing and Stripe are blocked. Everything you do is logged.
        </span>
        <form method="POST" action="{{ \App\Support\MainSite::route('impersonate.stop') }}">
            @csrf
            <button type="submit" class="rounded-md bg-white px-3 py-1 font-semibold text-red-700 hover:bg-red-50">Stop and go back to admin</button>
        </form>
    </div>
@endif
