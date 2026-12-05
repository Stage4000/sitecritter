<?php
declare(strict_types=1);
namespace App\Services;

use RuntimeException;

final class BlogDraftText
{
    /** @param array<mixed> $content The authorized saved revision, never submitted editor values. */
    public static function render(array $content, int $revision): string
    {
        $labels = ['title'=>'Title','summary'=>'Introduction','body'=>'Article text','author_name'=>'Author',
            'category'=>'Topic','slug'=>'Web address ending','alt_text'=>'Photo description',
            'seo_title'=>'Search title','seo_description'=>'Search description'];
        $sections = ['Saved Article text — version '.$revision,
            'Private saved text copy. Unsaved edits, image files and live publication state are not included.'];
        if(is_array($content['body']??null))$sections[]='Structured article text: ## section headings, ### subheadings, list markers and photo descriptions are retained below. Image files are not included.';
        foreach ($labels as $field=>$label) {
            $value = $field==='body'?BlogArticleBody::plainText($content['body']??null):($content[$field] ?? null);
            if (!is_string($value)) throw new RuntimeException('Saved article text is unavailable.');
            if ($value !== '' || $field === 'body') $sections[] = $label . "\n" . str_repeat('-', strlen($label)) . "\n" . $value;
        }
        return implode("\n\n", $sections) . "\n";
    }
}
