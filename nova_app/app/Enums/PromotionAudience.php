<?php

namespace App\Enums;

/** How a promotion's users were chosen when it was created. */
enum PromotionAudience: string
{
    case Random = 'random';
    case Selected = 'selected';
    case Segment = 'segment';
}
