<?php

declare(strict_types=1);

namespace App\Services;

use App\Services\BuilderSectionStyles\OrderedJourneys;
use App\Services\BuilderSectionStyles\ServicePricingDecisions;
use App\Services\BuilderSectionStyles\VisitorDecisionCards;
use App\Services\BuilderSectionStyles\ReadingAndAction;
use App\Services\BuilderSectionStyles\FactsAndAnswers;
use App\Services\BuilderSectionStyles\GalleryStories;
use App\Services\BuilderSectionStyles\ContactConversations;
use App\Services\BuilderSectionStyles\QuotationVoices;
use App\Services\BuilderSectionStyles\FeaturesAndFactsExpansion;
use App\Services\BuilderSectionStyles\DecisionAndJourneyExpansion;
use App\Services\BuilderSectionStyles\ReadingAndActionExpansion;
use App\Services\BuilderSectionStyles\OffersAndVoicesExpansion;
use App\Services\BuilderSectionStyles\MediaAndContactExpansion;
use App\Services\BuilderSectionStyles\AnswerNavigationExpansion;
use App\Services\BuilderSectionStyles\CommerceServiceExpansion;
use App\Services\BuilderSectionStyles\BusinessConversionExpansion;
use App\Services\BuilderSectionStyles\ReferenceDecisions;
use App\Services\BuilderSectionStyles\TransactionJourneys;
use App\Services\BuilderSectionStyles\OfferDecisions;
use App\Services\BuilderSectionStyles\VisitorConversations;
use App\Services\BuilderSectionStyles\IllustratedReading;
use App\Services\BuilderSectionStyles\GalleryReading;
use App\Services\BuilderSectionStyles\QuotationReading;
use App\Services\BuilderSectionStyles\ReadingRelationships;
use App\Services\BuilderSectionStyles\ServiceDecisionPages;
use App\Services\BuilderSectionStyles\ReferenceAndAction;
use App\Services\BuilderSectionStyles\ChoiceRecords;
use App\Services\BuilderSectionStyles\IllustratedDocument;
use App\Services\BuilderSectionStyles\VisitorSupportNotes;
use App\Services\BuilderSectionStyles\GatheringCycle;
use App\Services\BuilderSectionStyles\ScopeRelationships;
use App\Services\BuilderSectionStyles\FacingContextSpreads;
use App\Services\BuilderSectionStyles\MaterialReading;
use App\Services\BuilderSectionStyles\PlaceChoicePlaques;
use App\Services\BuilderSectionStyles\MediaSourceReading;
use App\Services\BuilderSectionStyles\ReadingPlates;
use App\Services\BuilderSectionStyles\EditorialDecisions;
use App\Services\BuilderSectionStyles\ContextReading;
use App\Services\BuilderSectionStyles\ReferenceCompanion;
use App\Services\BuilderSectionStyles\HandoverMargins;
use App\Services\BuilderSectionStyles\FaqQuestionOpening;
use App\Services\BuilderSectionStyles\ReferenceSpineReading;
use App\Services\BuilderSectionStyles\CoverageCards;
use App\Services\BuilderSectionStyles\CoverageDecisions;
use App\Services\BuilderSectionStyles\AnswerContact;
use App\Services\BuilderSectionStyles\GalleryCoverage;
use App\Services\BuilderSectionStyles\FactsFeaturesCoverage;
use App\Services\BuilderSectionStyles\PrincipleArtDirection;
use App\Services\BuilderSectionStyles\ProfessionalConversations;
use App\Services\BuilderSectionStyles\VisitorEditorialEditions;
use App\Services\BuilderSectionStyles\CompleteServiceCollections;
use App\Services\BuilderSectionStyles\InvitationReferenceStructures;
use App\Services\BuilderSectionStyles\PictureRouteFolios;
use App\Services\BuilderSectionStyles\ScopeAndQuestionPlates;
use App\Services\BuilderSectionStyles\PlanningArchitecture;
use App\Services\BuilderSectionStyles\ReadingScopeStudies;
use App\Services\BuilderSectionStyles\WritingInvitations;
use App\Services\BuilderSectionStyles\WritingStudioForms;
use App\Services\BuilderSectionStyles\QuotationDiscovery;
use App\Services\BuilderSectionStyles\GalleryVisitorStudies;
use App\Services\BuilderSectionStyles\SettingConversations;
use App\Services\BuilderSectionStyles\OfferActionReadings;
use App\Services\BuilderSectionStyles\ProfessionalInvitations;
use App\Services\BuilderSectionStyles\VisitorServiceEssentials;
use App\Services\BuilderSectionStyles\CommunityEditions;
use App\Services\BuilderSectionStyles\ServicePreflightEditions;
use App\Services\BuilderSectionStyles\ArrivalEditions;
use App\Services\BuilderSectionStyles\HospitalityEditions;
use App\Services\BuilderSectionStyles\FieldNotesEditions;
use App\Services\BuilderSectionStyles\LearningEditions;
use App\Services\BuilderSectionStyles\OutdoorsEditions;
use App\Services\BuilderSectionStyles\StudioDispatchEditions;
use App\Services\BuilderSectionStyles\NeighborhoodEditions;
use App\Services\BuilderSectionStyles\RetailCounterEditions;
use App\Services\BuilderSectionStyles\CompanionCareEditions;
use App\Services\BuilderSectionStyles\CivicWayfindingEditions;
use App\Services\BuilderSectionStyles\ProductionExhibitEditions;
use App\Services\BuilderSectionStyles\ProducerMarketEditions;
use App\Services\BuilderSectionStyles\FocusWorkEditions;
use App\Services\BuilderSectionStyles\RepairHireEditions;
use App\Services\BuilderSectionStyles\HomeTransitionEditions;
use App\Services\BuilderSectionStyles\RecreationClubEditions;
use App\Services\BuilderSectionStyles\MemberChapterEditions;
use App\Services\BuilderSectionStyles\PhotoPrintEditions;
use App\Services\BuilderSectionStyles\IndependentPressEditions;
use App\Services\BuilderSectionStyles\PrecisionCareWorkshops;
use App\Services\BuilderSectionStyles\IndependentScreeningPrograms;
use App\Services\BuilderSectionStyles\LanguageAccessServices;
use App\Services\BuilderSectionStyles\CommunityEnergyAdvice;
use App\Services\BuilderSectionStyles\CreativeMaterialsExchange;
use App\Services\BuilderSectionStyles\CommunityMusicEnsembles;
use App\Services\BuilderSectionStyles\LocalMobilityServices;
use App\Services\BuilderSectionStyles\IndependentCourseStudios;
use App\Services\BuilderSectionStyles\SpecialtyShowroomDemos;
use App\Services\BuilderSectionStyles\HeritageHouseVisits;
use App\Services\BuilderSectionStyles\CommunityFoodShare;
use App\Services\BuilderSectionStyles\IndependentGuestStays;
use App\Services\BuilderSectionStyles\MentoringProgramMatches;
use App\Services\BuilderSectionStyles\TrailStewardshipDays;
use App\Services\BuilderSectionStyles\ArtistResidencyCalls;
use App\Services\BuilderSectionStyles\CustomSignDisplayOrders;
use App\Services\BuilderSectionStyles\IndependentRecordingSessions;
use App\Services\BuilderSectionStyles\IndependentNurseryVisits;
use App\Services\BuilderSectionStyles\IndependentWebStudioProjects;
use App\Services\BuilderSectionStyles\CommercialCleaningBriefs;
use App\Services\BuilderSectionStyles\FloralEventOrders;
use App\Services\BuilderSectionStyles\MarinaVisitorServices;
use App\Services\BuilderSectionStyles\AstronomyOutreachVisits;
use App\Services\BuilderSectionStyles\TailorFittingOrders;
use App\Services\BuilderSectionStyles\DigitalSkillsHelpDesks;
use App\Services\BuilderSectionStyles\FamilyArchiveDigitization;
use App\Services\BuilderSectionStyles\IndependentMakerFairs;
use App\Services\BuilderSectionStyles\MovementStudioClasses;
use LogicException;

