<?php

declare(strict_types=1);

namespace App\Services;

use DomainException;
use JsonException;

/**
 * Versioned authored article content. Never accepts HTML or resolves remote media.
 *
 * @phpstan-type ArticleBlock array{type:'paragraph',text:string}|array{type:'heading',level:2|3,text:string}|array{type:'list',ordered:bool,items:list<string>}|array{type:'image',asset_id:positive-int,alt_text:string,caption:string}
 * @psalm-type ArticleBlock = array{type:'paragraph',text:string}|array{type:'heading',level:2|3,text:string}|array{type:'list',ordered:bool,items:list<string>}|array{type:'image',asset_id:positive-int,alt_text:string,caption:string}
 * @phpstan-type ArticleDocument array{format:1,blocks:list<ArticleBlock>}
 * @psalm-type ArticleDocument = array{format:1,blocks:list<ArticleBlock>}
 */
final class BlogArticleBody
{
    public const MAX_BYTES = 50000;
    public const MAX_BLOCKS = 30;
    public const MAX_IMAGES = 8;
    public const MAX_ITEMS = 100;
    public const MAX_TRANSPORT = 131072;

    /** @return string|ArticleDocument */
    public static function normalize(mixed $body): string|array
    {
        if (is_string($body)) {
            return self::text($body, self::MAX_BYTES);
        }
        if (!is_array($body) || count($body) !== 2 || ($body['format'] ?? null) !== 1
            || !is_array($body['blocks'] ?? null) || !array_is_list($body['blocks']) || count($body['blocks']) > self::MAX_BLOCKS) {
            throw new BlogDraftValidation('This article body could not be verified. Keep your text and reopen the saved draft.');
        }
        $blocks = []; $photos = 0; $items = 0;
        foreach ($body['blocks'] as $block) {
            if (!is_array($block) || !is_string($block['type'] ?? null)) {
                throw new BlogDraftValidation('Choose a supported article section.');
            }
            $type = $block['type'];
            if ($type === 'paragraph') {
                self::keys($block, ['type','text']);
                $blocks[] = ['type'=>'paragraph','text'=>self::text($block['text'], self::MAX_BYTES)];
            } elseif ($type === 'heading') {
                self::keys($block, ['type','level','text']);
                if (!in_array($block['level'], [2,3], true)) throw new BlogDraftValidation('Choose a section heading or subheading.');
                $blocks[] = ['type'=>'heading','level'=>$block['level'],'text'=>self::text($block['text'], 300, false)];
            } elseif ($type === 'list') {
                self::keys($block, ['type','ordered','items']);
                if (!is_bool($block['ordered']) || !is_array($block['items']) || !array_is_list($block['items']) || count($block['items']) > 20) {
                    throw new BlogDraftValidation('Use up to 20 items in one article list.');
                }
                $values = [];
                foreach ($block['items'] as $item) { $values[] = self::text($item, 2000, false); ++$items; }
                $blocks[] = ['type'=>'list','ordered'=>$block['ordered'],'items'=>$values];
            } elseif ($type === 'image') {
                self::keys($block, ['type','asset_id','alt_text','caption']);
                if (!is_int($block['asset_id']) || $block['asset_id'] < 1) throw new BlogDraftValidation('Choose an inline photo from this website.');
                ++$photos;
                $blocks[] = ['type'=>'image','asset_id'=>$block['asset_id'],'alt_text'=>self::text($block['alt_text'],255,false),
                    'caption'=>self::text($block['caption'],500)];
            } else { throw new BlogDraftValidation('Choose a supported article section.'); }
        }
        if ($photos > self::MAX_IMAGES || $items > self::MAX_ITEMS) {
            throw new BlogDraftValidation('Use at most eight inline photos and 100 list items across the whole article.');
        }
        $document = ['format'=>1,'blocks'=>$blocks];
        if (strlen(self::json($document)) > self::MAX_BYTES || strlen(self::plainTextUnchecked($document)) > self::MAX_BYTES) {
            throw new BlogDraftValidation('All article sections share one 50,000-byte limit, including text, lists, photo descriptions and structure. Shorten the body before saving.');
        }
        return $document;
    }

