<?php
declare(strict_types=1);

namespace App\Services;

enum BlogApprovalQueryRejection: string
{
    case State = 'Choose a recorded approval state.';
    case Title = 'Use a single-line title search of up to 80 characters.';
    case Topic = 'Use the exact saved topic, up to 80 bytes.';
    case Cursor = 'Reopen the first approval page.';
}
