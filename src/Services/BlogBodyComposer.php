<?php

declare(strict_types=1);
namespace App\Services;

/** Request-local native composition. Never creates a revision or stores a draft in a session. */
final class BlogBodyComposer
{
    /** Retain correctable text without pretending it is a valid saved document.
     * @return list<array<string,string>> */
    public static function rows(mixed $rows):array
    {
        if(!is_array($rows)||!array_is_list($rows)||count($rows)>BlogArticleBody::MAX_BLOCKS||strlen(BlogArticleBody::json($rows))>BlogArticleBody::MAX_TRANSPORT) {
            throw new BlogDraftValidation('The body is too large or could not be retained. Keep the original tab or use browser Back to recover it.');
        }
        $retained=[];
        foreach($rows as $row) {
            if(!is_array($row)||!in_array($row['type']??null,['paragraph','h2','h3','ul','ol','image'],true))throw new BlogDraftValidation('The article sections could not be read. Keep the original tab and compare a fresh saved copy.');
            $fields=$row['type']==='image'?['type','asset_id','alt_text','caption']:['type','text'];$value=[];
            foreach($fields as $field) {
                $text=$row[$field]??'';
                if(!is_string($text)||!mb_check_encoding($text,'UTF-8')||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text))throw new BlogDraftValidation('The article sections contain text that could not be retained.');
                $value[$field]=$text;
            }
            if(array_diff(array_keys($row),$fields)!==[])throw new BlogDraftValidation('The article section fields could not be verified.');
            $retained[]=$value;
        }
        return $retained;
    }

    /** @param array<mixed> $input
     * @return array{body_mode:string,body_blocks:list<array<string,string>>,body_undo:string} */
    public static function compose(array $input,string $action):array
    {
        $undo=self::undo($input['body_undo']??'');
        if($action==='convert') {
            if(($input['body_mode']??'plain')!=='plain')throw new BlogDraftValidation('This body already uses sections.');
            $body=BlogArticleBody::normalize($input['body']??'');
            if(!is_string($body))throw new BlogDraftValidation('Reopen the structured body before composing.');
            $rows=[['type'=>'paragraph','text'=>$body]];$undo='';
        } else {
            if(($input['body_mode']??null)!=='structured')throw new BlogDraftValidation('Choose Write with sections first.');
            $rows=self::rows($input['body_blocks']??[]);
            if($action==='photos') { /* Refresh owned media choices while retaining the original revision and all fields. */ }
            elseif($action==='undo') {
                if($undo==='')throw new BlogDraftValidation('There is no removed section to restore.');
                if(count($rows)>=BlogArticleBody::MAX_BLOCKS)throw new BlogDraftValidation('Remove another section before undoing: this body already has 30 sections.');
                $saved=json_decode($undo,true,8,JSON_THROW_ON_ERROR);array_splice($rows,min($saved['position'],count($rows)),0,[$saved['row']]);$undo='';
            } elseif(preg_match('/\Aadd:(paragraph|h2|h3|ul|ol|image)\z/D',$action,$match)) {
                if(count($rows)>=BlogArticleBody::MAX_BLOCKS)throw new BlogDraftValidation('Use no more than 30 sections in this article. Your existing text is kept.');
                $rows[]=$match[1]==='image'?['type'=>'image','asset_id'=>'','alt_text'=>'','caption'=>'']:['type'=>$match[1],'text'=>''];
            } elseif(preg_match('/\A(up|down|remove):([0-9]{1,2})\z/D',$action,$match)) {
                $index=(int)$match[2];if(!isset($rows[$index]))throw new BlogDraftValidation('That section changed. Review the retained body before rearranging.');
                if($match[1]==='remove') {$undo=BlogArticleBody::json(['position'=>$index,'row'=>$rows[$index]]);array_splice($rows,$index,1);}
                else {
                    $destination=$index+($match[1]==='up'?-1:1);
                    if(!isset($rows[$destination]))throw new BlogDraftValidation('That section is already at the edge of the article.');
                    [$rows[$index],$rows[$destination]]=[$rows[$destination],$rows[$index]];
                }
            } else {throw new BlogDraftValidation('Choose an article section action.');}
        }
        self::rows($rows);
        return ['body_mode'=>'structured','body_blocks'=>$rows,'body_undo'=>$undo];
    }

    public static function undo(mixed $raw):string
    {
        if($raw==='')return '';
        if(!is_string($raw)||strlen($raw)>BlogArticleBody::MAX_TRANSPORT)throw new BlogDraftValidation('The removed section could not be retained safely.');
        try {$value=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(\JsonException $error){throw new BlogDraftValidation('The removed section could not be read.',0,$error);}
        if(!is_array($value)||count($value)!==2||!is_int($value['position']??null)||$value['position']<0||$value['position']>=BlogArticleBody::MAX_BLOCKS||!is_array($value['row']??null))throw new BlogDraftValidation('The removed section reference could not be read.');
        self::rows([$value['row']]);return BlogArticleBody::json($value);
    }
}
