<?php

namespace App\Enums;

enum ProjectType: string
{
    case SHORT_FILM = 'short_film';
    case FEATURE_FILM = 'feature_film';
    case DOCUMENTARY = 'documentary';
    case COMMERCIAL = 'commercial';
    case MUSIC_VIDEO = 'music_video';
    case WEB_SERIES = 'web_series';
    case STUDENT_FILM = 'student_film';
    case OTHER = 'other';
}
