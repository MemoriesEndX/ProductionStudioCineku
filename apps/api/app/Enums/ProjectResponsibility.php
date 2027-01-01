<?php

namespace App\Enums;

enum ProjectResponsibility: string
{
    case LEAD = 'lead';
    case MANAGER = 'manager';
    case COORDINATOR = 'coordinator';
    case MEMBER = 'member';
    case OBSERVER = 'observer';
}
