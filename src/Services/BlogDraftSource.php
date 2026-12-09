<?php

declare(strict_types=1);
namespace App\Services;

/** Portable authored values, with explicit media/restore limitations. */
final class BlogDraftSource
{
    /** @param array<mixed> $content */
    public static function render(array $content,int $revision):string
    {
        $saved=[];
        foreach(['title','slug','summary','body','seo_title','seo_description','author_name','category','alt_text','asset_id'] as $field) {
            if(!array_key_exists($field,$content))throw new \RuntimeException('Saved article source is unavailable.');
            $saved[$field]=$field==='body'?BlogArticleBody::normalize($content[$field]):$content[$field];
        }
        return json_encode(['schema'=>'sitecritter.article','version'=>1,'revision'=>$revision,'content'=>$saved,
            'image_files_included'=>false,'publication_state_included'=>false,
            'notice'=>'Saved authored source only. Photo identifiers are references for the original website. Image files, unsaved edits and live publication are not included. Open as a new private article draft. This is not a restore or backup format.'],
            JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
    }
}
