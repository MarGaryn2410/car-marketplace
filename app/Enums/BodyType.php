<?php

namespace App\Enums;

enum BodyType: string
{
    case Hatchback = 'hatchback';
    case Sedan = 'sedan';
    case Estate = 'estate';
    case Suv = 'suv';
    case Coupe = 'coupe';
    case Convertible = 'convertible';
    case Mpv = 'mpv';
    case Other = 'other';
}
