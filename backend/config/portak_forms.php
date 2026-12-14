<?php

/*
| Dynamic forms and service catalogue (Step 05).
*/
return [
    // Country used when a customer request names none (Sudan is the first country, doc 01 D5).
    'default_country' => env('PORTAK_DEFAULT_COUNTRY', 'SD'),

    // Hard limits that keep a form (and a validation run) bounded.
    'limits' => [
        'sections' => 30,
        'fields' => 200,
        'options' => 200,
        'conditions' => 200,
        'answers_bytes' => 262144,
        'text_max' => 255,
        'textarea_max' => 5000,
        'files_per_field' => 10,
    ],

    // What a `file` field may accept. The ceiling for any requirement; the stored file's SNIFFED type is checked.
    'file' => [
        'purpose' => 'form_attachment',
        'mimes' => ['application/pdf', 'image/png', 'image/jpeg'],
        'max_size_kb' => 10240,
    ],
];
