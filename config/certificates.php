<?php

/**
 * The look of the certificate of each class. The design is always the same; only the colour and the name of the class change.
 * Key: file name in resources/certificate ({key}.jpg without signatures, {key}.signed with them). 'code' stands in the number: KDTC/2026/{code}/001.
 * 'main' prints the name of the graduate, 'deep' everything else. The journey has its own printed design (template), with its title in the picture.
 */
return [
    'journey' => ['file' => 'template', 'code' => 'PDJ', 'main' => '#2e867d', 'deep' => '#2e6260'],
    'wito' => ['file' => 'wito', 'code' => 'CBT', 'main' => '#a02c4e', 'deep' => '#6e1c36'],
    'kerygma' => ['file' => 'kerygma', 'code' => 'KRG', 'main' => '#2654aa', 'deep' => '#18326e'],
    'mifumo' => ['file' => 'mifumo', 'code' => 'TSW', 'main' => '#be541e', 'deep' => '#803614'],
    'karama' => ['file' => 'karama', 'code' => 'GHS', 'main' => '#703caa', 'deep' => '#482476'],
    'baraka' => ['file' => 'baraka', 'code' => 'BLS', 'main' => '#966e18', 'deep' => '#664a10'],
    'other' => ['file' => 'other', 'code' => 'CLS', 'main' => '#405c78', 'deep' => '#283a4e'],
];
