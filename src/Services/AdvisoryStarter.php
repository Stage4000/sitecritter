<?php

declare(strict_types=1);

namespace App\Services;

final class AdvisoryStarter
{
    public const ACCENT = '#24489a';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Home', '/', self::ACCENT, 'Independent facilitation for small teams choosing where to spend their next quarter.', [
                StarterPage::hero('hero-frontispiece-brief', 'A room for decisions', 'Independent facilitation',
                    'Two good ideas. One team to do the work. We help small companies choose a direction and put the trade-offs in writing.',
                    'Compare formats', '/services', spacing: 'compact') + StarterPage::artwork('/assets/builder-demos/advisory-hero.webp'),
                ['type' => 'process', 'heading' => 'Inside a decision session', 'style' => ['layout' => 'briefing-ribbon', 'tone' => 'tint'],
                    'steps' => [
                        ['heading' => 'Set the question', 'body' => 'Give the decision a deadline and name the person who will make the call.'],
                        ['heading' => 'Test each option', 'body' => 'Use the same yardstick for both proposals. Identify the evidence that would change your mind.'],
                        ['heading' => 'Leave a record', 'body' => 'Keep the choice, the reasons and a date to check back on a single page.'],
                    ]],
                ['type' => 'cta', 'heading' => 'Which question keeps coming back?', 'body' => 'Bring the one that has followed you from meeting to meeting.',
                    'style' => ['layout' => 'section-cta-consultation-statement', 'tone' => 'dark'],
                    'button' => ['label' => 'Write a short brief', 'url' => '/contact']],
            ]),
            StarterPage::make('Services', '/services', self::ACCENT, 'Choose a working session for two leads or a facilitated workshop for the whole team.', [
                StarterPage::hero('hero-project-brief', 'Who needs to be in the room?', 'Ways to work together',
                    'Start small if the choice belongs to two people. Bring the wider team when the decision changes how everyone works.',
                    'Discuss the scope', '/contact', tone: 'dark', spacing: 'compact') + StarterPage::artwork('/assets/builder-demos/advisory-detail.webp'),
                ['type' => 'cards', 'heading' => 'Two formats', 'style' => ['layout' => 'service-matrix', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'A working session', 'body' => 'Two leads, 90 minutes and one choice between concrete options. We send a decision note and a list of open questions.'],
                        ['heading' => 'A team workshop', 'body' => 'A half day for up to eight people. We gather views beforehand, facilitate the discussion and map the first two weeks of work.'],
                    ]],
                ['type' => 'faq', 'heading' => 'Before we meet', 'style' => ['layout' => 'policy-sidebar'],
                    'entries' => [
                        ['question' => 'Can we work remotely?', 'answer' => 'Yes. We send an agenda and a shared document in advance so everyone can contribute in writing.'],
                        ['question' => 'How do we agree on cost?', 'answer' => 'We send a fixed fee with the agenda, preparation and follow-up listed separately. You review the scope before committing.'],
                    ]],
            ]),
            StarterPage::make('Contact', '/contact', self::ACCENT, 'Tell us about a team decision, who is involved and when you need an answer.', [
                StarterPage::hero('hero-editorial-masthead', 'What are you weighing up?', 'A first conversation',
                    'A sentence is plenty. For example, “Should we open a second studio this year or build a bigger team here?”',
                    'Write a brief', '#contact', spacing: 'normal'),
                StarterPage::inquiry('Send a decision brief', 'Include the choice, the size of your team and the month you need to decide. Leave out names of clients and confidential figures.',
                    'Send brief', 'We received your brief. We’ll discuss fit and scope before scheduling any work.'),
                ['type' => 'facts', 'heading' => 'The first call', 'style' => ['layout' => 'ledger', 'spacing' => 'compact'],
                    'facts' => [
                        ['label' => 'Time to allow', 'value' => '20 minutes'],
                        ['label' => 'Who joins', 'value' => 'Project lead'],
                        ['label' => 'Preparation', 'value' => 'One question'],
                    ]],
            ]),
        ];
    }
}
