<?php

declare(strict_types=1);
namespace App\Services;
use App\Hosting\ApacheSiteConfig;
use DomainException;

/** Pure artifact rendering. Snapshot provenance and host activation are separate capabilities. */
final class BlogReleaseRenderer
{
    public const CHECKED_FORMAT = 2;
    public const TOPIC_ARCHIVE_FORMAT = 3;
    public const STRUCTURED_FORMAT = 4;
    public const MAX_ARTICLES = 100;

    private const LAYOUT_STYLES = '.blog-index{display:grid;gap:16px;margin:24px 0}'
        . '.blog-index article{min-width:0;margin:0;padding:16px;border:1px solid #d0d5dd;border-radius:12px}'
        . '.blog-index h2 a,.blog-topic-link,.blog-all-articles{display:inline-flex;min-height:44px;align-items:center;max-width:100%}'
        . '.blog-article-intro-feature img{width:100%;border-radius:12px}'
        . '@media(min-width:48rem){.blog-index-feature,.blog-article-intro-feature{display:grid;'
        . 'grid-template-columns:repeat(2,minmax(0,1fr));gap:24px;align-items:start}}';

    public static function hasArticleBody(mixed $body): bool
    {
        return BlogArticleBody::hasText($body);
    }

    /** Checked releases also own the media directory. Keep historical format 1 reproducible. */
    public const CHECKED_RESERVED_SLUGS = ['index', 'manifest', 'media'];

    public static function isReservedArticleSlug(string $slug, bool $checked = false): bool
    {
        return in_array($slug, $checked ? self::CHECKED_RESERVED_SLUGS : ['index', 'manifest'], true);
    }

    /**
     * @param array<mixed> $publication
     * @return array{layout:string,showDetails:bool,revision:int}|null
     */
    public static function approvedLayout(array $publication): ?array
    {
        if (!array_key_exists('layout', $publication)) {
            return null;
        }
        $layout = $publication['layout'];
        if (!is_array($layout) || count($layout) !== 3) {
            throw new DomainException('Invalid Blog layout snapshot.');
        }
        $variant = $layout['layout'] ?? null;
        if (!is_string($variant) || !BlogLayoutSnapshot::supported($variant)
            || !is_bool($layout['showDetails'] ?? null)
            || !is_int($layout['revision'] ?? null) || $layout['revision'] < 0) {
            throw new DomainException('Invalid Blog layout snapshot.');
        }
        return ['layout' => $variant, 'showDetails' => $layout['showDetails'], 'revision' => $layout['revision']];
    }