/** One typed source for authored designs; metadata never grants access or changes schemas. */
final class BuilderAuthoredCatalog
{
    private const PROVIDERS = [
        'professional-invitations' => ProfessionalInvitations::class,
        'visitor-service-essentials' => VisitorServiceEssentials::class,
        'community-editions' => CommunityEditions::class,
        'service-preflight-editions' => ServicePreflightEditions::class,
        'arrival-editions' => ArrivalEditions::class,
        'hospitality-editions' => HospitalityEditions::class,
        'field-notes-editions' => FieldNotesEditions::class,
        'learning-editions' => LearningEditions::class,
        'outdoors-editions' => OutdoorsEditions::class,
        'studio-dispatch-editions' => StudioDispatchEditions::class,
        'neighborhood-editions' => NeighborhoodEditions::class,
        'retail-counter-editions' => RetailCounterEditions::class,
        'companion-care-editions' => CompanionCareEditions::class,
        'civic-wayfinding-editions' => CivicWayfindingEditions::class,
        'production-exhibit-editions' => ProductionExhibitEditions::class,
        'producer-market-editions' => ProducerMarketEditions::class,
        'focus-work-editions' => FocusWorkEditions::class,
        'repair-hire-editions' => RepairHireEditions::class,
        'home-transition-editions' => HomeTransitionEditions::class,
        'recreation-club-editions' => RecreationClubEditions::class,
        'member-chapter-editions' => MemberChapterEditions::class,
        'photo-print-editions' => PhotoPrintEditions::class,
        'independent-press-editions' => IndependentPressEditions::class,
        'precision-care-workshops' => PrecisionCareWorkshops::class,
        'independent-screening-programs' => IndependentScreeningPrograms::class,
        'language-access-services' => LanguageAccessServices::class,
        'community-energy-advice' => CommunityEnergyAdvice::class,
        'creative-materials-exchange' => CreativeMaterialsExchange::class,
        'community-music-ensembles' => CommunityMusicEnsembles::class,
        'local-mobility-services' => LocalMobilityServices::class,
        'independent-course-studios' => IndependentCourseStudios::class,
        'specialty-showroom-demos' => SpecialtyShowroomDemos::class,
        'heritage-house-visits' => HeritageHouseVisits::class,
        'community-food-share' => CommunityFoodShare::class,
        'independent-guest-stays' => IndependentGuestStays::class,
        'mentoring-program-matches' => MentoringProgramMatches::class,
        'trail-stewardship-days' => TrailStewardshipDays::class,
        'artist-residency-calls' => ArtistResidencyCalls::class,
        'custom-sign-display-orders' => CustomSignDisplayOrders::class,
        'independent-recording-sessions' => IndependentRecordingSessions::class,
        'independent-nursery-visits' => IndependentNurseryVisits::class,
        'independent-web-studio-projects' => IndependentWebStudioProjects::class,
        'commercial-cleaning-briefs' => CommercialCleaningBriefs::class,
        'floral-event-orders' => FloralEventOrders::class,
        'marina-visitor-services' => MarinaVisitorServices::class,
        'astronomy-outreach-visits' => AstronomyOutreachVisits::class,
        'tailor-fitting-orders' => TailorFittingOrders::class,
        'digital-skills-help-desks' => DigitalSkillsHelpDesks::class,
        'family-archive-digitization' => FamilyArchiveDigitization::class,
        'independent-maker-fairs' => IndependentMakerFairs::class,
        'movement-studio-classes' => MovementStudioClasses::class,
        'professional-conversations' => ProfessionalConversations::class,
        'visitor-editorial-editions' => VisitorEditorialEditions::class,
        'complete-service-collections' => CompleteServiceCollections::class,
        'invitation-reference-structures' => InvitationReferenceStructures::class,
        'picture-route-folios' => PictureRouteFolios::class,
        'scope-and-question-plates' => ScopeAndQuestionPlates::class,
        'planning-architecture' => PlanningArchitecture::class,
        'reading-scope-studies' => ReadingScopeStudies::class,
        'writing-invitations' => WritingInvitations::class,
        'writing-studio-forms' => WritingStudioForms::class,
        'quotation-discovery' => QuotationDiscovery::class,
        'gallery-visitor-studies' => GalleryVisitorStudies::class,
        'principle-art-direction' => PrincipleArtDirection::class,
        'setting-conversations' => SettingConversations::class,
        'offer-action-readings' => OfferActionReadings::class,
        'ordered-journeys' => OrderedJourneys::class,
        'service-pricing-decisions' => ServicePricingDecisions::class,
        'visitor-decision-cards' => VisitorDecisionCards::class,
        'reading-and-action' => ReadingAndAction::class,
        'facts-and-answers' => FactsAndAnswers::class,
        'gallery-stories' => GalleryStories::class,
        'contact-conversations' => ContactConversations::class,
        'quotation-voices' => QuotationVoices::class,
        'quotation-reading' => QuotationReading::class,
        'reading-relationships' => ReadingRelationships::class,
        'service-decision-pages' => ServiceDecisionPages::class,
        'reference-and-action' => ReferenceAndAction::class,
        'choice-records' => ChoiceRecords::class,
        'illustrated-document' => IllustratedDocument::class,
        'visitor-support-notes' => VisitorSupportNotes::class,
        'gathering-cycle' => GatheringCycle::class,
        'scope-relationships' => ScopeRelationships::class,
        'facing-context-spreads' => FacingContextSpreads::class,
        'material-reading' => MaterialReading::class,
        'faq-question-opening' => FaqQuestionOpening::class,
        'reference-spine-reading' => ReferenceSpineReading::class,
        'coverage-cards' => CoverageCards::class,
        'coverage-decisions' => CoverageDecisions::class,
        'facts-features-coverage' => FactsFeaturesCoverage::class,
        'gallery-coverage' => GalleryCoverage::class,
        'answer-contact' => AnswerContact::class,
        'handover-margins' => HandoverMargins::class,
        'reference-companion' => ReferenceCompanion::class,
        'context-reading' => ContextReading::class,
        'editorial-decisions' => EditorialDecisions::class,
        'reading-plates' => ReadingPlates::class,
        'place-choice-plaques' => PlaceChoicePlaques::class,
        'media-source-reading' => MediaSourceReading::class,
        'features-and-facts-expansion' => FeaturesAndFactsExpansion::class,
        'decision-and-journey-expansion' => DecisionAndJourneyExpansion::class,
        'reading-and-action-expansion' => ReadingAndActionExpansion::class,
        'media-and-contact-expansion' => MediaAndContactExpansion::class,
        'answer-navigation-expansion' => AnswerNavigationExpansion::class,
        'commerce-service-expansion' => CommerceServiceExpansion::class,
        'business-conversion-expansion' => BusinessConversionExpansion::class,
        'transaction-journeys' => TransactionJourneys::class,
        'offer-decisions' => OfferDecisions::class,
        'visitor-conversations' => VisitorConversations::class,
        'gallery-reading' => GalleryReading::class,
        'illustrated-reading' => IllustratedReading::class,
        'reference-decisions' => ReferenceDecisions::class,
        'offers-and-voices-expansion' => OffersAndVoicesExpansion::class,
    ];

