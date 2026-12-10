{{-- The form's security token ran out, usually because the page was left open a long time. --}}
@include('errors._page', [
    'title' => 'Page timed out',
    'heading' => 'This page timed out.',
    'message' => "It was open for a while, so for your security we need a fresh copy. Refresh the page and try again. Anything you typed may need entering again.",
    'actions' => [
        ['label' => 'Refresh the page', 'href' => url()->previous() ?: '/', 'primary' => true],
        ['label' => 'Go to the homepage', 'href' => '/'],
    ],
])
