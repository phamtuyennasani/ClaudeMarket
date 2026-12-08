<?php

namespace App\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case WholesaleStaff = 'wholesale_staff';
    case StallStaff = 'stall_staff';
}