    private const NAMED_TYPES = [
        'ledger' => 'facts',
        'timeline' => 'process',
        'featured-deck' => 'cards',
        'policy-sidebar' => 'faq',
        'editorial-columns' => 'content',
        'action-ticket' => 'cta',
        'service-matrix' => 'cards',
        'property-stripe' => 'facts',
        'training-circuit' => 'process',
        'menu-index' => 'features',
        'repair-callout' => 'cta',
        'portfolio-mosaic' => 'cards',
        'outcome-ledger' => 'facts',
        'fulfillment-runbook' => 'process',
        'margin-notes' => 'content',
        'quote-casebook' => 'testimonials',
        'workshop-board' => 'features',
        'inquiry-sheet' => 'form',
        'partner-spotlight' => 'cards',
        'archive-storyboard' => 'gallery',
        'briefing-ribbon' => 'process',
    ];

    private const CURATABLE_COMPOSITIONS = [
        'composition-12_6-3-3',
        'composition-6-6_8-4',
        'composition-12_8-4_12',
        'composition-12_3-3-3-3',
        'composition-6-6_4-4-4',
        'composition-6-6_6-3-3',
        'composition-8-4_4-4-4',
        'composition-8-4_6-3-3',
        'composition-12_6-6_8-4',
        'composition-12_8-4_6-6',
        'composition-12_4-4-4_12',
        'composition-12_6-3-3_12',
        'composition-6-6_12_6-6',
        'composition-6-6_12_8-4',
        'composition-8-4_12_8-4',
        'composition-6-6_3-3-3-3',
        'composition-8-4_3-3-3-3',
        'composition-4-4-4_6-3-3',
        'composition-12_6-6_4-4-4',
        'composition-12_6-6_6-3-3',
        'composition-12_8-4_4-4-4',
        'composition-12_8-4_6-3-3',
        'composition-12_4-4-4_6-6',
        'composition-12_4-4-4_8-4',
        'composition-12_6-3-3_6-6',
        'composition-12_6-3-3_8-4',
        'composition-12_3-3-3-3_12',
        'composition-6-6_12_4-4-4',
        'composition-6-6_12_6-3-3',
        'composition-6-6_8-4_6-6',
        'composition-8-4_12_4-4-4',
        'composition-8-4_12_6-3-3',
        'composition-8-4_6-6_8-4',
    ];

