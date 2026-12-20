<?php

return [
    'saved' => 'Authority profile saved.',
    'id_hints' => [
        'SA' => ['national' => '10 digits, starts with 1', 'iqama' => '10 digits, starts with 2', 'passport' => '5 to 20 letters or digits'],
        'AE' => ['emirates_id' => '15 digits, starts with 784 (dashes are optional)', 'passport' => '5 to 20 letters or digits'],
        'OM' => ['civil' => '8 or 9 digits', 'passport' => '5 to 20 letters or digits'],
        'QA' => ['qid' => '11 digits', 'passport' => '5 to 20 letters or digits'],
        'BH' => ['cpr' => '9 digits', 'passport' => '5 to 20 letters or digits'],
        'KW' => ['civil' => '12 digits', 'passport' => '5 to 20 letters or digits'],
    ],
];
