<?php

namespace App\Enums;

enum IssueCategory: string
{
    case Plumbing = 'Plumbing';
    case Electrical = 'Electrical';
    case Security = 'Security';
    case Cleanliness = 'Cleanliness';
    case Structural = 'Structural';
    case TenantComplaint = 'Tenant complaint';
}
