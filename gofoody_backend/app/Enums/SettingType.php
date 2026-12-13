<?php

namespace App\Enums;

enum SettingType: string
{
    case Int = 'int';
    case Decimal = 'decimal';
    case String = 'string';
    case Json = 'json';
    case Bool = 'bool';
}
