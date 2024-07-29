<?php

namespace App\Auth;

enum Role: string
{
    case Dispatcher = 'dispatcher';
    case Technician = 'technician';
}