    /** @var list<array<string,mixed>>|null */
    private static ?array $sections = null;

    /** @return list<array<string,mixed>> */
    public static function snapshot(): array
    {
        return array_merge(BuilderHeroCatalog::snapshot(), self::sections());
    }

    /** @return list<array<string,mixed>> */
    private static function sections(): array
    {
        if (self::$sections !== null) return self::$sections;
        $files = glob(dirname(__DIR__, 2) . '/config/builder-section-contributions/*.json') ?: [];
        if (class_exists(BuilderLibraryMedia::class) && BuilderLibraryMedia::admitted()) $files = array_merge($files, glob(dirname(__DIR__, 2) . '/config/builder-media-contributions/*.json') ?: []);
        $files = array_merge($files, glob(dirname(__DIR__, 2) . '/config/builder-curated-contributions/*.json') ?: []);
        sort($files, SORT_STRING);
        $result = [];
        $seen = [];
        foreach ($files as $file) {
            $family = basename($file, '.json');
            $curated = basename(dirname($file)) === 'builder-curated-contributions';
            if (!$curated && !isset(self::PROVIDERS[$family])) throw new LogicException('Unreviewed authored style provider.');
            $bytes = file_get_contents($file);
            if ($bytes === false) throw new LogicException('Missing authored design source.');
            $book = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
            if (!is_array($book) || ($book['version'] ?? null) !== 1 || !is_array($book['designs'] ?? null)) throw new LogicException('Unsupported authored source.');
            foreach ($book['designs'] as $raw) {
                if (!is_array($raw)) throw new LogicException('Invalid authored design.');
                if (is_array($raw['content'] ?? null) && ($raw['content']['type'] ?? null) === 'gallery' && !BuilderLibraryMedia::admitted()) continue;
                $design = self::definition($raw, $curated);
                if ($curated) $design['replaces_existing'] = true;
                $id = (string) $design['id'];
                if (isset($seen[$id])) throw new LogicException('Duplicate authored design identity.');
                $seen[$id] = true;
                $design['source_family'] = $family;
                $result[] = $design;
            }
        }
        return self::$sections = $result;
    }

