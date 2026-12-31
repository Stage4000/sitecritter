<?php

declare(strict_types=1);

namespace App\Services;

enum BuilderSectionConflictReason: string
{
    case PreviewSourceChanged = 'The saved section changed. Return to review its current saved version.';
    case DestinationChanged = 'The destination changed. Return to My sections and choose the page again.';
    case SavedPageChanged = 'The saved page changed. Keep the name and review its current section before saving.';
    case RenameRevisionChanged = 'The library entry changed. Compare its current name before trying again.';
    case DownloadEntryLimit = 'The section download exceeds the library limit. No partial file was returned.';
    case DownloadSizeLimit = 'The section download exceeds 6 MiB. No partial file was returned.';
    case SourceUnavailableAtPosition = 'This saved section changed. Choose it again from the saved page.';
    case CaptureSourceChanged = 'The saved section changed. Review it again.';
    case LibraryChoiceChanged = 'This library entry changed. Keep the page editor open and reload the section choice.';
    case RenameUnconfirmed = 'The library entry changed. No name change was confirmed.';
    case DeleteRevisionChanged = 'The library entry changed. Review it before deleting.';
    case DeleteUnconfirmed = 'The library entry changed. No deletion was confirmed.';
    case OperationAlreadyRecorded = 'This request already recorded a different library action. Check its receipt first.';
}
