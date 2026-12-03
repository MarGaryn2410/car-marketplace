<?php

namespace App\Enums;

enum ListingStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Sold = 'sold';
    case Withdrawn = 'withdrawn';
    case Hidden = 'hidden';
}
