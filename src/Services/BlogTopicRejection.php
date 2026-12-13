<?php
declare(strict_types=1);

namespace App\Services;

enum BlogTopicRejection: string
{
    case NoTopicChoice = 'Choose whether to show drafts without a topic.';
    case ConflictingFilters = 'Choose a named topic or drafts without a topic.';
    case TitleSearch = 'Use a single-line title search of up to 80 characters.';
    case DraftPage = 'Reopen the newest draft page.';
    case TopicLabel = 'Enter an exact topic of up to 80 bytes, without surrounding spaces or line breaks.';
    case TopicPage = 'Reopen the first topic page.';
    case ClearDestination = 'Leave the new topic empty when removing topics.';
    case TopicAction = 'Choose to assign or remove a topic.';
    case BatchSize = 'Choose between 1 and 20 saved drafts.';
    case DuplicateSelection = 'Choose each saved draft once.';
    case ConfirmReview = 'Review the exact topic changes and confirm their effects before continuing.';
    case ReviewHash = 'Review the topic changes again before confirming them.';
    case ReviewWebsite = 'This topic review belongs to another website.';
    case UnavailableDraft = 'One or more selected drafts are unavailable on this website.';
    case DraftVersion = 'A selected draft cannot receive another saved version.';
    case AlreadyAssigned = 'A selected draft already has that topic. Leave it unselected and review the other drafts.';
    case UnavailablePhoto = 'A selected draft has an unavailable photo. Review its editor before organizing it.';
    case PlanVersion = 'A selected time plan cannot receive another version. Review it individually.';
    case SessionExpired = 'Your session expired. Reopen topic organization to refresh it before making changes.';
}
