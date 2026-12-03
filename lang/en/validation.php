<?php

// Merged over Laravel's built-in messages; only overrides live here.
return [
    'custom' => [
        // Livewire's temporary upload step validates the file as "files.0" before our own rules run.
        'files.*' => [
            'uploaded' => "That file couldn't be uploaded. It may be too large, so try a smaller image.",
            'max' => 'That file is too large. Please choose one under :max KB.',
        ],
    ],
];
