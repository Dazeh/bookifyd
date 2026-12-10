{{-- Hit a rate limit (too many tries in a short time). --}}
@include('errors._page', [
    'title' => 'Slow down a moment',
    'heading' => 'Slow down a moment.',
    'message' => "That was a lot of tries in a short time, so we've paused things to keep everyone's accounts safe. Wait a minute, then try again.",
    'actions' => [
        ['label' => 'Try again', 'reload' => true, 'primary' => true],
        ['label' => 'Go to the homepage', 'href' => '/'],
    ],
])
