<?php

namespace App\Enums;

enum VerificationResult: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Error = 'error';
}
