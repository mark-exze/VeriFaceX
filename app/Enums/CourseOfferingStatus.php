<?php

namespace App\Enums;

enum CourseOfferingStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
