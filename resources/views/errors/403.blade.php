{{-- Not allowed: a page for someone else's role, or a link that has expired or been changed. --}}
@php
    try {
        $dashboard = auth()->check() ? \App\Support\MainSite::route('dashboard') : null;
    } catch (\Throwable) {
        $dashboard = null;
    }
@endphp
@include('errors._page', [
    'title' => 'No access',
    'heading' => "You don't have access to this page.",
    'message' => "It may be for a different account, or the link you followed has expired. If you think you should be able to see it, ask the person who sent it, or the shop owner, to check.",
    'actions' => array_values(array_filter([
        $dashboard ? ['label' => 'Go to your dashboard', 'href' => $dashboard, 'primary' => true] : null,
        ['label' => 'Go to the homepage', 'href' => '/', 'primary' => ! $dashboard],
    ])),
])
