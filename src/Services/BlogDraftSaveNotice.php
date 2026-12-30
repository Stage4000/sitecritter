<?php
declare(strict_types=1);

namespace App\Services;

final class BlogDraftSaveNotice
{
    public static function label(string $field): string
    {
        return match ($field) {
            'title' => 'Article title',
            'slug' => 'Article web address',
            'summary' => 'Short introduction',
            'seo_title' => 'Search title',
            'seo_description' => 'Search description',
            'author_name' => 'Author name',
            'category' => 'Topic',
            'alt_text' => 'Photo description',
            default => 'Article text',
        };
    }

    public static function forValidation(BlogDraftValidation $error): string
    {
        return match ($error->getMessage()) {
            BlogDraftValidation::INVALID_TEXT => BlogDraftValidation::INVALID_TEXT,
            'Enter an article title.' => 'Enter an article title.',
            BlogDraftValidation::ADDRESS => BlogDraftValidation::ADDRESS,
            'Choose a valid photo.' => 'Choose a valid photo.',
            'Keep every section by reopening this article in its structured editor. An older plain-text form cannot replace it.' => 'Keep every section by reopening this article in its structured editor. An older plain-text form cannot replace it.',
            'Choose a photo from this website. A saved article photo may no longer be available.' => 'Choose a photo from this website. A saved article photo may no longer be available.',
            'An inline photo is unavailable or invalid. Keep its description and choose another photo from this website.' => 'An inline photo is unavailable or invalid. Keep its description and choose another photo from this website.',
            'This article body could not be verified. Keep your text and reopen the saved draft.' => 'This article body could not be verified. Keep your text and reopen the saved draft.',
            'Choose a supported article section.' => 'Choose a supported article section.',
            'Choose a section heading or subheading.' => 'Choose a section heading or subheading.',
            'Use up to 20 items in one article list.' => 'Use up to 20 items in one article list.',
            'Choose an inline photo from this website.' => 'Choose an inline photo from this website.',
            'Use at most eight inline photos and 100 list items across the whole article.' => 'Use at most eight inline photos and 100 list items across the whole article.',
            'All article sections share one 50,000-byte limit, including text, lists, photo descriptions and structure. Shorten the body before saving.' => 'All article sections share one 50,000-byte limit, including text, lists, photo descriptions and structure. Shorten the body before saving.',
            'Plain article text must be a single text value. Choose Write with sections to compose a structured body.' => 'Plain article text must be a single text value. Choose Write with sections to compose a structured body.',
            'Choose a supported article writing mode.' => 'Choose a supported article writing mode.',
            'The article body is too large or could not be retained. Keep the original tab or use your browser Back button to recover it.' => 'The article body is too large or could not be retained. Keep the original tab or use your browser Back button to recover it.',
            'The article body contains text that could not be read.' => 'The article body contains text that could not be read.',
            'This article section contains unsupported fields.' => 'This article section contains unsupported fields.',
            'Check the text and byte limits in this article section.' => 'Check the text and byte limits in this article section.',
            'The body is too large or could not be retained. Keep the original tab or use browser Back to recover it.' => 'The body is too large or could not be retained. Keep the original tab or use browser Back to recover it.',
            'The article sections could not be read. Keep the original tab and compare a fresh saved copy.' => 'The article sections could not be read. Keep the original tab and compare a fresh saved copy.',
            'The article sections contain text that could not be retained.' => 'The article sections contain text that could not be retained.',
            'The article section fields could not be verified.' => 'The article section fields could not be verified.',
            'This body already uses sections.' => 'This body already uses sections.',
            'Reopen the structured body before composing.' => 'Reopen the structured body before composing.',
            'Choose Write with sections first.' => 'Choose Write with sections first.',
            'There is no removed section to restore.' => 'There is no removed section to restore.',
            'Remove another section before undoing: this body already has 30 sections.' => 'Remove another section before undoing: this body already has 30 sections.',
            'Use no more than 30 sections in this article. Your existing text is kept.' => 'Use no more than 30 sections in this article. Your existing text is kept.',
            'That section changed. Review the retained body before rearranging.' => 'That section changed. Review the retained body before rearranging.',
            'That section is already at the edge of the article.' => 'That section is already at the edge of the article.',
            'Choose an article section action.' => 'Choose an article section action.',
            'The removed section could not be retained safely.' => 'The removed section could not be retained safely.',
            'The removed section could not be read.' => 'The removed section could not be read.',
            'The removed section reference could not be read.' => 'The removed section reference could not be read.',
            default => 'The draft was not saved. Check the title, web address, body and photo. Your edits are still available.',
        };
    }
}
