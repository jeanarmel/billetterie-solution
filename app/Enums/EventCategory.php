<?php

namespace App\Enums;

enum EventCategory: string
{
    case Concert = 'concert';
    case Sport = 'sport';
    case Conference = 'conference';
    case Theatre = 'theatre';
    case Festival = 'festival';
}
