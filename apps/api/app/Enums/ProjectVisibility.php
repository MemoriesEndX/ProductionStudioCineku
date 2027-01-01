<?php

namespace App\Enums;

enum ProjectVisibility: string
{
    case WORKSPACE = 'workspace';
    case RESTRICTED = 'restricted';
}
