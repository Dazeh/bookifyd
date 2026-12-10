{{-- Something went wrong on our side. 503 (maintenance) shows this too. --}}
@include('errors._page', [
    'title' => "We'll be right back",
    'heading' => "We'll be right back.",
    'message' => "Something's not quite right on our side, and we're already on it. Please try again in a few minutes.",
    'actions' => [
        ['label' => 'Try again', 'reload' => true, 'primary' => true],
        ['label' => 'Go to the homepage', 'href' => '/'],
    ],
])
