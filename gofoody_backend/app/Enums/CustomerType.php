<?php

namespace App\Enums;

enum CustomerType: string
{
    use HasLabel;

    case Student = 'student';
    case Lecturer = 'lecturer';
    case Other = 'other';
}
