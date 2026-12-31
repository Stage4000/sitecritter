<?php

declare(strict_types=1);
namespace App\Services;

use App\Application;
use DomainException;
use PDO;
use RuntimeException;
use Throwable;

/** Private same-site authored snapshots; insertion never writes a page.
 * @phpstan-type SectionScope array{service:array{id:int},website:array{id:positive-int,name:string,theme_json:mixed},canEdit:true}
 * @psalm-type SectionScope = array{service:array{id:int},website:array{id:positive-int,name:string,theme_json:mixed},canEdit:true}
 */
final class BuilderSectionLibrary
{
    public const MAX_SECTIONS = 200;
    private const MAX_SOURCE_BYTES = 6291456;
    private const TABLES = ['users','user_roles','roles','services','plans','websites','website_pages',
        'website_page_revisions','website_assets','audit_logs','website_builder_sections','website_builder_section_operations'];
    public function __construct(private readonly Application $app) {}

    /**
     * @return array{service:array{id:int},website:array{id:positive-int,name:string,theme_json:mixed},canEdit:true,
     *     sections:list<array<mixed>>,sectionCues:array<int,array{items:int,remoteImages:bool}>,hasSavedPages?:bool,
     *     search:string,before:int|null,nextBefore:int|null}
     */
    public function workspace(int $customer,int $service,int $actor,string $search='',?int $before=null,?callable $authorize=null):array
    {
        if(strlen($search)>320 || !mb_check_encoding($search,'UTF-8') || mb_strlen($search)>80 || preg_match('/[\x00-\x1F\x7F]/',$search)) {
            throw new BuilderSectionValidationException(BuilderSectionValidationReason::SearchTooLong);
        }
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($search,$before):array {
            $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
            $sql = $this->sectionQuery($pdo) . ':website';
            $parameters = ['website' => $context['website']['id']];
            if ($before !== null) {
                if ($before < 1) throw new DomainException('Section page unavailable.');
                $sql .= ' AND id<:before';
                $parameters['before'] = $before;
            }
            if ($search !== '') {
                // Match only the four labels visible on a card. Never search a raw
                // block (bodies, image addresses, form copy and links are private).
                $literal = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
                $heading = "CASE WHEN JSON_VALID(block_json) THEN JSON_EXTRACT(block_json, '$.heading') END";
                $type = "CASE WHEN JSON_VALID(block_json) THEN JSON_EXTRACT(block_json, '$.type') END";
                if ($mysql) {
                    $heading = 'JSON_UNQUOTE(' . $heading . ')';
                    $type = 'JSON_UNQUOTE(' . $type . ')';
                }
                $fields = [
                    'name' => 'name', 'source' => 'source_title', 'heading' => $heading,
                    'type' => "CASE " . $type . " WHEN 'form' THEN 'Contact form'
                        WHEN 'cta' THEN 'Call to action (CTA)' ELSE " . $type . ' END',
                ];
                $matches = [];
                foreach ($fields as $key => $field) {
                    $matches[] = 'LOWER(' . $field . ') LIKE LOWER(:' . $key . ") ESCAPE '!'";
                    $parameters[$key] = $literal;
                }
                $sql = 'SELECT * FROM (' . $sql . ') AS site_sections WHERE (' . implode(' OR ', $matches) . ')';
            }
            $query=$pdo->prepare($sql.' ORDER BY id DESC LIMIT 26');$query->execute($parameters);$rows=$query->fetchAll(PDO::FETCH_ASSOC);
            $next=null;if(count($rows)>25) { array_pop($rows);$next=(int)$rows[24]['id']; }
            $sections = $sectionCues = [];
            foreach ($rows as $row) {
                $block = $this->storedBlock($row);
                $sections[] = $this->summary($row, $block);
                $sectionCues[(int) $row['id']] = $this->cue($block);
            }
            // Only the unfiltered empty state needs to know whether there
            // is a saved source at all. Never fetch page content for it.
            if (!$sections && $before === null && $search === '') {
                $source = $pdo->prepare('SELECT 1 FROM website_pages p
                    JOIN website_page_revisions r ON r.id = p.current_revision_id AND r.page_id = p.id
                    WHERE p.website_id = ? LIMIT 1');
                $source->execute([$context['website']['id']]);
                $context['hasSavedPages'] = $source->fetchColumn() !== false;
                $source->closeCursor();
            }
            // Keep structural cues separate from the original single-insert summaries.
            return $context+['sections'=>$sections,'sectionCues'=>$sectionCues,
                'search'=>$search,'before'=>$before,'nextBefore'=>$next];
        });
    }

    private function sectionQuery(PDO $pdo): string
    {
        $bytes = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'OCTET_LENGTH(block_json)' : 'LENGTH(CAST(block_json AS BLOB))';
        return 'SELECT id, revision, name, source_page_id, source_revision_id, source_revision_number,
            source_position, source_title, created_at, updated_at, block_sha256,
            CASE WHEN ' . $bytes . '<=' . BuilderPageSubmission::MAX_BYTES . ' THEN block_json END AS block_json
            FROM website_builder_sections WHERE website_id=';
    }

