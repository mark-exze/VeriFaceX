<?php

namespace App\Enums;

enum AttendanceMethod: string
{
    case Barcode = 'barcode';
    case Face = 'face';
    case Manual = 'manual';
    case MultiVerification = 'multi_verification';
}