    /** Decode native fields without treating a plain-text JSON example as a document.
     * @param array<mixed> $input
     * @return string|ArticleDocument
     */
    public static function fromInput(array $input): string|array
    {
        $mode = $input['body_mode'] ?? 'plain';
        if ($mode === 'plain') {
            $text=$input['body']??'';
            if(!is_string($text))throw new BlogDraftValidation('Plain article text must be a single text value. Choose Write with sections to compose a structured body.');
            return self::normalize($text);
        }
        if ($mode !== 'structured') throw new BlogDraftValidation('Choose a supported article writing mode.');
        $rows = $input['body_blocks'] ?? [];
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > self::MAX_BLOCKS || strlen(self::json($rows)) > self::MAX_TRANSPORT) {
            throw new BlogDraftValidation('The article body is too large or could not be retained. Keep the original tab or use your browser Back button to recover it.');
        }
        $blocks = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_string($row['type'] ?? null)) throw new BlogDraftValidation('Choose a supported article section.');
            $type = $row['type'];
            if ($type === 'paragraph') $blocks[] = ['type'=>'paragraph','text'=>$row['text'] ?? ''];
            elseif ($type === 'h2' || $type === 'h3') $blocks[] = ['type'=>'heading','level'=>$type==='h2'?2:3,'text'=>$row['text'] ?? ''];
            elseif ($type === 'ul' || $type === 'ol') {
                $text = self::text($row['text'] ?? '', self::MAX_BYTES);
                $list = $text === '' ? [] : explode("\n", str_replace(["\r\n","\r"],"\n",$text));
                $blocks[] = ['type'=>'list','ordered'=>$type==='ol','items'=>$list];
            } elseif ($type === 'image') {
                $id = $row['asset_id'] ?? null;
                if ((!is_int($id) && !is_string($id)) || preg_match('/\A[1-9][0-9]*\z/D',(string)$id)!==1
                    || ($id = filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])) === false) {
                    throw new BlogDraftValidation('Choose an inline photo from this website.');
                }
                $blocks[] = ['type'=>'image','asset_id'=>$id,'alt_text'=>$row['alt_text'] ?? '', 'caption'=>$row['caption'] ?? ''];
            } else { throw new BlogDraftValidation('Choose a supported article section.'); }
        }
        return self::normalize(['format'=>1,'blocks'=>$blocks]);
    }

    /** @return list<int> */
    public static function imageIds(mixed $body): array
    {
        $body = self::normalize($body); $ids = [];
        if (is_array($body)) foreach ($body['blocks'] as $block) if ($block['type']==='image') $ids[]=$block['asset_id'];
        return array_values(array_unique($ids));
    }

    public static function hasText(mixed $body): bool
    {
        $body = self::normalize($body);
        if (is_string($body)) return trim($body) !== '';
        foreach ($body['blocks'] as $block) {
            if (($block['type']==='paragraph' || $block['type']==='heading') && trim($block['text'])!=='') return true;
            if ($block['type']==='list' && array_filter($block['items'],static fn(string $item):bool=>trim($item)!=='')!==[]) return true;
        }
        return false;
    }

    public static function plainText(mixed $body): string
    {
        return self::plainTextUnchecked(self::normalize($body));
    }

    /** @param string|ArticleDocument $body */
    private static function plainTextUnchecked(string|array $body): string
    {
        if (is_string($body)) return $body;
        $parts = [];
        foreach ($body['blocks'] as $block) {
            if ($block['type']==='paragraph') $parts[]=$block['text'];
            elseif ($block['type']==='heading') $parts[]=str_repeat('#',$block['level']).' '.$block['text'];
            elseif ($block['type']==='list') {
                $lines=[];foreach ($block['items'] as $index=>$text) $lines[]=($block['ordered']?($index+1).'. ':'- ').str_replace("\n","\n  ",$text);
                $parts[]=implode("\n",$lines);
            } else $parts[]='[Photo description: '.$block['alt_text'].']'.($block['caption']!==''?"\nCaption: ".$block['caption']:'');
        }
        return implode("\n\n",$parts);
    }

    /** Trusted image map is resolved by the scoped service or immutable release validator.
     * @param array<int,string> $photos
     */
    public static function html(mixed $body, array $photos = [], bool $requiredPhotos = false): string
    {
        $body=self::normalize($body);if(is_string($body))return self::e($body);
        $html='';
        foreach ($body['blocks'] as $block) {
            if ($block['type']==='paragraph') $html.='<p>'.nl2br(self::e($block['text']),false).'</p>';
            elseif ($block['type']==='heading') $html.='<h'.$block['level'].'>'.self::e($block['text']).'</h'.$block['level'].'>';
            elseif ($block['type']==='list') {
                $tag=$block['ordered']?'ol':'ul';$html.='<'.$tag.'>';
                foreach($block['items'] as $item)$html.='<li>'.nl2br(self::e($item),false).'</li>';
                $html.='</'.$tag.'>';
            } else {
                $path=$photos[$block['asset_id']]??null;
                if(!is_string($path) || !preg_match('~\A(?:/uploads/service-[1-9][0-9]*/[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)|/blog/media/[a-f0-9]{64}\.(?:png|jpg|gif|webp)|/services/[1-9][0-9]*/articles/[1-9][0-9]*/release\?preview_release=[a-f0-9]{64}&photo=[a-f0-9]{64}\.(?:png|jpg|gif|webp)&revision=[1-9][0-9]*(?:&previous=[a-f0-9]{64})?)\z~Di',$path)) {
                    if($requiredPhotos)throw new DomainException('The approved inline photo is unavailable.');
                    $html.='<figure><p class="article-inline-unavailable">Photo unavailable on this website. Description: '.self::e($block['alt_text']).'</p>';
                } else $html.='<figure><img loading="lazy" src="'.self::e($path).'" alt="'.self::e($block['alt_text']).'">';
                if($block['caption']!=='')$html.='<figcaption>'.nl2br(self::e($block['caption']),false).'</figcaption>';
                $html.='</figure>';
            }
        }
        return $html;
    }

    /** @return list<array<string,string>> */
    public static function editorRows(mixed $body): array
    {
        $body=self::normalize($body);if(is_string($body))return [['type'=>'paragraph','text'=>$body]];
        $rows=[];
        foreach($body['blocks'] as $block) {
            if($block['type']==='image')$rows[]=['type'=>'image','asset_id'=>(string)$block['asset_id'],'alt_text'=>$block['alt_text'],'caption'=>$block['caption']];
            elseif($block['type']==='heading')$rows[]=['type'=>'h'.$block['level'],'text'=>$block['text']];
            elseif($block['type']==='list')$rows[]=['type'=>$block['ordered']?'ol':'ul','text'=>implode("\n",$block['items'])];
            else $rows[]=['type'=>'paragraph','text'=>$block['text']];
        }
        return $rows;
    }

    public static function json(mixed $value): string
    {
        try {return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);}
        catch(JsonException $error) {throw new BlogDraftValidation('The article body contains text that could not be read.',0,$error);}
    }

    /** @param array<mixed> $row
     * @param list<string> $keys */
    private static function keys(array $row,array $keys):void
    {
        if(count($row)!==count($keys) || array_diff(array_keys($row),$keys)!==[])throw new BlogDraftValidation('This article section contains unsupported fields.');
    }
    private static function text(mixed $value,int $limit,bool $multiline=true):string
    {
        if(!is_string($value) || strlen($value)>$limit || !mb_check_encoding($value,'UTF-8')
            || preg_match($multiline?'/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/':'/[\x00-\x1F\x7F]/',$value)) {
            throw new BlogDraftValidation('Check the text and byte limits in this article section.');
        }
        return $value;
    }
    private static function e(string $value):string {return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
}
