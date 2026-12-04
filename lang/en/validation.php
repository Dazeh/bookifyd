<?php

// Merged over Laravel's built-in messages; only overrides live here.
return [
    'custom' => [
        // A shop's web address ({slug}.example.com).
        'slug' => [
            'unique' => 'Sorry, ":input" is already taken by another business. Try adding your town or area, like :input-belfast.',
            'not_in' => 'Sorry, ":input" is reserved. Please choose a different web address.',
            'regex' => 'Your web address can only use lowercase letters, numbers and hyphens, and cannot start or end with a hyphen.',
            'required' => 'Please choose a web address.',
            'min' => 'Your web address needs at least :min characters.',
            'max' => 'Your web address can be at most :max characters.',
        ],
        // Livewire's temporary upload step validates the file as "files.0" before our own rules run.
        'files.*' => [
            'uploaded' => "That file couldn't be uploaded. It may be too large, so try a smaller image.",
            'max' => 'That file is too large. Please choose one under :max KB.',
        ],
    ],
];
