<?php

namespace App\Modules\Learning\Enums;

enum LessonType: string
{
    case Text = 'text';
    case Video = 'video';
    case Quiz = 'quiz';
}
