<?php

declare(strict_types=1);

namespace App\Services;

/** Editorial resources are public, fixed, and independent of customer or plan data. */
final class PublicLearningLibrary
{
    /** @return array<string, array{category:string,title:string,description:string,minutes:int,intro:string,sections:list<array{title:string,body:string,example:string}>,checklist:list<string>}> */
    public static function articles(): array
    {
        return [
            'first-screen' => [
                'category' => 'Writing for the web',
                'title' => 'Give the first screen one job.',
                'description' => 'Write a homepage headline and next step that answer a real visitor’s question.',
                'minutes' => 4,
                'intro' => 'Your homepage only has a moment to orient someone. Start with what a visitor needs to know, not everything you want them to learn about your business.',
                'sections' => [
                    ['title' => 'Begin with the visitor’s task.', 'body' => 'Imagine a person arriving from search, a recommendation or a saved link. Write down the question they are trying to answer. Choose one task that matters most and describe it in the words they would actually use.', 'example' => 'A florist could lead with “Friday flowers for local pickup” instead of “Welcome to our studio.” The first version tells a visitor both what is offered and how they can get it.'],
                    ['title' => 'Give the action an honest label.', 'body' => 'Choose the next step that your website is ready to support. If people send an inquiry rather than make a purchase, the button should say that. Keep the details needed to make a decision nearby, without forcing the visitor to read a long introduction.', 'example' => '“Ask about pickup” sets a different expectation from “Buy now.” A service page might use “Request a quote” and explain what happens after someone submits the form.'],
                    ['title' => 'Try it on a narrow screen.', 'body' => 'Open the page on your phone and at a larger text size. Read only the heading, the sentence below and the first action. If something important disappears or the action gets pushed away by an unnecessary paragraph, revise the copy.', 'example' => 'Ask a friend what they think the business offers and what would happen if they clicked the button. If their answer differs from yours, revise the label before the design.'],
                ],
                'checklist' => ['The headline names a real offer.', 'The next step describes its destination.', 'Important location or availability details are in readable text.', 'The page still makes sense on a phone.'],
            ],
            'phone-friendly-photos' => [
                'category' => 'Photography',
                'title' => 'Make one photo work twice.',
                'description' => 'Choose a useful focal point, then check the wide and narrow presentation of each image.',
                'minutes' => 5,
                'intro' => 'An image belongs on your website because it helps someone understand your business. A beautiful photograph is not enough if its useful detail vanishes on a phone.',
                'sections' => [
                    ['title' => 'Pick a photo that answers a question.', 'body' => 'Before choosing a photo, decide what it should communicate. Use images you own or have permission to publish. Avoid placing essential facts such as an address, opening time or price inside the image.', 'example' => 'A café entrance photo can show where visitors should enter. Opening hours belong in the surrounding text, not only in a photograph of the sign.'],
                    ['title' => 'Prepare the crop without losing context.', 'body' => 'Make a copy of your image. Compare a wide composition with a tall one and keep the subject visible in both. Leave space around the important detail if a design may crop its edges. Do not assume a tiny preview represents every device.', 'example' => 'A landscape of a repair workshop might crop out the technician’s workbench on a phone. Try a tighter crop centered on the bench, or use a different image for that layout.'],
                    ['title' => 'Describe what the image adds.', 'body' => 'Where a picture conveys information, describe that information in a short text alternative. Avoid repeating the adjacent caption. Decorative images can have an empty alternative so a screen reader does not announce unnecessary material.', 'example' => '“The entrance is beneath the striped awning beside the ramp” helps someone understand the photo. “Photo of shop photo” does not.'],
                ],
                'checklist' => ['I have permission to publish this image.', 'The useful detail survives wide and narrow crops.', 'Essential facts are also in page text.', 'Informative images have meaningful descriptions.'],
            ],
            'visitor-preflight' => [
                'category' => 'Before you share',
                'title' => 'Walk the page like a visitor.',
                'description' => 'Use a repeatable preflight routine to spot broken links, missing details and awkward mobile layouts.',
                'minutes' => 6,
                'intro' => 'A polished page is one that helps a visitor finish a task. Before sharing it, try the site as a person who does not know where everything is.',
                'sections' => [
                    ['title' => 'Start with a real task.', 'body' => 'Write down two or three realistic visitor goals. Begin from the home page and try to reach each destination without using your knowledge of the website editor. Check that navigation labels make sense out of context.', 'example' => 'A visitor could look for a school’s enrollment steps, a shop’s opening hours or an installer’s estimate request. These are better test goals than “look at every page.”'],
                    ['title' => 'Check facts and destinations.', 'body' => 'Read prices, locations, dates, delivery terms and contact promises against your own records. Follow links to confirm they lead to the intended page or contact destination. Check the footer and any confirmation wording; avoid sending real messages or placing orders just to test navigation.', 'example' => 'A service page may say “Call for a quote” while a button opens an old email address. Fix the mismatch before asking someone to use the site.'],
                    ['title' => 'Test the reading and control experience.', 'body' => 'Use a small screen, enlarged text and keyboard navigation. Check that a focus indicator remains visible and the page can move without sideways scrolling. If your tools offer a saved preview or publication review, confirm the exact version before making it available.', 'example' => 'Tab from the navigation to the contact button. If a menu cannot open or close using the keyboard, resolve the problem before publishing.'],
                ],
                'checklist' => ['A visitor can complete the main task.', 'Links and contact details are current.', 'Buttons describe what will happen.', 'Text and keyboard navigation work at enlarged sizes.'],
            ],
            'moving-an-existing-website' => [
                'category' => 'Changing providers',
                'title' => 'Keep your existing site safe before moving.',
                'description' => 'Make a practical inventory of your domain, website and business email before planning a move.',
                'minutes' => 6,
                'intro' => 'Moving an existing website is different from starting a new one. A careful inventory helps you preserve the things your visitors and colleagues already depend on while you work on a new version.',
                'sections' => [
                    ['title' => 'Know what you control.', 'body' => 'Record where the domain is registered, who manages the website and which service handles your business email. Save your current DNS records privately, including the entries used for mail. Keep account access and recovery details secure; do not share passwords in an inventory or public article.', 'example' => 'A local shop may have a domain registered with one company, website hosting with another and email with a third. Write down all three before asking anyone to plan a move.'],
                    ['title' => 'Keep an independent copy and a list of important pages.', 'body' => 'Preserve an authorized backup of your current website and, where applicable, its content and data. Check that you can retrieve the backup. List important page addresses, business details and forms, along with the destination each visitor relies on. A future design should not strand someone who follows an existing bookmark.', 'example' => 'A workshop company might inventory its service pages, booking inquiry, privacy information and opening hours. Its contact destination and important old page addresses are part of the move, not just the homepage.'],
                    ['title' => 'Review the replacement before changing the live site.', 'body' => 'Ask what preview or migration options are actually available for your website before you commit. Check the replacement on a phone and desktop, review links and contact destinations, and plan a way to recover if something goes wrong. Keep the existing site and email working until a separately reviewed change is ready; a website move does not automatically require moving email.', 'example' => 'If your new site is missing a useful service page, finish and review the page first. Agree on who handles the change and how you will verify the site and email afterwards.'],
                ],
                'checklist' => ['I know who manages the domain, website and email.', 'A retrievable backup and important page addresses are recorded.', 'The replacement and main visitor actions are reviewed.', 'A separate change and recovery plan protects the live website and email.'],
            ],
            'plan-your-first-website' => [
                'category' => 'Getting started',
                'title' => 'Plan a small website that can grow.',
                'description' => 'Choose a manageable first set of pages and a clear purpose for each one.',
                'minutes' => 5,
                'intro' => 'You do not need dozens of pages on the first day. A few intentional pages with clear, accurate information are easier to maintain and more useful than unfinished sections.',
                'sections' => [
                    ['title' => 'Map the first three pages.', 'body' => 'Start with a home page explaining what you do, a detail page for the offer visitors ask about most, and a way to contact you or take the next step. Give each page a distinct job so the same introduction does not appear everywhere.', 'example' => 'A mobile bicycle repair business might choose Home, Repair services and Contact. The service page explains what repairs are offered; the contact page explains the area served and how to request an appointment.'],
                    ['title' => 'Gather content before choosing a layout.', 'body' => 'Collect the business name, current contact information, service descriptions, accurate policies and a small set of authorized photos. Keep drafts of the copy separate from the pictures. This makes replacing a design easier when you decide to change how a page looks.', 'example' => 'Instead of starting with a blank template, prepare one headline, two short paragraphs and a clear action for every page. You can then choose a design that supports the content.'],
                    ['title' => 'Create a realistic launch boundary.', 'body' => 'Decide what you actually need on day one. If an order or booking system is not ready, provide a truthful way to inquire instead. On an eligible Builder plan, review your saved changes before publishing. Compare the current available plans and terms separately before placing an order.', 'example' => 'A bakery might begin with a menu and pickup inquiry rather than promising online payments or same-day delivery. Add those features when the business is ready to support them.'],
                ],
                'checklist' => ['Every planned page has a useful job.', 'Content and images are ready to edit.', 'All launch promises match what the business can deliver.', 'The main visitor action is straightforward.'],
            ],
        ];
    }
}