    /** @param array<mixed> $raw
     * @return array<string,mixed>
     */
    private static function definition(array $raw, bool $curated): array
    {
        foreach (['id','name','industry','description','task','hierarchy'] as $field) {
            if (!is_string($raw[$field] ?? null) || trim($raw[$field]) === '') throw new LogicException('Incomplete authored design metadata.');
        }
        $id = (string) $raw['id'];
        $content = $raw['content'] ?? null;
        if (!is_array($content) || !in_array($content['type'] ?? null, ['cards','process','pricing','content','cta','facts','faq','features','gallery','form','testimonials'], true)) throw new LogicException('Unsupported authored block type.');
        $type = $content['type'];
        if (array_key_exists('media_before_body', $raw) && (!is_bool($raw['media_before_body']) || $type !== 'content')) throw new LogicException('Media reading order is available only for authored prose.');
        if (array_key_exists('body_reading_spread', $raw) && (!is_bool($raw['body_reading_spread']) || $type !== 'content' || ($raw['body_reading_spread'] && ($raw['media_before_body'] ?? false) !== true))) throw new LogicException('Reading spreads require authored prose with its media first.');
        $identityValid = $curated ? self::curationIdentity($id, (string) $type, $raw) : preg_match('/^section-' . $type . '-[a-z][a-z0-9-]{1,70}$/D', $id) === 1;
        if (!$identityValid) throw new LogicException('Unstable or cross-type authored identity.');
        if (!is_string($content['heading'] ?? null) || trim($content['heading']) === '' || strlen($content['heading']) > 300) throw new LogicException('A complete authored heading is required.');
        $style = $content['style'] ?? null;
        if (!is_array($style) || ($style['layout'] ?? null) !== $id) throw new LogicException('Authored layout identity does not match.');
        $diagram = $raw['preview_rows'] ?? null;
        if (!is_array($diagram) || !array_is_list($diagram) || $diagram === [] || count($diagram) > 4) throw new LogicException('Missing authored hierarchy diagram.');
        foreach ($diagram as $row) {
            if (!is_array($row) || !array_is_list($row) || $row === [] || count($row) > 4) throw new LogicException('Invalid authored diagram row.');
            foreach ($row as $span) if (!is_int($span) || $span < 1 || $span > 12) throw new LogicException('Invalid authored diagram fraction.');
            if (array_sum($row) !== 12) throw new LogicException('Authored diagram row must fill twelve columns.');
        }
        self::seedMedia($content);
        // Validate through the existing typed parser using its ordinary registered style.
        // This avoids recursively looking up the design while the source is being loaded.
        $ordinary = $content;
        $ordinary['style']['layout'] = 'stacked';
        $parsed = BuilderBlockStack::parse(json_encode([$ordinary], JSON_THROW_ON_ERROR), [], 'https://authored.fixture.invalid')[0];
        $field = match ($type) {
            'cards','features','gallery'=>'items', 'process'=>'steps', 'pricing'=>'plans',
            'facts'=>'facts', 'faq'=>'entries', 'testimonials'=>'quotes', default=>null,
        };
        if ($field !== null) {
            if (!is_array($parsed[$field] ?? null) || $parsed[$field] === []) throw new LogicException('Authored entries must contain real sample content.');
            foreach ($parsed[$field] as $entry) {
                if (in_array($type, ['features','gallery'], true)) {
                    if (!is_string($entry) || trim($entry) === '') throw new LogicException('Empty authored item.');
                    if ($type === 'gallery' && !BuilderLibraryMedia::supports($entry)) throw new LogicException('Gallery seed must use approved local library media.');
                    continue;
                }
                $keys = match ($type) { 'faq'=>['question','answer'], 'facts'=>['value','label'], 'testimonials'=>['quote','name'], default=>['heading','body'] };
                if (!is_array($entry)) throw new LogicException('Invalid authored entry.');
                foreach ($keys as $key) if (trim((string)($entry[$key] ?? '')) === '') throw new LogicException('Every authored entry needs complete copy.');
                if ($type === 'pricing' && (trim((string)($entry['price'] ?? '')) === '' || ($entry['features'] ?? []) === [])) throw new LogicException('Every authored package needs a price statement and inclusions.');
            }
        } elseif ($type === 'form') {
            if (($parsed['enabled'] ?? false) !== true || trim((string)($parsed['intro'] ?? '')) === '') throw new LogicException('Authored forms need a useful introduction and native controls.');
            $parsed['layout'] = $id;
        } elseif (trim((string)($parsed['body'] ?? '')) === '') throw new LogicException('Authored prose must be complete.');
        $parsed['style']['layout'] = $id;
        $raw['content'] = $parsed;
        /** @var array<string,mixed> $raw */
        return $raw;
    }

