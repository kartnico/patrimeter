<?php

declare(strict_types=1);

namespace Patrimeter\Domain;

/** Ways to say when a reminder comes (ReminderRhythm). */
enum ReminderKind: string
{
    /** On a date of every month: the 25th, the last day. */
    case Date = 'date';
    /** Once a month, on a weekday: the first Monday, the last Friday. */
    case Weekday = 'weekday';
    /** On a weekday of every week. */
    case Week = 'week';
}
