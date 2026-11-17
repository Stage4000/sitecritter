<?php
declare(strict_types=1);
namespace App\Services;
use App\Application;
use DomainException;
use PDO;
use RuntimeException;

final class BlogService
{
    public function __construct(private readonly Application $app) {}
    /** @return array<mixed> */
    public function workspace(int $customerId,int $serviceId,?int $articleId=null,?int $before=null,bool $includeLayout=false,?string $topic=null,bool $includeTopics=false):array
    {
        $site=$this->owned($customerId,$serviceId);
        if(($articleId!==null && $articleId<1)||($before!==null && $before<1)){throw new DomainException('Invalid article.');}
        $params=['website'=>(int)$site['id']];$where='';if($before!==null){$where=' AND a.id<:before';$params['before']=$before;}
        if ($topic !== null) {
            if ($topic === '' || $topic !== trim($topic) || strlen($topic) > 80 || preg_match('//u', $topic) !== 1
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $topic)
            ) {
                throw new DomainException('Invalid topic.');
            }
            $category = "JSON_EXTRACT(r.content_json, '$.category')";
            if ($this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
                $category = "JSON_UNQUOTE($category)";
            }
            // Match the exact saved bytes regardless of the database collation.
            $where .= " AND HEX($category) = :topic";
            $params['topic'] = strtoupper(bin2hex($topic));
        }
        $rows=$this->rows('SELECT a.id,a.revision,a.updated_at,r.content_json FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:website'.$where.' ORDER BY a.id DESC LIMIT 26',$params);
        $more=count($rows)>25;$rows=array_slice($rows,0,25);$articles=[];
        foreach ($rows as $row) {
            $content = $this->decode((string) $row['content_json']);
            $articleSummary = ['id' => (int) $row['id'], 'title' => $content['title'], 'updated_at' => $row['updated_at']];
            if ($includeLayout) {
                $articleSummary += ['summary' => $content['summary'], 'author_name' => $content['author_name'], 'category' => $content['category']];
            } elseif ($includeTopics) {
                $articleSummary['category'] = $content['category'];
            }
            $articles[] = $articleSummary;
        }
        $article=null;$revisions=[];$selected=null;$assets=$this->assets((int)$site['id'],$serviceId);
        if($articleId!==null){
            $row=$this->rows('SELECT a.id,a.revision,r.content_json FROM website_articles a INNER JOIN website_article_revisions r ON r.article_id=a.id AND r.revision=a.revision WHERE a.website_id=:website AND a.id=:article',['website'=>(int)$site['id'],'article'=>$articleId])[0]??null;
            if(!$row){throw new DomainException('Article unavailable.');}
            $content=$this->decode((string)$row['content_json']);$article=['id'=>$articleId,'revision'=>(int)$row['revision'],'content'=>$content];
            $revisions=$this->rows('SELECT revision,created_at FROM website_article_revisions WHERE article_id=:id ORDER BY revision DESC LIMIT 50',['id'=>$articleId]);
            foreach($assets as $asset){if($asset['id']===$content['asset_id']){$selected=['public_path'=>$asset['public_path'],'alt_text'=>$content['alt_text']];}}
        }
        $workspace = ['service'=>['id'=>$serviceId,'name'=>$site['service_name']],'website'=>['id'=>(int)$site['id'],'name'=>$site['name'],'theme_json'=>$site['theme_json']], 'canEdit'=>true,'articles'=>$articles,'article'=>$article,'assets'=>array_map(static fn(array $a):array=>['id'=>$a['id'],'original_name'=>$a['original_name']],$assets),'revisions'=>$revisions,'nextBefore'=>$more?(int)$articles[count($articles)-1]['id']:null,'selectedAsset'=>$selected];
        if ($includeLayout) {
            $workspace['blogLayout'] = $this->currentLayout((int) $site['id']);
            $theme = (new BuilderSiteSettings())->hydrate($site['theme_json']);
            $accent = (string) $theme['accent'];
            $workspace['blogAccent'] = preg_match('/^#[0-9a-fA-F]{6}$/D', $accent) ? $accent : '#124a83';
            if ($article !== null) {
                $websiteId = (int) $site['id'];
                try {
                    $pagePaths = $this->app->managedContentPaths()->reviewProposedSubtree($websiteId, $serviceId, $customerId, '/blog');
                } catch (RuntimeException) {
                    $pagePaths = null;
                }
                $workspace['releaseCheck'] = [
                    'missingBody' => !BlogReleaseRenderer::hasArticleBody($article['content']['body']),
                    'reservedSlug' => BlogReleaseRenderer::isReservedArticleSlug($article['content']['slug']),
                    'pagePaths' => $pagePaths,
                ];
            }
        }
        return $workspace;
    }

    /** @return array{layout: string, showDetails: bool, revision: int} */
    private function currentLayout(int $websiteId, bool $lock = false): array
    {
        $row = $this->rows(
            'SELECT revision, layout, show_details FROM website_blog_layouts WHERE website_id = :website ORDER BY revision DESC LIMIT 1'
                . ($lock ? $this->lock() : ''),
            ['website' => $websiteId]
        )[0] ?? null;
        if ($row === null) {
            return ['layout' => 'reading', 'showDetails' => true, 'revision' => 0];
        }
        if (!in_array($row['layout'], ['reading', 'feature'], true)
            || !in_array((string) $row['show_details'], ['0', '1'], true)
            || (int) $row['revision'] < 1
        ) {
            throw new RuntimeException('Stored Blog layout is invalid.');
        }
        return ['layout' => $row['layout'], 'showDetails' => (int) $row['show_details'] === 1, 'revision' => (int) $row['revision']];
    }

    public function saveLayout(int $customerId, int $serviceId, int $expectedRevision, string $layout, bool $showDetails, int $actor): void
    {
        if (!in_array($layout, ['reading', 'feature'], true) || $expectedRevision < 0 || $expectedRevision >= PHP_INT_MAX - 1) {
            throw new DomainException('Invalid Blog layout.');
        }
        $this->owned($customerId, $serviceId);

        BlogTransaction::run($this->app->db()->pdo(), $actor, $customerId, function () use ($customerId, $serviceId, $expectedRevision, $layout, $showDetails, $actor): void {
            $site = $this->owned($customerId, $serviceId, true);
            $websiteId = (int) $site['id'];
            $current = $this->currentLayout($websiteId, true);
            if ($current['revision'] !== $expectedRevision) {
                throw new BlogConflict('The saved Blog layout changed.');
            }
            if ($current['layout'] === $layout && $current['showDetails'] === $showDetails) {
                return;
            }

            $revision = $expectedRevision + 1;
            $this->execute(
                'INSERT INTO website_blog_layouts (website_id, revision, layout, show_details, created_at)
                 VALUES (:website, :revision, :layout, :details, NOW())',
                ['website' => $websiteId, 'revision' => $revision, 'layout' => $layout, 'details' => (int) $showDetails]
            );
            $this->app->audit()->log($actor, 'blog.layout_saved', 'website', $websiteId, ['revision' => $revision]);
        }, withLayout: true);
    }
    /** @return array<mixed> */
    public function version(int $customerId,int $serviceId,int $articleId,int $sourceRevision):array
    {
        if($sourceRevision<1){throw new DomainException('Saved version unavailable.');}
        $context=$this->workspace($customerId,$serviceId,$articleId);
        $row=$this->rows('SELECT content_json FROM website_article_revisions WHERE article_id=:article AND revision=:revision',['article'=>$articleId,'revision'=>$sourceRevision])[0]??null;
        if(!$row){throw new DomainException('Saved version unavailable.');}
        $content=$this->decode((string)$row['content_json']);$selected=null;
        foreach($this->assets((int)$context['website']['id'],$serviceId) as $asset){if($asset['id']===$content['asset_id']){$selected=['public_path'=>$asset['public_path'],'alt_text'=>$content['alt_text']];}}
        $context['currentRevision']=$context['article']['revision'];$context['sourceRevision']=$sourceRevision;
        $context['article']=['id'=>$articleId,'revision'=>$sourceRevision,'content'=>$content];
        $context['selectedAsset']=$selected;$context['sourcePhotoUnavailable']=$content['asset_id']!==null && $selected===null;
        return $context;
    }
    public function restoreDraft(int $customerId,int $serviceId,int $articleId,int $sourceRevision,int $expectedCurrentRevision,int $actor):int
    {
        if($articleId<1 || $sourceRevision<1 || $expectedCurrentRevision<1 || $expectedCurrentRevision>=PHP_INT_MAX-1){throw new DomainException('Invalid saved version.');}
        $this->owned($customerId,$serviceId);
        return BlogTransaction::run($this->app->db()->pdo(),$actor,$customerId,function()use($customerId,$serviceId,$articleId,$sourceRevision,$expectedCurrentRevision,$actor):int {
            $site=$this->owned($customerId,$serviceId,true);
            $article=$this->rows('SELECT revision FROM website_articles WHERE id=:id AND website_id=:website'.$this->lock(),['id'=>$articleId,'website'=>(int)$site['id']])[0]??null;
            if(!$article){throw new DomainException('Article unavailable.');}
            if((int)$article['revision']!==$expectedCurrentRevision){throw new BlogConflict('The current draft changed.');}
            $source=$this->rows('SELECT content_json FROM website_article_revisions WHERE article_id=:article AND revision=:revision'.$this->lock(),['article'=>$articleId,'revision'=>$sourceRevision])[0]??null;
            if(!$source){throw new DomainException('Saved version unavailable.');}
            $content=$this->decode((string)$source['content_json']);
            if($content['asset_id']!==null){$valid=false;foreach($this->assets((int)$site['id'],$serviceId,true) as $asset){if($asset['id']===$content['asset_id']){$valid=true;}}if(!$valid){throw new DomainException('The saved photo is no longer available on this website.');}}
            $revision=$expectedCurrentRevision+1;
            $this->execute('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(:article,:revision,:json,NOW())',['article'=>$articleId,'revision'=>$revision,'json'=>(string)$source['content_json']]);
            $query=$this->app->db()->pdo()->prepare('UPDATE website_articles SET revision=:new,updated_at=NOW() WHERE id=:id AND website_id=:website AND revision=:old');
            $query->execute(['new'=>$revision,'id'=>$articleId,'website'=>(int)$site['id'],'old'=>$expectedCurrentRevision]);if($query->rowCount()!==1){throw new BlogConflict('The current draft changed.');}
            $this->app->audit()->log($actor,'blog.draft_restored','website_article',$articleId,['source_revision'=>$sourceRevision,'revision'=>$revision]);return $revision;
        });
    }
    /** @param array<mixed> $input */
    public function saveDraft(int $customerId,int $serviceId,?int $articleId,array $input,int $expectedRevision,int $actor):int
    {
        if($expectedRevision<0 || $expectedRevision>=PHP_INT_MAX-1 || ($articleId!==null && $articleId<1)){throw new DomainException('Invalid article revision.');}
        $content=$this->normalize($input);$this->owned($customerId,$serviceId);
        return BlogTransaction::run($this->app->db()->pdo(),$actor,$customerId,function()use($customerId,$serviceId,$articleId,$expectedRevision,$actor,$content):int {
            $site=$this->owned($customerId,$serviceId,true);
            if($content['asset_id']!==null){$valid=false;foreach($this->assets((int)$site['id'],$serviceId,true) as $asset){if($asset['id']===$content['asset_id']){$valid=true;}}if(!$valid){throw new DomainException('Choose a photo from this website.');}}
            $id=$articleId;
            if($id===null){if($expectedRevision!==0){throw new BlogConflict('Draft changed.');}$this->execute('INSERT INTO website_articles(website_id,revision,created_at,updated_at) VALUES(:website,0,NOW(),NOW())',['website'=>(int)$site['id']]);$id=(int)$this->app->db()->pdo()->lastInsertId();}
            else{$row=$this->rows('SELECT revision FROM website_articles WHERE id=:id AND website_id=:website'.$this->lock(),['id'=>$id,'website'=>(int)$site['id']])[0]??null;if(!$row){throw new DomainException('Article unavailable.');}if((int)$row['revision']!==$expectedRevision){throw new BlogConflict('Draft changed.');}}
            $revision=$expectedRevision+1;
            $this->execute('INSERT INTO website_article_revisions(article_id,revision,content_json,created_at) VALUES(:id,:revision,:json,NOW())',['id'=>$id,'revision'=>$revision,'json'=>json_encode($content,JSON_THROW_ON_ERROR)]);
            $query=$this->app->db()->pdo()->prepare('UPDATE website_articles SET revision=:new,updated_at=NOW() WHERE id=:id AND website_id=:website AND revision=:old');$query->execute(['new'=>$revision,'id'=>$id,'website'=>(int)$site['id'],'old'=>$expectedRevision]);if($query->rowCount()!==1){throw new BlogConflict('Draft changed.');}
            $this->app->audit()->log($actor,'blog.draft_saved','website_article',$id,['revision'=>$revision]);return $id;
        });
    }
    /** @return array<mixed> */
    private function owned(int $customer,int $service,bool $lock=false):array
    {
        $row=$this->rows('SELECT w.id,w.name,w.theme_json,w.builder_enrolled,s.service_type,s.name AS service_name,p.builder_enabled FROM services s INNER JOIN websites w ON w.service_id=s.id INNER JOIN plans p ON p.id=s.plan_id WHERE s.id=:service AND s.customer_id=:customer'.($lock?$this->lock():''),['service'=>$service,'customer'=>$customer])[0]??null;
        if(!$row || !BuilderEnrollmentPolicy::allows(['service_type'=>$row['service_type'],'builder_enabled'=>$row['builder_enabled'],'website'=>['builder_enrolled'=>$row['builder_enrolled']]])){throw new DomainException('Website articles unavailable.');}return $row;
    }
    /** @return list<array<mixed>> */
    private function assets(int $website,int $service,bool $lock=false):array
    {
        $rows=$this->rows('SELECT id,original_name,public_path FROM website_assets WHERE website_id=:website ORDER BY id DESC'.($lock?$this->lock():''),['website'=>$website]);$safe=[];
        foreach($rows as $row){$path=(string)$row['public_path'];if(preg_match('~^/uploads/service-'. $service .'/[A-Za-z0-9_-]+\.(?:png|jpe?g|gif|webp)$~Di',$path)){ $row['id']=(int)$row['id'];$safe[]=$row; }}return $safe;
    }
    /** @param array<mixed> $input
     * @return array<mixed>
     */
    private function normalize(array $input):array
    {
        $out=[];foreach(['title'=>200,'slug'=>150,'summary'=>500,'body'=>50000,'seo_title'=>200,'seo_description'=>500,'author_name'=>120,'category'=>80,'alt_text'=>255] as $key=>$limit){$value=array_key_exists($key,$input)?$input[$key]:'';if(!is_string($value)||strlen($value)>$limit||preg_match('//u',$value)!==1||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$value)){throw new DomainException('Invalid article text.');}$out[$key]=trim($value);}
        if($out['title']===''){throw new DomainException('Enter an article title.');}
        if($out['slug']===''){$out['slug']=substr(trim((string)preg_replace('/[^a-z0-9]+/','-',strtolower($out['title'])),'-'),0,150);$out['slug']=rtrim($out['slug'],'-');}
        if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$out['slug'])){throw new DomainException('Enter a short web address using letters and numbers.');}
        $asset=$input['asset_id']??'';if($asset===''){$out['asset_id']=null;}else{if((!is_int($asset)&&!is_string($asset))||filter_var($asset,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])===false){throw new DomainException('Choose a valid photo.');}$out['asset_id']=(int)$asset;}return $out;
    }
    /** @return array<mixed> */
    private function decode(string $json):array{$value=json_decode($json,true,512,JSON_THROW_ON_ERROR);if(!is_array($value)){throw new RuntimeException('Invalid stored article.');}return $this->normalize($value);}
    private function lock():string{return $this->app->db()->pdo()->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':'';}
    /** @param array<mixed> $params
     * @return list<array<mixed>>
     */
    private function rows(string $sql,array $params):array{$q=$this->app->db()->pdo()->prepare($sql);$q->execute($params);return array_values($q->fetchAll(PDO::FETCH_ASSOC));}
    /** @param array<mixed> $params */
    private function execute(string $sql,array $params):void{$q=$this->app->db()->pdo()->prepare($sql);$q->execute($params);}
}