    /** Existing designs are requalified once; excluded or unknown identities cannot be resurrected by a seed file.
     * @param array<mixed> $raw
     */
    private static function curationIdentity(string $id, string $type, array $raw): bool
    {
        if (isset(self::NAMED_TYPES[$id])) return self::NAMED_TYPES[$id] === $type;
        if (!in_array($id, self::CURATABLE_COMPOSITIONS, true)) return false;
        $book = BuilderCompositionCatalog::snapshot();
        foreach ($book['designs'] as $design) {
            if ($design['id'] !== $id) continue;
            $kit = $book['kits'][$design['kit']];
            return $kit[3] === $type && ($raw['preview_rows'] ?? null) === $design['rows']
                && ($raw['name'] ?? null) === $kit[1] . ' · ' . $design['rhythm']
                && ($raw['industry'] ?? null) === $kit[0]
                && is_array($raw['content'] ?? null) && ($raw['content']['heading'] ?? null) === $kit[2];
        }
        return false;
    }

    /** @param array<mixed> $value */
    private static function seedMedia(array $value): void
    {
        foreach ($value as $key=>$item) {
            if ($key === 'image_url' && $item !== '' && !BuilderLibraryMedia::supports($item)) throw new LogicException('Authored starters cannot preselect unowned or remote media.');
            if (is_array($item)) self::seedMedia($item);
        }
    }

