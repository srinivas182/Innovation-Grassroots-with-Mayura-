<?php

namespace App\Modules\Ventures\Enums;

enum VentureStage: string
{
    case Idea = 'idea';
    case Prototype = 'prototype';
    case Pilot = 'pilot';
    case Raise = 'raise';
}
