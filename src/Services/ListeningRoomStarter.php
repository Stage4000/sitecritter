<?php

declare(strict_types=1);

namespace App\Services;

final class ListeningRoomStarter
{
    public const ACCENT = '#6234a8';

    /** @return list<array<string,mixed>> */
    public static function pages(): array
    {
        return [
            StarterPage::make('Home', '/', self::ACCENT, 'Discover intimate live music and the stories behind the songs.', [
                StarterPage::hero('hero-editorial-masthead', 'Hear the room change', 'A listening room for curious ears',
                    'A bow catches a string. A chair creaks. Then the whole room goes quiet. Pull up a seat for a night of original music.', 'Find your sound', '/sessions', illustrated: true),
                ['type' => 'facts', 'heading' => 'The shape of an evening', 'style' => ['layout' => 'outcome-ledger', 'tone' => 'dark'],
                    'facts' => [
                        ['value' => 'Solo set', 'label' => 'An opening voice'],
                        ['value' => 'Conversation', 'label' => 'The story behind a song'],
                        ['value' => 'Collaboration', 'label' => 'A closing piece together'],
                    ]],
                ['type' => 'cta', 'heading' => 'Coming for the first time?', 'body' => 'Get a feel for the space or ask about a particular performance.',
                    'style' => ['layout' => 'action-ticket'], 'button' => ['label' => 'Plan a visit', 'url' => '/visit']],
            ]),
            StarterPage::make('Sessions', '/sessions', self::ACCENT, 'Choose between acoustic sets, improvised music and conversations with songwriters.', [
                StarterPage::hero('hero-compact-directory-header', 'A different kind of night out', 'Session guide',
                    'Start with the kind of sound you like. Ask us for upcoming dates and the line-up before making plans.', 'Ask about a session', '/visit'),
                ['type' => 'cards', 'heading' => 'Listen for', 'style' => ['layout' => 'featured-deck', 'tone' => 'tint'],
                    'items' => [
                        ['heading' => 'Stripped back', 'body' => 'A single instrument, a familiar melody and a new arrangement built around the room.'],
                        ['heading' => 'First takes', 'body' => 'Players trade short phrases until a piece emerges. No two sets sound alike.'],
                        ['heading' => 'In the notebook', 'body' => 'A songwriter plays a first draft and a finished version, with a few detours along the way.'],
                    ]],
                ['type' => 'features', 'heading' => 'Ask us about', 'style' => ['layout' => 'workshop-board'],
                    'items' => ['The next line-up', 'Doors and set times', 'Age guidance', 'Seating and access']],
            ]),
            StarterPage::make('Visit', '/visit', self::ACCENT, 'Ask about an evening, seating arrangements and access before a visit.', [
                StarterPage::hero('hero-invitation-broadside', 'Your first night here', 'Before the doors open',
                    'Tell us which session caught your ear. We can talk through arrival, seating and what to expect between sets.', 'Compare sessions', '/sessions'),
                ['type' => 'faq', 'heading' => 'At the door', 'style' => ['layout' => 'policy-sidebar'],
                    'entries' => [
                        ['question' => 'How do I find the show time?', 'answer' => 'Share the session name below so we can check the latest programme with you.'],
                        ['question' => 'Can I ask about access?', 'answer' => 'Yes. Tell us what you need to know about entrances or seating. You do not need to share any medical information.'],
                    ]],
                StarterPage::inquiry('Ask the host', 'Include the name of the session and your question. This form cannot reserve a seat.',
                    'Send a question', 'Your question was recorded. No ticket has been issued.'),
            ]),
        ];
    }
}