    public static function supports(mixed $id, ?string $type = null): bool
    {
        if (!is_string($id) || !str_starts_with($id, 'section-')) return false;
        foreach (self::sections() as $design) {
            if ($design['id'] !== $id) continue;
            $content = $design['content'];
            return is_array($content) && ($type === null || ($content['type'] ?? null) === $type);
        }
        return false;
    }

    public static function decorate(string $html, string $type, mixed $id): string
    {
        if (!self::supports($id, $type) || $html === '') return $html;
        $list = match ($type) {
            'cards','process','testimonials'=>'builder-structured-list', 'pricing'=>'builder-pricing-list',
            'facts'=>'builder-fact-list', 'faq'=>'builder-faq-entries', 'features'=>'feature-list', 'gallery'=>'gallery-grid', default=>null,
        };
        $mark = ' row g-3" data-builder-bootstrap-grid="" data-builder-authored-design=""';
        if ($list === null) {
            if ($type === 'form') return preg_replace('/class="contact-shell([^"]*)"/', 'class="contact-shell$1' . $mark, $html, 1) ?? $html;
            if ($type === 'content') foreach (self::sections() as $design) {
                if ($design['id'] !== $id || ($design['media_before_body'] ?? false) !== true) continue;
                // Move only the renderer-owned image wrapper. Escaped authored text
                // and media attributes remain byte-identical, with no extra fields.
                if (preg_match('/<div class="hero-image"><img\b[^>]*><\/div>/', $html, $media) === 1
                    && str_contains($html, 'class="content-copy"')) {
                    $without = str_replace($media[0], '', $html);
                    $html = preg_replace_callback('/<div class="content-copy"/', static fn (array $match): string => $media[0] . $match[0], $without, 1) ?? $html;
                }
                if (($design['body_reading_spread'] ?? false) === true) $html = self::readingSpread($html);
                break;
            }
            return preg_replace('/class="shell"/', 'class="shell' . $mark, $html, 1) ?? $html;
        }
        $extra = '';
        if (in_array($type, ['gallery','cards'], true)) foreach (self::sections() as $design) {
            if ($design['id'] === $id && ($design['native_scroll'] ?? false) === true) $extra = ' tabindex="0" role="region" aria-label="' . ($type === 'gallery' ? 'Photo gallery' : 'Card choices') . '"';
        }
        $html = str_replace('class="' . $list . '"', 'class="' . $list . $mark . $extra, $html);
        if (in_array($type, ['facts','features'], true)) return str_replace('<li>', '<li class="col-md-6">', $html);
        if ($type === 'faq') return str_replace('<details>', '<details class="col-md-6">', $html);
        return preg_replace('/class="(builder-entry|builder-price-card(?: builder-price-card--featured)?|gallery-card)"/', 'class="$1 col-md-6"', $html) ?? $html;
    }

