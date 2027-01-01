<?php

namespace App\Exceptions;

use App\Models\User;
use RuntimeException;
use Throwable;

final class AttendanceDuplicateRaceException extends RuntimeException
{
    public function __construct(public readonly User $student, Throwable $previous)
    {
        parent::__construct('Attendance was recorded by a concurrent request.', 0, $previous);
    }
}
