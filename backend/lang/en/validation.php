<?php

return [
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute field must be a string.',
    'regex' => 'The :attribute field format is invalid.',
    'in' => 'The selected :attribute is invalid.',
    'digits' => 'The :attribute field must be :digits digits.',
    'size' => ['string' => 'The :attribute field must be :size characters.'],
    'max' => ['string' => 'The :attribute field must not be greater than :max characters.'],
    'min' => ['string' => 'The :attribute field must be at least :min characters.'],
    'attributes' => [
        'phone' => 'phone number',
        'code' => 'code',
        'audience' => 'audience',
        'device_name' => 'device name',
        'auth_challenge_id' => 'authentication challenge',
        'proof' => 'proof',
    ],
];