    /** Preserve escaped paragraph text while giving a reading spread real flow containers. */
    private static function readingSpread(string $html): string
    {
        return preg_replace_callback('/(<div class="content-copy"(?: [a-z][a-z0-9-]*="[^"<>]*")*>)(.*?)<\/div>/s', static function (array $match): string {
            $paragraphs = preg_split('/(?:<br\s*\/?>[ \t]*\r?\n[ \t]*){2,}/i', $match[2]);
            if ($paragraphs === false) return $match[0];
            $paragraphs = array_values(array_filter($paragraphs, static fn (string $part): bool => trim($part) !== ''));
            if (count($paragraphs) < 2) return $match[0];
            $total = array_sum(array_map('strlen', $paragraphs));
            $cut = 1;
            $before = 0;
            $difference = PHP_INT_MAX;
            for ($index = 1; $index < count($paragraphs); $index++) {
                $before += strlen($paragraphs[$index - 1]);
                $candidate = abs(2 * $before - $total);
                if ($candidate < $difference) { $difference = $candidate; $cut = $index; }
            }
            $wrap = static fn (string $paragraph): string => '<p>' . $paragraph . "</p>\n";
            $left = implode('', array_map($wrap, array_slice($paragraphs, 0, $cut)));
            $right = implode('', array_map($wrap, array_slice($paragraphs, $cut)));
            return $match[1] . '<div class="builder-reading-before">' . $left . '</div><div class="builder-reading-after">' . $right . '</div></div>';
        }, $html, 1) ?? $html;
    }

    public static function css(string $rendered): string
    {
        preg_match_all('/data-layout="([a-z0-9_-]+)"/', $rendered, $matches);
        $layouts = array_fill_keys($matches[1], true);
        $families = [];
        foreach (self::sections() as $design) {
            $family = (string) $design['source_family'];
            if (isset(self::PROVIDERS[$family], $layouts[(string) $design['id']])) {
                $families[$family] = true;
            }
        }
        $css = '[data-builder-block] [data-builder-authored-design].row{display:grid;grid-template-columns:minmax(0,1fr);gap:1rem;margin:0;padding-inline:0}'
            . '[data-builder-block] .shell[data-builder-authored-design].row{margin-inline:auto}'
            . '[data-builder-block] [data-builder-authored-design].row>*{width:auto;max-width:100%;min-width:0;margin:0}'
            . '[data-builder-authored-design][tabindex]:focus-visible{outline:3px solid var(--builder-ink);outline-offset:4px}';
        foreach (array_keys($families) as $family) {
            $provider = self::PROVIDERS[$family];
            $css .= self::pageStyles($provider::css(), $layouts);
        }
        return $css;
    }

    /**
     * The catalog providers emit individual rules as single lines. Only
     * specialize a whole rule rooted in a positive layout selector. Keep
     * lists of selectors, multiline rules, at-rules and shared styles intact.
     * Never insert markup or a user-supplied value into the stylesheet.
     *
     * @param array<array-key,true> $layouts
     */
    private static function pageStyles(string $css, array $layouts): string
    {
        $attribute = '\[data-layout="[a-z0-9_-]+"\]';
        $scope = '(?:' . $attribute . '|:is\(' . $attribute . '(?:,' . $attribute . ')+\))';
        $rule = '~(?:\A|(?<=[{}]\n))([ \t]*\[data-builder-block\])(' . $scope . ')([^,{}\r\n]*\{[^{}\r\n]*\}[ \t]*)(?=\n|\z)~';

        return preg_replace_callback($rule, static function (array $rule) use ($layouts): string {
            preg_match_all('/\[data-layout="([a-z0-9_-]+)"\]/', $rule[2], $selectors);
            $keep = [];
            foreach ($selectors[1] as $i => $layout) {
                if (isset($layouts[$layout])) {
                    $keep[] = $selectors[0][$i];
                }
            }
            if ($keep === []) {
                return '';
            }
            if (count($keep) === count($selectors[0])) {
                return $rule[0];
            }
            return $rule[1] . ':is(' . implode(',', $keep) . ')' . $rule[3];
        }, $css) ?? $css;
    }
}
