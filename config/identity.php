<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Student ID Format
    |--------------------------------------------------------------------------
    |
    | The canonical format of a student ID number. Students at the academy
    | receive identifiers shaped like A23-01-00681: a literal capital "A",
    | two digits for the admission year, two digits for the year level or
    | program block, and a five digit sequence number.
    |
    | The pattern is the single source of truth. The `UniversityId` rule,
    | the student data sanitizer, the seeded demo data and the browser side
    | pattern attribute are all derived from it.
    |
    */

    'university_id' => [
        'pattern' => '/\AA[0-9]{2}-[0-9]{2}-[0-9]{5}\z/',
        'example' => 'A23-01-00681',
        'length' => 12,
        'message' => 'Use the format Axx-xx-xxxxx, with a capital A and digits only (for example, A23-01-00681).',
    ],

    'email_domain_message' => 'Use an email address with a working mail domain. Check the domain spelling or retry if DNS is temporarily unavailable.',

    /*
    |--------------------------------------------------------------------------
    | Permitted Academic Program Codes
    |--------------------------------------------------------------------------
    |
    | Program codes are stored free of punctuation so that spreadsheet imports
    | containing "BSIT", "B.S.I.T." or "bs it" all collapse to one value.
    |
    */

    'program_pattern' => '/\A[A-Z]{2,10}\z/',
    'program_message' => 'Use the official program code, such as BSIT.',

    /*
    |--------------------------------------------------------------------------
    | Permitted Section Codes
    |--------------------------------------------------------------------------
    |
    */

    'section_pattern' => '/\A[A-Z]\z/',
    'section_message' => 'Use a single letter section code, such as A.',

];
