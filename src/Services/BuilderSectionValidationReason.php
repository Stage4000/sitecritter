<?php
declare(strict_types=1);

namespace App\Services;

enum BuilderSectionValidationReason: string
{
    case PageTitleInvalid = 'Use a page title of 80 characters or fewer.';
    case SearchNameRequired = 'Use a section name search.';
    case ActionRequired = 'Choose a library action.';
    case ReferenceRequired = 'Use a valid saved section or page reference.';
    case OriginalFieldsRequired = 'Keep the original form and review its fields.';
    case SearchTooLong = 'Use a section search of 80 characters or fewer.';
    case ConfirmCapture = 'Confirm saving this reviewed section.';
    case SourceRequired = 'Choose a saved page section.';
    case LibraryAtCapacity = 'This website has 200 saved sections. Delete an unused library entry before saving another; page copies are unaffected.';
    case ConfirmDelete = 'Confirm deleting only this library entry. Existing page copies stay unchanged.';
    case SourceIsPrivate = 'Members-only pages cannot be saved into a reusable public section.';
    case SaveBlockEditorSource = 'Save this page with the block editor before choosing a reusable section.';
    case InvalidBlockFields = 'This section contains an invalid or unavailable photo, link, or field. Keep the editor open and review the saved page.';
    case SavedPhotoRemoved = 'A saved photo is no longer in this website’s Media library. Keep your choice and select another section.';
    case SavedPhotoUnavailable = 'A saved photo is unavailable. Keep the editor open and check this website’s Media library.';
    case NameRequired = 'Give the section a name of 1 to 100 characters.';
    case OperationKeyRequired = 'Keep the original form or open a fresh library action.';
    case SectionDigestRequired = 'Choose the saved section again.';
}