    /** @param array<mixed> $snapshot
     * @param array{customerId:int, origin:string, builderReleaseId:string}|null $delivery
     * @return array{releaseId:string,files:array<string,string>,manifest:array<string,array{sha256:string,size:int}>,manifestJson:string}
     */
    public function render(array $snapshot, ?array $delivery = null):array
    {
        $website = $this->map($snapshot['website'] ?? null);
        $websiteId = $this->id($website['id'] ?? null);
        $serviceId = $this->id($website['service_id'] ?? null);
        $publication=$this->map($snapshot['publication']??null);
        $layout = $delivery === null ? null : self::approvedLayout($publication);
        $magazine = ($layout['layout'] ?? null) === 'magazine';
        $chronicle = ($layout['layout'] ?? null) === 'chronicle';
        $lookbook = ($layout['layout'] ?? null) === 'lookbook';
        $newestFirst = $chronicle || $lookbook;
        if ($delivery === null) {
            $appearance = ['theme_revision' => $this->id($publication['theme_revision'] ?? null),
                'navigation_revision' => $this->id($publication['navigation_revision'] ?? null)];
        } else {
            $appearance = ['appearance' => $publication];
        }
        $theme = $this->map($publication['theme'] ?? null);
        $fromBuilder = $delivery !== null && ($theme['source'] ?? null) === 'builder';
        $name = $this->text($website['name'] ?? null, $fromBuilder ? 1020 : 200, true);
        $accent = $fromBuilder
            ? BuilderSiteSettings::accentColor($theme['accent'] ?? null)
            : $this->text($theme['accent'] ?? '#124a83', 7, true);
        if ($accent === null || (!$fromBuilder && !preg_match('/^#[0-9a-fA-F]{6}$/D', $accent))) {
            throw new DomainException('Invalid theme color.');
        }
        $accent = strtolower($accent);
        $footer = $this->text($theme['footer_text'] ?? '', $fromBuilder ? 524288 : 300);
        $nav=$publication['navigation']??null;if(!is_array($nav)||!array_is_list($nav)||count($nav)>20){throw new DomainException('Invalid navigation snapshot.');}$navigation=[];
        foreach($nav as $entry){$entry=$this->map($entry);$path=$this->text($entry['path']??null,200,true);if(!preg_match('~^/(?:[a-z0-9]+(?:-[a-z0-9]+)*/?)*$~D',$path)){throw new DomainException('Invalid navigation path.');}$navigation[]=['label'=>$this->text($entry['label']??null,80,true),'path'=>$path];}
        // All pages in a release share site chrome. Render it once while
        // preserving each article's own title, metadata, content and layout rules.
        $navigationHtml = '';
        foreach ($navigation as $link) {
            $navigationHtml .= '<a href="' . $this->e($link['path']) . '">' . $this->e($link['label']) . '</a>';
        }
        $header = '<header><p>' . $this->e($name) . '</p><nav aria-label="Website navigation">' . $navigationHtml . '</nav></header>';
        $footerHtml = '<footer>' . $this->e($footer) . '</footer>';
        $variantStyles = $magazine ? BlogMagazineLayout::styles() : '';
        if ($chronicle) {
            $chronicleStyles = file_get_contents(dirname(__DIR__, 2) . '/public/assets/blog-chronicle.css');
            if ($chronicleStyles === false || $chronicleStyles === '') {
                throw new DomainException('Chronicle stylesheet is unavailable.');
            }
            $variantStyles .= 'main{--blog-accent:' . $accent . '}' . $chronicleStyles;
        }
        if ($lookbook) {
            $variantStyles .= 'main{--blog-accent:' . $accent . '}' . BlogLookbookLayout::styles();
        }
        $renderPage = function (
            string $title, string $description, string $body, ?string $canonical,
            bool $withLayout, bool $structured = false, bool $related = false
        ) use ($accent, $header, $footerHtml, $variantStyles): string {
            $canonicalTag = $canonical === null ? '' : '<link rel="canonical" href="'.$this->e($canonical).'">';
            $layoutStyles = $withLayout ? self::LAYOUT_STYLES : '';
            $layoutStyles .= $variantStyles;
            if ($related) $layoutStyles .= '.blog-related{margin-block:2rem 1rem;padding:1rem 1.25rem;border:1px solid #d0d5dd;border-radius:12px}.blog-related h2{margin:0 0 .5rem;line-height:1.3}.blog-related ul{padding-inline-start:1.25rem;margin:.25rem 0}.blog-related li{padding:.16rem 0}.blog-related a{display:inline-flex;align-items:center;min-height:44px;max-width:100%}';
            if($structured)$layoutStyles.='.article-body-structured img{display:block;width:100%;max-width:100%;height:auto;max-height:576px;object-fit:contain}.article-body-structured figure{margin:24px 0}.article-body-structured figcaption{margin-top:8px;color:#40596b}.article-body-structured li{margin-block:8px}.article-body-structured :is(h2,h3){line-height:1.35}';
            return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$this->e($title).'</title><meta name="description" content="'.$this->e($description).'">'.$canonicalTag.'<style>body{font:18px/1.6 system-ui,sans-serif;color:#182230;background:#fff;overflow-wrap:anywhere;max-width:960px;margin:auto;padding:24px}a{color:#124a83}a:focus-visible{outline:3px solid #182230;outline-offset:3px}nav{display:flex;flex-wrap:wrap;gap:16px}nav a{display:inline-flex;min-height:44px;align-items:center}header{border-bottom:4px solid '.$accent.'}img{max-width:100%;height:auto;max-height:480px;object-fit:contain}.article-body{white-space:pre-wrap;overflow-wrap:anywhere}article{margin:32px 0}footer{margin-top:40px}'
                . $layoutStyles . '</style></head><body>' . $header . '<main>' . $body . '</main>' . $footerHtml . '</body></html>';
        };
        $prepared = $delivery !== null;
        $origin = $delivery['origin'] ?? null;
        if ($delivery !== null) {
            $host = parse_url($delivery['origin'], PHP_URL_HOST);
            if (!is_string($host) || $delivery['origin'] !== 'https://' . (new ApacheSiteConfig())->hostname($host)
                || $delivery['customerId'] < 1 || !preg_match('/^[a-f0-9]{64}$/D', $delivery['builderReleaseId'])) {
                throw new DomainException('Invalid prepared Blog release binding.');
            }
        }
        $prefix = $prepared ? 'blog/' : '';
        $selected=$this->article($snapshot['selected']??null,$websiteId,$serviceId,$prepared);$previous=$snapshot['published']??null;if(!is_array($previous)||!array_is_list($previous)||count($previous)>self::MAX_ARTICLES){throw new DomainException('Invalid published article snapshot.');}
        $articles=[];foreach($previous as $input){$article=$this->article($input,$websiteId,$serviceId,$prepared);if(isset($articles[$article['id']])){throw new DomainException('Duplicate article identity.');}$articles[$article['id']]=$article;}
        $articles[$selected['id']]=$selected;if(count($articles)>self::MAX_ARTICLES){throw new DomainException('Release exceeds article limit.');}ksort($articles,SORT_NUMERIC);
        $format = $prepared ? ($layout === null ? self::CHECKED_FORMAT : self::TOPIC_ARCHIVE_FORMAT) : 1;
        $structured=array_filter($articles,static fn(array $entry):bool=>is_array($entry['content']['body']))!==[];
        if($structured) {
            if(!$prepared || $layout===null)throw new DomainException('Structured articles require a checked Blog layout.');
            $format=self::STRUCTURED_FORMAT;
        }
        $topics = ($layout['showDetails'] ?? false) ? $this->topicInventory($articles) : [];
        $archiveCards = [];
        $slugs=[];$files=[];$bindings=[];$index='';
        foreach ($articles as $article) {
            $content = $article['content'];
            $slug = $content['slug'];
            if (isset($slugs[$slug]) || self::isReservedArticleSlug($slug, $prepared)) {
                throw new DomainException('Article paths collide.');
            }
            $slugs[$slug] = true;
            $title = $this->e($content['title']);
            $image = $article['media'] === null ? '' : '<img loading="lazy" src="' . $this->e($article['media']['path'])
                . '" alt="' . $this->e($content['alt_text']) . '">';
            $author = ($layout['showDetails'] ?? true) && $content['author_name'] !== ''
                ? '<p>By ' . $this->e($content['author_name']) . '</p>' : '';
            $topicPath = null;
            $topicDetails = '';
            if ($content['category'] !== '') {
                $label = $this->e($content['category']);
                if ($topics !== []) {
                    $topicPath = $this->topicPath($content['category']);
                    $topicDetails = '<p>Topic <a class="blog-topic-link" href="' . $this->e($topicPath) . '">' . $label . '</a></p>';
                } elseif ($layout === null) {
                    $topicDetails = '<p>Topic: ' . $label . '</p>';
                }
            }
            $heading = '<h1>' . $title . '</h1>' . $author . $topicDetails;
            $intro = ($layout['layout'] ?? null) === 'feature' && $image !== ''
                ? '<div class="blog-article-intro-feature"><div>' . $heading . '</div>' . $image . '</div>'
                : $heading . $image;
            if ($magazine) $intro = '<div class="blog-magazine-intro"><div>' . $heading . '</div>' . $image . '</div>';
            if ($chronicle) $intro = '<div class="blog-chronicle-intro"><div>' . $heading . '</div>' . $image . '</div>';
            if ($lookbook) $intro = '<div class="blog-lookbook-intro"><div>' . $heading . '</div>' . $image . '</div>';
            $summary = '<p>' . $this->e($content['summary']) . '</p>';
            $related = $topicPath === null || !isset($topics[$topicPath]) ? ''
                : $this->moreInTopic($topics[$topicPath], $articles, $article['id']);
            $articleClass = match (true) {
                $magazine => ' class="blog-article-magazine"',
                $chronicle => ' class="blog-article-chronicle"',
                $lookbook => ' class="blog-article-lookbook"',
                default => '',
            };
            $inlinePaths = [];
            foreach ($article['inline_media'] as $assetId => $inlineImage) {
                $inlinePaths[$assetId] = $inlineImage['path'];
            }
            $body = '<article' . $articleClass . '>' . $intro . $summary . '<div class="'.(is_array($content['body'])?'article-body-structured':'article-body').'">' . BlogArticleBody::html($content['body'], $inlinePaths, true)
                . '</div></article>' . $related . '<p><a href="/blog/">All articles</a></p>';
            $files[$prefix . $slug . '/index.html'] = $renderPage(
                $content['seo_title'] ?: $content['title'], $content['seo_description'] ?: $content['summary'],
                $body, $origin === null ? null : $origin . '/blog/' . $slug . '/', $layout !== null, is_array($content['body']), $related !== ''
            );
            $card = '<article><h2><a href="/blog/' . $slug . '/">' . $title . '</a></h2>'
                . $image . ($layout === null ? '' : $author);
            $cardSuffix = '';
            if ($magazine || $chronicle || $lookbook) {
                $cardImage = $article['media'] === null ? '' : '<img class="blog-card-photo" loading="lazy" decoding="async" width="640" height="480" src="'
                    . $this->e($article['media']['path']) . '" alt="' . $this->e($content['alt_text']) . '">';
                $cardClass = match (true) {
                    $chronicle => 'blog-chronicle-card',
                    $lookbook => 'blog-lookbook-card',
                    default => '',
                };
                $card = $cardClass === '' ? '<article>' : '<article class="' . $cardClass . ($cardImage === '' ? '' : ' has-photo') . '">';
                $card .= ($chronicle ? '' : $cardImage) . '<div class="blog-card-copy"><h2><a href="/blog/' . $slug . '/">' . $title . '</a></h2>' . $author;
                $cardSuffix = '</div>' . ($chronicle ? $cardImage : '');
            }
            $renderedCard = $card . ($layout === null ? '' : $topicDetails) . $summary . $cardSuffix . '</article>';
            // Keep manifest bindings in their original ascending order while
            // matching the newest-first Chronicle and Lookbook previews.
            $index = $newestFirst ? $renderedCard . $index : $index . $renderedCard;
            if ($topicPath !== null) {
                $archiveCard = $card . $summary . $cardSuffix . '</article>';
                $archiveCards[$topicPath] = $newestFirst ? $archiveCard . ($archiveCards[$topicPath] ?? '') : ($archiveCards[$topicPath] ?? '') . $archiveCard;
            }
            $entry=['article_id'=>$article['id'],'revision'=>$article['revision'],'media_sha256'=>$article['media']['sha256']??null];
            if($format===self::STRUCTURED_FORMAT)$entry['inline_media']=self::inlineDigests($article['inline_media']);
            $bindings[]=$entry;
        }
        $topicLinks = '';
        foreach ($topics as $path => $topic) {
            $label = $this->e($topic['label']);
            $topicLinks .= '<a href="/blog/topics/' . $this->e(substr($path, strlen('/blog/topics/'))) . '">' . $label . '</a>';
            $body = '<h1>' . $label . '</h1><p><a class="blog-all-articles" href="/blog/">All articles</a></p>'
                . $this->articleList($archiveCards[$path], $layout['layout'] ?? null);
            $files[ltrim($path, '/') . 'index.html'] = $renderPage(
                $topic['label'] . ' — ' . $name, 'Articles about ' . $topic['label'] . ' from ' . $name,
                $body, $origin === null ? null : $origin . $path, true
            );
        }
        $topicNav = $topicLinks === '' ? '' : '<nav aria-label="Topics">' . $topicLinks . '</nav>';
        $index = '<h1>Articles</h1>' . $topicNav . $this->articleList($index, $layout['layout'] ?? null);
        $files[$prefix . 'index.html'] = $renderPage(
            'Articles — ' . $name, 'Articles from ' . $name, $index,
            $origin === null ? null : $origin . '/blog/', $layout !== null
        );
        ksort($files, SORT_STRING);
        $manifest=[];$bytes=0;foreach($files as $path=>$content){$bytes+=strlen($content);if(strlen($content)>524288||$bytes>6291456){throw new DomainException('Rendered release exceeds size limit.');}$manifest[$path]=['sha256'=>hash('sha256',$content),'size'=>strlen($content)];}
        $metadata = ['format' => $format, 'website_id' => $websiteId, 'service_id' => $serviceId,
            'selected_article_id' => $selected['id'], 'selected_revision' => $selected['revision']];
        if ($delivery !== null) {
            $metadata += ['customer_id' => $delivery['customerId'], 'origin' => $delivery['origin'], 'builder_release_id' => $delivery['builderReleaseId']];
        }
        if (in_array($format,[self::TOPIC_ARCHIVE_FORMAT,self::STRUCTURED_FORMAT],true)) {
            $metadata['topics'] = $topics;
        }
        $manifestJson=json_encode($metadata + $appearance + ['articles'=>$bindings,'files'=>$manifest],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        return ['releaseId'=>hash('sha256',$manifestJson),'files'=>$files,'manifest'=>$manifest,'manifestJson'=>$manifestJson];
    }

    /**
     * @param array<mixed> $articles
     * @return array<string,array{label:string,article_ids:list<int>}>
     */
    public function topicInventory(array $articles): array
    {
        $topics = [];
        foreach (array_keys($articles) as $index) {
            $article = $this->map($articles[$index]);
            $content = $this->map($article['content'] ?? null);
            $label = $this->text($content['category'] ?? '', 80);
            if ($label === '') {
                continue;
            }
            $path = $this->topicPath($label);
            if (!isset($topics[$path])) {
                $topics[$path] = ['label' => $label, 'article_ids' => []];
            }
            if ($topics[$path]['label'] !== $label) {
                throw new DomainException('Blog topic paths collide.');
            }
            $topics[$path]['article_ids'][] = $this->id($article['id'] ?? null);
        }
        ksort($topics, SORT_STRING);
        foreach ($topics as &$topic) {
            sort($topic['article_ids'], SORT_NUMERIC);
        }
        unset($topic);
        return $topics;
    }

    /**
     * @param array{label:string,article_ids:list<int>} $topic
     * @param array<array-key,array<mixed>> $articles already validated checked release only
     */
    private function moreInTopic(array $topic, array $articles, int $articleId): string
    {
        $links = '';
        $count = 0;
        foreach ($topic['article_ids'] as $id) {
            if ($id === $articleId) {
                continue;
            }
            if (!is_array($articles[$id]['content'] ?? null)
                || !is_string($articles[$id]['content']['slug'] ?? null)
                || !is_string($articles[$id]['content']['title'] ?? null)) {
                throw new DomainException('Invalid approved related article.');
            }
            $content = $articles[$id]['content'];
            $links .= '<li><a href="/blog/' . $this->e($content['slug']) . '/">' . $this->e($content['title']) . '</a></li>';
            if (++$count === 3) {
                break;
            }
        }
        if ($links === '') {
            return '';
        }
        return '<section class="blog-related" aria-labelledby="blog-related-heading"><h2 id="blog-related-heading">More in '
            . $this->e($topic['label']) . '</h2><ul>' . $links . '</ul></section>';
    }

    private function topicPath(string $label): string
    {
        $stem = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($label)), '-');
        $stem = rtrim(substr($stem, 0, 40), '-');
        return '/blog/topics/' . ($stem === '' ? 'topic' : $stem) . '-' . hash('sha256', $label) . '/';
    }

    private function articleList(string $cards, ?string $layout): string
    {
        if ($layout === null) {
            return $cards;
        }
        $class = match ($layout) {
            'feature' => 'blog-index blog-index-feature',
            'magazine' => 'blog-index blog-index-magazine',
            'chronicle' => 'blog-index blog-index-chronicle',
            'lookbook' => 'blog-index blog-index-lookbook',
            default => 'blog-index',
        };
        return '<div class="' . $class . '">' . $cards . '</div>';
    }
    /**
     * @return array{
     *   id:int, revision:int,
     *   content:array{title:string,slug:string,summary:string,author_name:string,category:string,alt_text:string,seo_title:string,seo_description:string,body:string|array{format:int,blocks:list<array<string,mixed>>}},
     *   media:array{path:string,sha256:string}|null,
     *   inline_media:array<int,array{path:string,sha256:string}>
     * }
     */
    private function article(mixed $input,int $website,int $service,bool $prepared):array
    {
        $a=$this->map($input);$id=$this->id($a['id']??null);$revision=$this->id($a['revision']??null);if($this->id($a['website_id']??null)!==$website){throw new DomainException('Article belongs to another website.');}$inputContent=$this->map($a['content']??null);
        $content = [
            'title' => $this->text($inputContent['title'] ?? '', 200, true),
            'slug' => $this->text($inputContent['slug'] ?? '', 150, true),
            'summary' => $this->text($inputContent['summary'] ?? '', 500),
            'author_name' => $this->text($inputContent['author_name'] ?? '', 120),
            'category' => $this->text($inputContent['category'] ?? '', 80),
            'alt_text' => $this->text($inputContent['alt_text'] ?? '', 255),
            'seo_title' => $this->text($inputContent['seo_title'] ?? '', 200),
            'seo_description' => $this->text($inputContent['seo_description'] ?? '', 500),
        ];
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$content['slug'])){throw new DomainException('Invalid article path.');}
        $content['body']=BlogArticleBody::normalize($inputContent['body']??'');
        if (!self::hasArticleBody($content['body'])) { throw new DomainException('An article body is required.'); }
        $asset=$inputContent['asset_id']??null;$media=$a['media']??null;
        if($asset!==null){$asset=$this->id($asset);$media=$this->map($media);if($this->id($media['asset_id']??null)!==$asset||$this->id($media['website_id']??null)!==$website||$this->id($media['service_id']??null)!==$service){throw new DomainException('Media snapshot binding does not match.');}
            $path=$this->text($media['path']??null,255,true);$sha=$this->text($media['sha256']??null,64,true);
            $pattern = $prepared ? '~^/blog/media/'.$sha.'\.(?:png|jpg|gif|webp)$~D' : '~^/uploads/service-'.$service.'/[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)$~D';
            if (!preg_match('/^[a-f0-9]{64}$/D',$sha) || !preg_match($pattern,$path)) {throw new DomainException('Invalid media snapshot.');}
            $media=['path'=>$path,'sha256'=>$sha];
        }elseif($media!==null){throw new DomainException('Unbound media snapshot.');}
        $inline=[];$expected=BlogArticleBody::imageIds($content['body']);sort($expected,SORT_NUMERIC);
        $rows=$a['inline_media']??[];
        if(!is_array($rows)||!array_is_list($rows)||count($rows)!==count($expected))throw new DomainException('Inline media inventory is invalid.');
        foreach($rows as $image) {
            $image=$this->map($image);$imageId=$this->id($image['asset_id']??null);
            if(!in_array($imageId,$expected,true)||isset($inline[$imageId])||($image['website_id']??null)!==$website||($image['service_id']??null)!==$service
                ||!is_string($image['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$image['sha256'])||!is_string($image['path']??null)
                ||!preg_match('~^/blog/media/'.$image['sha256'].'\.(?:png|jpg|gif|webp)$~D',$image['path']))throw new DomainException('Inline media snapshot binding does not match.');
            $inline[$imageId]=['path'=>$image['path'],'sha256'=>$image['sha256']];
        }
        ksort($inline,SORT_NUMERIC);
        return ['id'=>$id,'revision'=>$revision,'content'=>$content,'media'=>$media,'inline_media'=>$inline];
    }
    /** @param array<int,array{path:string,sha256:string}> $images
     * @return list<array{asset_id:int,sha256:string}> */
    public static function inlineDigests(array $images):array
    {
        $result=[];foreach($images as $id=>$image)$result[]=['asset_id'=>$id,'sha256'=>$image['sha256']];return $result;
    }
    private function id(mixed $value):int{if(!is_int($value)||$value<1){throw new DomainException('Invalid snapshot identifier.');}return $value;}
    /** @return array<mixed> */
    private function map(mixed $value):array{if(!is_array($value)){throw new DomainException('Invalid snapshot structure.');}return $value;}
    private function text(mixed $value,int $limit,bool $required=false):string{if(!is_string($value)||strlen($value)>$limit||preg_match('//u',$value)!==1||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)||($required&&trim($value)==='')){throw new DomainException('Invalid snapshot text.');}return $value;}
    private function e(string $value):string{return htmlspecialchars($value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
}