    /**
     * Read a whole selection under one authorization and transaction. Lock rows
     * in site order but return them in the order the owner chose on the canvas.
     * @param array<mixed> $revisions Section id => expected revision.
     * @return array{service:array{id:int},website:array{id:positive-int,name:string,theme_json:mixed},canEdit:true,
     *     sections:list<array<mixed>>}
     */
    public function selection(
        int $customer, int $service, int $actor, array $revisions, ?callable $authorize = null,
        ?int $page = null, ?int $revisionId = null
    ): array
    {
        if (!$revisions || count($revisions) > BuilderBlockStack::MAX_BLOCKS) {
            throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);
        }
        $requested = [];
        /** @var mixed $revision */
        foreach ($revisions as $id => $revision) {
            if (!is_int($id) || $id < 1 || !is_int($revision) || $revision < 1) {
                throw new BuilderSectionValidationException(BuilderSectionValidationReason::ReferenceRequired);
            }
            $requested[$id] = $revision;
        }
        return $this->guard($customer, $service, $actor, $authorize, function (PDO $pdo, array $context) use (
            $customer, $service, $actor, $requested, $page, $revisionId
        ): array {
            $website = $context['website']['id'];
            if ($page !== null || $revisionId !== null) {
                // A link out of My sections refers to a particular saved page.
                // Check it again before both preview and Add, under the same
                // ownership check as the copies. Normal editor saves still
                // enforce their own optimistic revision check.
                $this->verifyDestination($pdo, $website, $page, $revisionId);
            }
            $slots = implode(',', array_fill(0, count($requested), '?'));
            $query = $pdo->prepare($this->sectionQuery($pdo) . '? AND id IN (' . $slots . ') ORDER BY id' . $this->lock($pdo));
            $query->execute([$website, ...array_keys($requested)]);
            $rows = [];
            $bytes = 0;
            while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                if (!is_string($row['block_json'])) throw new RuntimeException('Saved section could not be verified.');
                $bytes += strlen($row['block_json']);
                if ($bytes > BuilderPageSubmission::MAX_BYTES) {
                    throw new BuilderSectionValidationException(BuilderSectionValidationReason::InvalidBlockFields);
                }
                $rows[(int) $row['id']] = $row;
            }
            $query->closeCursor();
            if (count($rows) !== count($requested)) throw new DomainException('Saved section unavailable.');

            $assets = $this->sectionAssets($pdo, $website);
            $sections = $sources = [];
            foreach ($requested as $id => $revision) {
                $row = $rows[$id] ?? throw new DomainException('Saved section unavailable.');
                if ((string) $row['revision'] !== (string) $revision) {
                    throw new BuilderSectionConflict(BuilderSectionConflictReason::LibraryChoiceChanged);
                }
                $raw = $this->storedBlock($row);
                $block = $this->canonicalBlock($pdo, $context, $customer, $service, $actor, $raw, true, $assets);
                $section = $this->summary($row, $raw) + ['block' => $block];
                $links = self::localDestinations($block);
                if ($links) {
                    $page = (int) $row['source_page_id'];
                    $sources[$page] ??= $this->sourceTargets($pdo, $website, $page);
                    $section['targets'] = array_intersect_key($sources[$page], $links);
                }
                $sections[] = $section;
            }
            return $context + ['sections' => $sections];
        });
    }

    /** @param array<string,mixed> $block
     * @return array<string,true> */
    private static function localDestinations(array $block): array
    {
        $links = [];
        if (is_array($block['body_marks'] ?? null)) {
            /** @var mixed $href */
            foreach (array_column($block['body_marks'], 'href') as $href) {
                if (is_string($href) && ($href === '#contact' || str_starts_with($href, '#section-'))) {
                    $links[$href] = true;
                }
            }
        }
        $items = is_array($block['items'] ?? null) ? $block['items'] : [];
        $plans = is_array($block['plans'] ?? null) ? $block['plans'] : [];
        /** @var mixed $entry */
        foreach ([$block, ...$items, ...$plans] as $entry) {
            if (!is_array($entry) || !is_array($entry['button'] ?? null)) continue;
            /** @var mixed $url */
            $url = $entry['button']['url'] ?? null;
            if (is_string($url) && ($url === '#contact' || str_starts_with($url, '#section-'))) $links[$url] = true;
        }
        return $links;
    }

    /**
     * A saved copy survives deletion of its source page. Only suggest a
     * cross-page destination if that page still has a public, verifiable
     * target. Never send back the source revision or unrelated addresses.
     * @return array<string,string>
     */
    private function sourceTargets(PDO $pdo, int $website, int $page): array
    {
        $query = $pdo->prepare('SELECT p.slug, CASE WHEN ' . self::sourceByteLength($pdo) . '<='
            . BuilderPageSubmission::MAX_BYTES . ' THEN r.content_json END AS content
            FROM website_pages p JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? AND p.id=?' . $this->lock($pdo));
        $query->execute([$website, $page]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        $query->closeCursor();
        $path = BuilderPageNavigation::href($row['slug'] ?? null);
        if ($path === null || !is_string($row['content'] ?? null)) return [];
        try {
            $blocks = BuilderPageHistory::schema($row['content'])['sections'];
        } catch (BuilderPageValidationException) {
            return [];
        }
        $path = rtrim($path, '/') . '/';
        $targets = [];
        foreach (BuilderBlockStack::sectionAnchors($blocks) as $name) {
            $targets['#' . $name] = $path . '#' . $name;
        }
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === 'form' && ($block['enabled'] ?? false) === true && empty($block['draft_only'])) {
                $targets['#contact'] = $path . '#contact';
            }
        }
        return $targets;
    }

    private const MAX_REFERENCE_BYTES = 6291456;

    /** Export only authored names and stored blocks, never account or operation metadata.
     * @return string Complete JSON document, or no document on any failure. */
    public function download(int $customer,int $service,int $actor,?callable $authorize=null):string
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context):string {
            $website = $context['website']['id'];
            $list = $pdo->prepare('SELECT id FROM website_builder_sections WHERE website_id=? ORDER BY id ASC LIMIT 201');
            $list->execute([$website]);
            $ids = $list->fetchAll(PDO::FETCH_COLUMN);
            $list->closeCursor();
            if (count($ids) > self::MAX_SECTIONS) {
                throw new BuilderSectionConflict(BuilderSectionConflictReason::DownloadEntryLimit);
            }

            $bytes = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                ? 'OCTET_LENGTH(block_json)' : 'LENGTH(CAST(block_json AS BLOB))';
            $statement = $pdo->prepare('SELECT name,block_sha256,
                CASE WHEN '.$bytes.'<='.BuilderPageSubmission::MAX_BYTES.' THEN block_json ELSE NULL END AS block_json
                FROM website_builder_sections WHERE website_id=? AND id=?');
            $body = '{"schema":1,"kind":"sitecritter-section-reference","sections":[';
            $end = ']}';
            foreach ($ids as $index => $id) {
                $statement->execute([$website,$id]);
                $row = $statement->fetch(PDO::FETCH_ASSOC);
                $statement->closeCursor();
                if (!is_array($row) || !is_string($row['name'] ?? null)) {
                    throw new RuntimeException('Saved section could not be verified.');
                }
                $entry = self::json(['name'=>self::validateName($row['name']),'block'=>$this->storedBlock($row)]);
                $separator = $index === 0 ? '' : ',';
                if (strlen($body) + strlen($separator) + strlen($entry) + strlen($end) > self::MAX_REFERENCE_BYTES) {
                    throw new BuilderSectionConflict(BuilderSectionConflictReason::DownloadSizeLimit);
                }
                $body .= $separator . $entry;
            }
            return $body . $end;
        });
    }

    /** @return array<mixed> */
    public function captureContext(int $customer,int $service,int $actor,?int $page=null,?int $position=null,?int $pageBefore=null,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$page,$position,$pageBefore):array {
            if ($pageBefore !== null && $pageBefore < 1) throw new DomainException('Saved page unavailable.');
            // A section choice or preview already identifies its page. Do not
            // fetch 25 other revisions when moving between those previews.
            $pages = $page === null ? self::pageChoices($pdo, $context['website']['id'], $pageBefore) : [];
            $next = null;
            if (count($pages) > 25) {
                array_pop($pages);
                $next = (int) $pages[24]['id'];
            }
            $source=null;$blocks=[];$candidate=null;
            if($page!==null) {
                $saved=$this->source($pdo,$context['website']['id'],$page);$source=$saved['source'];
                foreach($saved['blocks'] as $index=>$raw) {
                    $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$raw,false);
                    $hash=hash('sha256',self::json($block));
                    $cue = $this->cue($block);
                    $blocks[]=['position'=>$index,'type'=>$block['type'],'heading'=>$block['heading'],'hash'=>$hash,'cue'=>$cue];
                    if($position===$index) {
                        $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$raw,true);
                        $type=$block['type'] ?? null;
                        $heading=$block['heading'] ?? null;
                        if (!is_string($type) || !is_string($heading)) {
                            throw new BuilderSectionConflict(BuilderSectionConflictReason::SourceUnavailableAtPosition);
                        }
                        $candidate=['block'=>$block,'hash'=>$hash,'position'=>$index,'type'=>$type,'heading'=>$heading,
                            'cue'=>$cue,'suggestedName'=>self::suggestedName($heading,$type)];
                    }
                }
                if($position!==null && $candidate===null)throw new BuilderSectionConflict(BuilderSectionConflictReason::SourceUnavailableAtPosition);
            }
            return $context+['sourcePages'=>$pages,'pageBefore'=>$pageBefore,'nextPageBefore'=>$next,'source'=>$source,'blocks'=>$blocks,'candidate'=>$candidate];
        });
    }

    /** @return array{receipt:array<mixed>,replayed:bool} */
    public function capture(int $customer,int $service,int $actor,int $page,int $sourceRevision,int $position,string $expectedHash,string $name,string $key,bool $confirmed,?callable $authorize=null):array
    {
        $name=self::validateName($name);self::key($key);self::digest($expectedHash);
        if(!$confirmed)throw new BuilderSectionValidationException(BuilderSectionValidationReason::ConfirmCapture);
        if($page<1 || $sourceRevision<1 || $position<0 || $position>=BuilderBlockStack::MAX_BLOCKS)throw new BuilderSectionValidationException(BuilderSectionValidationReason::SourceRequired);
        $intent=['capture',$page,$sourceRevision,$position,$expectedHash,$name];
        return $this->mutate($customer,$service,$actor,$key,$intent,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$page,$sourceRevision,$position,$expectedHash,$name):array {
            $saved=$this->source($pdo,$context['website']['id'],$page);
            if((int)$saved['source']['currentRevisionId']!==$sourceRevision || !isset($saved['blocks'][$position]))throw new BuilderSectionConflict(BuilderSectionConflictReason::SavedPageChanged);
            $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$saved['blocks'][$position],true);$json=self::json($block);
            if(!hash_equals($expectedHash,hash('sha256',$json)))throw new BuilderSectionConflict(BuilderSectionConflictReason::CaptureSourceChanged);
            $count=$pdo->prepare('SELECT COUNT(*) FROM website_builder_sections WHERE website_id=?');$count->execute([$context['website']['id']]);
            if((int)$count->fetchColumn()>=self::MAX_SECTIONS)throw new BuilderSectionValidationException(BuilderSectionValidationReason::LibraryAtCapacity);
            $now=gmdate('Y-m-d H:i:s');$insert=$pdo->prepare('INSERT INTO website_builder_sections
                (website_id,revision,name,block_json,block_sha256,source_page_id,source_revision_id,source_revision_number,source_position,source_title,created_by_user_id,created_at,updated_at)
                VALUES(?,1,?,?,?,?,?,?,?,?,?,?,?)');
            $insert->execute([$context['website']['id'],$name,$json,$expectedHash,$page,$sourceRevision,$saved['source']['revisionNumber'],$position,$saved['source']['title'],$actor,$now,$now]);
            $id=(int)$pdo->lastInsertId();$this->audit($actor,'captured',$id,$context['website']['id'],'1');
            return $this->receipt('capture',$context,$customer,$service,$actor,$id,'1',$name,false);
        });
    }

    /** @return array<mixed> */
    public function load(int $customer,int $service,int $actor,int $id,?int $revision=null,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id,$revision):array {
            $row=$this->row($pdo,$context['website']['id'],$id);
            if($revision!==null && (string)$row['revision']!==(string)$revision)throw new BuilderSectionConflict(BuilderSectionConflictReason::LibraryChoiceChanged);
            $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$this->storedBlock($row),true);
            return $context+['section'=>$this->summary($row)+['block'=>$block]];
        });
    }

    /** @return array<mixed> */
    public function destinations(
        int $customer, int $service, int $actor, int $id, int $revision,
        string $title, ?int $before, ?callable $authorize = null
    ): array {
        if (strlen($title) > 320 || !mb_check_encoding($title, 'UTF-8')
            || mb_strlen($title) > 80 || preg_match('/[\x00-\x1F\x7F]/', $title)) {
            throw new BuilderSectionValidationException(BuilderSectionValidationReason::PageTitleInvalid);
        }
        return $this->guard($customer, $service, $actor, $authorize, function (PDO $pdo, array $context) use (
            $id, $revision, $customer, $service, $actor, $title, $before
        ): array {
            $website = $context['website']['id'];
            $row = $this->row($pdo, $website, $id);
            if ((string) $row['revision'] !== (string) $revision) {
                throw new BuilderSectionConflict(BuilderSectionConflictReason::LibraryChoiceChanged);
            }
            $block = $this->canonicalBlock($pdo, $context, $customer, $service, $actor, $this->storedBlock($row), true);
            $pages = self::pageChoices($pdo, $website, $before, title: $title);
            $next = null;
            if (count($pages) > 25) {
                array_pop($pages);
                $next = (int) $pages[24]['id'];
            }
            $choices = [];
            foreach ($pages as $page) {
                $issue = (string) $page['issue'];
                if ($page['eligible']) {
                    $issue = match (true) {
                        $page['sectionCount'] >= BuilderBlockStack::MAX_BLOCKS => 'This page is full. Remove a block before adding another.',
                        $block['type'] === 'form' && $page['hasForm'] => 'This page already has a contact form.',
                        default => '',
                    };
                }
                $choices[] = [
                    'id' => (int) $page['id'], 'title' => (string) $page['title'],
                    'path' => (string) $page['slug'], 'revision' => (int) $page['currentRevisionId'],
                    'issue' => $issue, 'blocks' => $page['sectionCount'] ?? null,
                ];
            }
            return $context + ['section' => $this->summary($row, $block) + [
                'cue' => $this->cue($block),
                'destinations' => [
                    'choices' => $choices, 'next' => $next, 'before' => $before, 'title' => $title,
                ],
            ]];
        });
    }

    private function verifyDestination(PDO $pdo, int $website, ?int $page, ?int $revision): void
    {
        $check = $pdo->prepare('SELECT r.content_json FROM website_pages p
            INNER JOIN website_page_revisions r ON r.id = p.current_revision_id AND r.page_id = p.id
            WHERE p.website_id = ? AND p.id = ? AND r.id = ? AND ' . self::sourceByteLength($pdo) . ' <= '
            . BuilderPageSubmission::MAX_BYTES . $this->lock($pdo));
        $check->execute([$website, $page, $revision]);
        $raw = $check->fetchColumn();
        $check->closeCursor();
        if (!is_string($raw) || !self::destinationEligibility($raw)['eligible']) {
            throw new BuilderSectionConflict(BuilderSectionConflictReason::DestinationChanged);
        }
    }

    /** @return array{eligible:bool,issue:string,sectionCount?:int,hasForm?:bool} */
    private static function destinationEligibility(mixed $raw): array
    {
        try {
            return self::sourceEligibility($raw, true);
        } catch (BuilderPageValidationException) {
            return ['eligible' => false, 'issue' => 'Choose a public page saved in the block editor.'];
        }
    }

    /** Management remains possible when referenced media is unavailable.
     * @return array<mixed> */
    public function manage(int $customer,int $service,int $actor,int $id,?callable $authorize=null):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id):array {
            $row=$this->row($pdo,$context['website']['id'],$id);$block=$this->storedBlock($row);$available=true;$notice='';
            try { $block=$this->canonicalBlock($pdo,$context,$customer,$service,$actor,$block,true); }
            catch(BuilderSectionValidationException $error) { $available=false;$notice=$error->customerMessage(); }
            return $context + ['section' => $this->summary($row) + [
                'block' => $block, 'available' => $available, 'availabilityNotice' => $notice, 'cue' => $this->cue($block),
                'recentPages' => $available
                    ? self::recentPages($pdo, $context['website']['id'], (int) $row['source_page_id'], $block['type'] === 'form')
                    : [],
            ]];
        });
    }

    /** @return array{receipt:array<mixed>,replayed:bool} */
    public function rename(int $customer,int $service,int $actor,int $id,int $revision,string $name,string $key,?callable $authorize=null):array
    {
        $name=self::validateName($name);self::key($key);
        return $this->mutate($customer,$service,$actor,$key,['rename',$id,$revision,$name],$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id,$revision,$name):array {
            $row=$this->row($pdo,$context['website']['id'],$id);
            if($revision<1 || (string)$row['revision']!==(string)$revision || $revision>=PHP_INT_MAX-1)throw new BuilderSectionConflict(BuilderSectionConflictReason::RenameRevisionChanged);
            $unchanged=$row['name']===$name;$next=$revision;
            if(!$unchanged) {
                $query=$pdo->prepare('UPDATE website_builder_sections SET name=?,revision=revision+1,updated_at=? WHERE id=? AND website_id=? AND revision=?');
                $query->execute([$name,gmdate('Y-m-d H:i:s'),$id,$context['website']['id'],$revision]);
                if($query->rowCount()!==1)throw new BuilderSectionConflict(BuilderSectionConflictReason::RenameUnconfirmed);
                ++$next;$this->audit($actor,'renamed',$id,$context['website']['id'],(string)$next);
            }
            return $this->receipt('rename',$context,$customer,$service,$actor,$id,(string)$next,$name,$unchanged);
        });
    }

    /** @return array{receipt:array<mixed>,replayed:bool} */
    public function delete(int $customer,int $service,int $actor,int $id,int $revision,string $key,bool $confirmed,?callable $authorize=null):array
    {
        self::key($key);if(!$confirmed)throw new BuilderSectionValidationException(BuilderSectionValidationReason::ConfirmDelete);
        return $this->mutate($customer,$service,$actor,$key,['delete',$id,$revision],$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$id,$revision):array {
            $row=$this->row($pdo,$context['website']['id'],$id);
            if($revision<1 || (string)$row['revision']!==(string)$revision)throw new BuilderSectionConflict(BuilderSectionConflictReason::DeleteRevisionChanged);
            $query=$pdo->prepare('DELETE FROM website_builder_sections WHERE id=? AND website_id=? AND revision=?');$query->execute([$id,$context['website']['id'],$revision]);
            if($query->rowCount()!==1)throw new BuilderSectionConflict(BuilderSectionConflictReason::DeleteUnconfirmed);
            $this->audit($actor,'deleted',$id,$context['website']['id'],(string)$revision);
            return $this->receipt('delete',$context,$customer,$service,$actor,$id,(string)$revision,(string)$row['name'],false);
        });
    }

    /** @return array<mixed> */
    public function operation(int $customer,int $service,int $actor,string $key,?callable $authorize=null):array
    {
        self::key($key);
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$key):array {
            $row=$this->operationRow($pdo,$context['website']['id'],$customer,$key);
            if($row===null)throw new DomainException('No completed operation was found for this request. Keep the original form and compare My sections before retrying.');
            return $this->verifiedReceipt($row,$context['website']['id'],$customer,$service,$actor);
        });
    }

    /** @param list<mixed> $intent
     * @param callable(PDO,SectionScope):array<mixed> $work
     * @return array{receipt:array<mixed>,replayed:bool} */
    private function mutate(int $customer,int $service,int $actor,string $key,array $intent,?callable $authorize,callable $work):array
    {
        return $this->guard($customer,$service,$actor,$authorize,function(PDO $pdo,array $context)use($customer,$service,$actor,$key,$intent,$work):array {
            $hash=hash('sha256',self::json([$customer,$service,$actor,$intent]));
            $prior=$this->operationRow($pdo,$context['website']['id'],$customer,$key);
            if($prior!==null) {
                if(!hash_equals((string)$prior['request_hash'],$hash))throw new BuilderSectionConflict(BuilderSectionConflictReason::OperationAlreadyRecorded);
                return ['receipt'=>$this->verifiedReceipt($prior,$context['website']['id'],$customer,$service,$actor),'replayed'=>true];
            }
            $receipt=$work($pdo,$context);$json=self::json($receipt);
            $query=$pdo->prepare('INSERT INTO website_builder_section_operations
                (website_id,service_id,customer_id,actor_user_id,operation_key_hash,request_hash,result_json,result_sha256,created_at) VALUES(?,?,?,?,?,?,?,?,?)');
            $query->execute([$context['website']['id'],$service,$customer,$actor,hash('sha256',$key),$hash,$json,hash('sha256',$json),$receipt['recordedAt']]);
            return ['receipt'=>$receipt,'replayed'=>false];
        });
    }

    /** @template T
     * @param callable(PDO,SectionScope):T $work
     * @return T */
    private function guard(int $customer,int $service,int $actor,?callable $authorize,callable $work):mixed
    {
        $pdo=$this->app->db()->pdo();$driver=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($pdo->inTransaction() || !in_array($driver,['mysql','sqlite'],true) || $pdo->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION)throw new RuntimeException('An owned transactional connection is required.');
        if(!$pdo->beginTransaction())throw new RuntimeException('The library transaction could not begin.');
        try {
            $lock=$driver==='mysql'?' FOR UPDATE':'';
            foreach(self::TABLES as $table) { $query=$pdo->query('SELECT * FROM '.$table.' LIMIT 0'.$lock);if($query===false)throw new RuntimeException('Library storage unavailable.');$query->closeCursor(); }
            if($driver==='mysql') {
                $query=$pdo->prepare('SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE=\'BASE TABLE\' AND TABLE_NAME IN ('.implode(',',array_fill(0,count(self::TABLES),'?')).')');
                $query->execute(self::TABLES);$engines=$query->fetchAll(PDO::FETCH_KEY_PAIR);
                foreach(self::TABLES as $table)if(strtolower((string)($engines[$table]??''))!=='innodb')throw new RuntimeException('Transactional library storage is required.');
            }
            try { PaidAccessActor::requireCurrent($pdo,$actor,$customer,$lock); }catch(DomainException $error) { throw BuilderSectionAccessChanged::libraryAccessChanged($error); }
            $roles=$pdo->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=?'.($lock===''?'':' LOCK IN SHARE MODE'));
            $roles->execute([$actor]);
            if(array_intersect($roles->fetchAll(PDO::FETCH_COLUMN),['admin','support','support_agent'])!==[])throw BuilderSectionAccessChanged::directAccountRequired();
            $query=$pdo->prepare('SELECT w.id,w.name,w.theme_json FROM services s INNER JOIN plans p ON p.id=s.plan_id INNER JOIN websites w ON w.service_id=s.id
                WHERE s.id=:service AND s.customer_id=:customer AND s.service_type=\'website_hosting\' AND p.builder_enabled=1 AND w.builder_enrolled=1'.$lock);
            $query->execute(['service'=>$service,'customer'=>$customer]);$site=$query->fetch(PDO::FETCH_ASSOC);
            if(!is_array($site))throw new DomainException('This website library is unavailable.');
            $websiteId=(int)($site['id']??0);
            if($websiteId<1)throw new RuntimeException('This website library is unavailable.');
            if($authorize!==null)$authorize();
            $context=['service'=>['id'=>$service],'website'=>['id'=>$websiteId,'name'=>(string)$site['name'],'theme_json'=>$site['theme_json']],'canEdit'=>true];
            $value=$work($pdo,$context);if(!$pdo->commit())throw new RuntimeException('The library operation could not be confirmed.');return $value;
        }catch(Throwable $error) { if($pdo->inTransaction() && !$pdo->rollBack())throw new RuntimeException('The library rollback could not be confirmed.',0,$error);throw $error; }
    }

    /** @return array{source:array<mixed>,blocks:list<array<mixed>>} */
    private function source(PDO $pdo,int $website,int $page):array
    {
        $query=$pdo->prepare('SELECT p.id,p.title,p.current_revision_id,r.revision_number,
            CASE WHEN '.self::sourceByteLength($pdo).'<='.self::MAX_SOURCE_BYTES.' THEN r.content_json ELSE NULL END AS content_json
            FROM website_pages p INNER JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=? AND p.id=?'.$this->lock($pdo));
        $query->execute([$website,$page]);$row=$query->fetch(PDO::FETCH_ASSOC);if(!is_array($row))throw new DomainException('Saved page unavailable.');
        if(!is_string($row['content_json']) || strlen($row['content_json'])>self::MAX_SOURCE_BYTES)throw new RuntimeException('Saved page could not be verified.');
        $schema=json_decode($row['content_json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($schema))throw new RuntimeException('Saved page could not be verified.');
        if(BuilderPageAccess::policy($schema)!==null)throw new BuilderSectionValidationException(BuilderSectionValidationReason::SourceIsPrivate);
        $rawBlocks=$schema['sections']??null;
        if(($schema['version']??null)!==2 || !is_array($rawBlocks) || !array_is_list($rawBlocks) || count($rawBlocks)>BuilderBlockStack::MAX_BLOCKS)throw new BuilderSectionValidationException(BuilderSectionValidationReason::SaveBlockEditorSource);
        $blocks=[];foreach($rawBlocks as $block) { if(!is_array($block))throw new RuntimeException('Saved section could not be verified.');$blocks[]=$block; }
        return ['source'=>['id'=>(int)$row['id'],'title'=>(string)$row['title'],'currentRevisionId'=>(int)$row['current_revision_id'],'revisionNumber'=>(int)$row['revision_number']], 'blocks'=>$blocks];
    }

    /**
     * Only immutable revisions belonging to this site can supply page shortcuts.
     * Never buffer a page of revision bodies together.
     *
     * @return list<array<mixed>>
     */
    private static function pageChoices(PDO $pdo, int $website, ?int $before, bool $recent = false, ?string $title = null): array
    {
        $bytes = self::sourceByteLength($pdo);
        $limit = $recent || $title !== null ? BuilderPageSubmission::MAX_BYTES : self::MAX_SOURCE_BYTES;
        $path = $title !== null ? 'p.slug,' : '';
        $sql = 'SELECT p.id,p.title,' . $path . 'p.current_revision_id AS currentRevisionId,r.revision_number AS revisionNumber,
            CASE WHEN r.content_json IS NOT NULL AND ' . $bytes . '<=' . $limit . ' THEN 1 ELSE 0 END AS within_limit
            FROM website_pages p INNER JOIN website_page_revisions r ON r.id=p.current_revision_id AND r.page_id=p.id
            WHERE p.website_id=:website';
        $parameters = ['website' => $website];
        if ($before !== null) {
            $sql .= ' AND p.id<:before';
            $parameters['before'] = $before;
        }
        if ($title !== null && $title !== '') {
            $sql .= " AND LOWER(p.title) LIKE LOWER(:title) ESCAPE '!'";
            $parameters['title'] = '%' . strtr($title, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        }
        $query = $pdo->prepare($sql . ($recent ? ' ORDER BY r.id DESC LIMIT 6' : ' ORDER BY p.id DESC LIMIT 26'));
        $query->execute($parameters);
        $pages = $query->fetchAll(PDO::FETCH_ASSOC);
        $content = $pdo->prepare('SELECT r.content_json FROM website_page_revisions r
            WHERE r.id=? AND r.page_id=? AND ' . $bytes . '<=' . $limit);
        $choices = [];
        foreach ($pages as $index => $choice) {
            $choice['eligible'] = false;
            $choice['issue'] = 'This saved page could not be verified.';
            $withinLimit = (int) $choice['within_limit'] === 1;
            unset($choice['within_limit']);
            if ($index === 25) {
                $choices[] = $choice; // Pagination sentinel only.
                break;
            }
            if (!$withinLimit) {
                $choice['issue'] = 'This saved page is too large to inspect.';
            } else {
                $content->execute([$choice['currentRevisionId'], $choice['id']]);
                try {
                    $eligibility = $title === null
                        ? self::sourceEligibility($content->fetchColumn())
                        : self::destinationEligibility($content->fetchColumn());
                    $choice = array_replace($choice, $eligibility);
                } catch (Throwable) {
                    // Keep unverified pages unavailable without hiding adjacent choices.
                } finally {
                    $content->closeCursor();
                }
            }
            $choices[] = $choice;
        }
        return $choices;
    }

    /** Convenience links only. The editor checks the actual current draft again
     * when the owner explicitly inserts a copy, including any unsaved edits.
     *
     * @return list<array{id:int,title:string}>
     */
    private static function recentPages(PDO $pdo, int $website, int $original, bool $form): array
    {
        $links = [];
        foreach (self::pageChoices($pdo, $website, null, true) as $page) {
            if (!$page['eligible'] || (int) $page['id'] === $original
                || $page['sectionCount'] >= BuilderBlockStack::MAX_BLOCKS || ($form && $page['hasForm'])) {
                continue;
            }
            $links[] = ['id' => (int) $page['id'], 'title' => (string) $page['title']];
            if (count($links) === 3) break;
        }
        return $links;
    }

    /** @return array{eligible:bool,issue:string,sectionCount?:int,hasForm?:bool} */
    private static function sourceEligibility(mixed $raw, bool $destination = false): array
    {
        /** @var mixed $schema */
        $schema = $destination ? BuilderPageHistory::schema($raw)
            : (is_string($raw) ? json_decode($raw, true, 32, JSON_THROW_ON_ERROR) : null);
        if (is_array($schema) && BuilderPageAccess::policy($schema)!==null) {
            return ['eligible'=>false,'issue'=>'Members-only pages are not reusable public sections.'];
        }
        $sections=is_array($schema)?BuilderBlockStack::stored($schema):null;
        if ($sections === null || $sections === [] || count($sections) > BuilderBlockStack::MAX_BLOCKS) {
            return ['eligible' => false, 'issue' => 'Save this page using the block editor first.'];
        }
        if ($destination) {
            foreach ($sections as $section) {
                if (!in_array($section['type'] ?? null, BuilderBlockStack::TYPES, true)
                    || !is_string($section['heading'] ?? null)) {
                    return ['eligible' => false, 'issue' => 'This page contains a block the editor cannot open.'];
                }
            }
        }
        return [
            'eligible' => true, 'issue' => '', 'sectionCount' => count($sections),
            'hasForm' => in_array('form', array_column($sections, 'type'), true),
        ];
    }

    private static function sourceByteLength(PDO $pdo): string
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'
            ? 'OCTET_LENGTH(r.content_json)' : 'LENGTH(CAST(r.content_json AS BLOB))';
    }

    /** @return array<array<string,mixed>> */
    private function sectionAssets(PDO $pdo, int $website): array
    {
        $query = $pdo->prepare('SELECT id,public_path FROM website_assets WHERE website_id=?' . $this->lock($pdo));
        $query->execute([$website]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @param SectionScope $context
     * @param array<mixed> $raw
     * @param array<array<string,mixed>>|null $assets
     * @return array<string,mixed> */
    private function canonicalBlock(PDO $pdo,array $context,int $customer,int $service,int $actor,array $raw,bool $checkFiles,?array $assets=null):array
    {
        $assets ??= $this->sectionAssets($pdo, $context['website']['id']);
        if(!is_string($this->app->config('url')) || !parse_url($this->app->config('url'),PHP_URL_HOST))throw new RuntimeException('The platform address could not be verified.');
        try { $blocks=BuilderBlockStack::parse(self::json([$raw]),$assets,(string)$this->app->config('url','')); }
        catch(BuilderPageValidationException $error) { throw new BuilderSectionValidationException(BuilderSectionValidationReason::InvalidBlockFields, $error); }
        if(count($blocks)!==1)throw new RuntimeException('Saved section could not be verified.');$block=$blocks[0];
        if($checkFiles) {
            $paths=[];self::imagePaths($block,$paths);$platform=rtrim((string)$this->app->config('url',''),'/');
            foreach(array_unique($paths) as $path) {
                if($path==='')continue;
                $relative=$platform!=='' && str_starts_with($path,$platform.'/uploads/')?substr($path,strlen($platform)):$path;
                if(!str_starts_with($relative,'/uploads/'))continue; // Existing HTTPS references are preserved, never fetched here.
                $asset=null;foreach($assets as $candidate)if($candidate['public_path']===$relative) { $asset=$candidate;break; }
                if($asset===null)throw new BuilderSectionValidationException(BuilderSectionValidationReason::SavedPhotoRemoved);
                $reference=(new WebsiteMedia($this->app))->reference($customer,$service,$actor,(int)$asset['id'],true);
                if(!$reference['available'])throw new BuilderSectionValidationException(BuilderSectionValidationReason::SavedPhotoUnavailable);
            }
        }
        return $block;
    }

    /** @param array<mixed> $value
     * @param list<string> $paths */
    private static function imagePaths(array $value,array &$paths):void
    {
        if(isset($value['image_url']) && is_string($value['image_url']))$paths[]=$value['image_url'];
        if(($value['type']??null)==='gallery')foreach((array)($value['items']??[]) as $image) {
            if(is_string($image))$paths[]=$image;elseif(is_array($image) && is_string($image['url']??null))$paths[]=$image['url'];
        }
        foreach($value as $child)if(is_array($child))foreach($child as $item)if(is_array($item))self::imagePaths($item,$paths);
    }

    /** @return array<mixed> */
    private function row(PDO $pdo,int $website,int $id):array
    {
        if($id<1)throw new DomainException('Saved section unavailable.');$query=$pdo->prepare('SELECT * FROM website_builder_sections WHERE website_id=? AND id=?'.$this->lock($pdo));
        $query->execute([$website,$id]);$row=$query->fetch(PDO::FETCH_ASSOC);if(!is_array($row))throw new DomainException('Saved section unavailable.');$this->storedBlock($row);return $row;
    }

    /** @param array<mixed> $row
     * @return array<string,mixed> */
    private function storedBlock(array $row):array
    {
        $json=$row['block_json']??null;$hash=$row['block_sha256']??null;
        if(!is_string($json) || strlen($json)>BuilderPageSubmission::MAX_BYTES || !is_string($hash) || !hash_equals($hash,hash('sha256',$json)))throw new RuntimeException('Saved section could not be verified.');
        $block=json_decode($json,true,16,JSON_THROW_ON_ERROR);if(!is_array($block) || !is_string($block['type']??null) || !is_string($block['heading']??null))throw new RuntimeException('Saved section could not be verified.');return $block;
    }

    /** Give the library a structural cue without serializing authored content or URLs.
     * @param array<string,mixed> $block
     * @return array{items:int,remoteImages:bool}
     */
    private function cue(array $block): array
    {
        $paths = [];
        self::imagePaths($block, $paths);
        $uploads = rtrim((string) $this->app->config('url', ''), '/') . '/uploads/';
        $remote = false;
        foreach ($paths as $path) {
            if ($path !== '' && !str_starts_with($path, '/uploads/') && !str_starts_with($path, $uploads)
                && !BuilderLibraryMedia::known($path)) {
                $remote = true;
                break;
            }
        }
        $key = match ($block['type']) {
            'process' => 'steps', 'pricing' => 'plans', 'faq' => 'entries',
            'testimonials' => 'quotes', 'facts' => 'facts', default => 'items',
        };
        return ['items' => is_array($block[$key] ?? null) ? count($block[$key]) : 0, 'remoteImages' => $remote];
    }

    /** @param array<mixed> $row
     * @param array<string,mixed>|null $verified
     * @return array<mixed> */
    private function summary(array $row, ?array $verified = null):array
    {
        $block=$verified??$this->storedBlock($row);self::validateName((string)$row['name']);
        return ['id'=>(int)$row['id'],'revision'=>(string)$row['revision'],'name'=>(string)$row['name'],'type'=>$block['type'],'heading'=>$block['heading'],
            'sourcePageId'=>(int)$row['source_page_id'],'sourceRevisionId'=>(int)$row['source_revision_id'],'sourceRevisionNumber'=>(int)$row['source_revision_number'],
            'sourcePosition'=>(int)$row['source_position'],'sourceTitle'=>(string)$row['source_title'],'createdAt'=>(string)$row['created_at'],'updatedAt'=>(string)$row['updated_at'],'blockHash'=>(string)$row['block_sha256']];
    }

    /** @return array<mixed>|null */
    private function operationRow(PDO $pdo,int $website,int $customer,string $key):?array
    {
        $query=$pdo->prepare('SELECT * FROM website_builder_section_operations WHERE website_id=? AND customer_id=? AND operation_key_hash=?');
        $query->execute([$website,$customer,hash('sha256',$key)]);$row=$query->fetch(PDO::FETCH_ASSOC);return is_array($row)?$row:null;
    }

    /** @param SectionScope $context
     * @return array<mixed> */
    private function receipt(string $action,array $context,int $customer,int $service,int $actor,int $id,string $revision,string $name,bool $unchanged):array
    {
        return ['schema'=>1,'action'=>$action,'sectionId'=>$id,'revision'=>$revision,'name'=>$name,'unchanged'=>$unchanged,'recordedAt'=>gmdate('Y-m-d H:i:s'),
            'websiteId'=>$context['website']['id'],'serviceId'=>$service,'customerId'=>$customer,'actorId'=>$actor];
    }

    /** @param array<mixed> $row
     * @return array<mixed> */
    private function verifiedReceipt(array $row,int $website,int $customer,int $service,int $actor):array
    {
        $json=$row['result_json']??null;$hash=$row['result_sha256']??null;
        if(!is_string($json) || strlen($json)>8192 || !is_string($hash) || !hash_equals($hash,hash('sha256',$json)))throw new RuntimeException('Library receipt could not be verified.');
        $value=json_decode($json,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($value) || array_keys($value)!==['schema','action','sectionId','revision','name','unchanged','recordedAt','websiteId','serviceId','customerId','actorId']
            || $value['schema']!==1 || !in_array($value['action'],['capture','rename','delete'],true) || !is_int($value['sectionId']) || $value['sectionId']<1
            || !is_string($value['revision']) || !preg_match('/\A[1-9][0-9]*\z/D',$value['revision']) || !is_bool($value['unchanged']) || !is_string($value['name'])
            || $value['websiteId']!==$website || $value['customerId']!==$customer || $value['serviceId']!==$service || $value['actorId']!==$actor
            || (int)$row['service_id']!==$service || (int)$row['actor_user_id']!==$actor)throw new RuntimeException('Library receipt could not be verified.');
        self::validateName($value['name']);$time=is_string($value['recordedAt'])?\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value['recordedAt'],new \DateTimeZone('UTC')):false;
        if($time===false || $time->format('Y-m-d H:i:s')!==$value['recordedAt'])throw new RuntimeException('Library receipt could not be verified.');return $value;
    }

    private function audit(int $actor,string $action,int $id,int $website,string $revision):void
    {
        $this->app->audit()->log($actor,'builder.section_'.$action,'website_builder_section',$id,['website_id'=>$website,'revision'=>$revision]);
    }
    private function lock(PDO $pdo):string { return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?' FOR UPDATE':''; }
    /** Only the generated suggestion is shortened; authored block copy stays intact. */
    private static function suggestedName(string $heading,string $type):string
    {
        $singleLine=trim((string)preg_replace('/[\x00-\x1F\x7F]+/u',' ',$heading));
        if($singleLine==='')$singleLine=ucfirst($type).' section';
        return self::validateName(trim(mb_substr($singleLine,0,100,'UTF-8')));
    }
    public static function validateName(string $name):string
    {
        if(strlen($name)>400 || !mb_check_encoding($name,'UTF-8') || mb_strlen($name,'UTF-8')>100 || preg_match('/[\x00-\x1F\x7F]/',$name) || trim($name)==='')throw new BuilderSectionValidationException(BuilderSectionValidationReason::NameRequired);return trim($name);
    }
    private static function key(string $key):void { if(preg_match('/\A[a-f0-9]{64}\z/D',$key)!==1)throw new BuilderSectionValidationException(BuilderSectionValidationReason::OperationKeyRequired); }
    private static function digest(string $hash):void { if(preg_match('/\A[a-f0-9]{64}\z/D',$hash)!==1)throw new BuilderSectionValidationException(BuilderSectionValidationReason::SectionDigestRequired); }
    /** @param mixed $value */
    private static function json(mixed $value):string { return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
}
