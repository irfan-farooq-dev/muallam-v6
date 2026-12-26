<?php

namespace App\Enums\Course;

/**
 * A student's marks sheet by email: waiting to be sent, sent, or not sent after several tries.
 */
enum MarksEmailStatus: string
{
    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
}
