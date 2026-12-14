<?php
$starterCategory = strtolower(trim((string) $starter['category']));
$starterIllustration = match ($starterCategory) {
    'consulting' => 'advisory-hero',
    'automotive repair' => 'auto-hero',
    'lodging and tourism' => 'stay-hero',
    'food and catering' => 'table-detail',
    default => null,
};
?>
<?php if ($starterIllustration !== null): ?>
<img class="starter-art" loading="lazy" decoding="async" width="360" height="144" alt=""
     style="aspect-ratio:5/2;object-fit:cover" src="/assets/builder-demos/<?= e($starterIllustration) ?>.webp">
<?php else: ?>
<svg class="starter-art" viewBox="0 0 360 144" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">
    <?php switch ($starterCategory):
        case 'consultants and freelancers': ?>
            <path fill="#202849" d="M0 0h360v144H0z"/>
            <circle fill="#fb8765" cx="278" cy="72" r="65"/>
            <path fill="#ced4ff" d="M29 144V72a58 58 0 0 1 116 0v72z"/>
            <path fill="#5664da" d="M68 144V91a39 39 0 0 1 78 0v53z"/>
            <path fill="#fff3da" d="m167 25 11 34 35 11-35 11-11 35-11-35-35-11 35-11z"/>
            <path fill="none" stroke="#202849" stroke-width="4" d="m246 79 27-27-7 42 35-35-6 34 30-28"/>
        <?php break; case 'events and education': ?>
            <path fill="#e8dfff" d="M0 0h360v144H0z"/>
            <circle cx="20" cy="133" r="82" fill="#fb855a"/>
            <path fill="#be3c68" d="m308 2 10 30 28-15-14 29 28 10-28 9 14 29-28-14-10 30-10-30-28 14 14-29-30-9 30-10-14-29 28 15z"/>
            <g transform="rotate(-12 178 72)">
                <path fill="#56329c" d="M73 26h206v34a12 12 0 0 0 0 24v34H73V84a12 12 0 0 0 0-24z"/>
                <path stroke="#f7eacd" stroke-width="3" stroke-dasharray="5 5" d="M225 26v92"/>
                <path stroke="#f7eacd" stroke-width="7" d="M101 50h97m-97 17h66m-66 27h37"/>
                <circle fill="#ffb04d" cx="250" cy="73" r="12"/>
            </g>
        <?php break; case 'fitness and wellness': ?>
            <path fill="#133d36" d="M0 0h360v144H0z"/>
            <path stroke="#acd970" stroke-width="11" fill="none" d="M-10 147 88 49q49-49 98 0l35 35q32 32 64 0l90-90M-10 174 100 64q37-37 74 0l35 35q44 44 88 0l90-90M-10 201 112 79q25-25 50 0l35 35q56 56 112 0l90-90"/>
            <circle fill="#fbac85" cx="242" cy="38" r="32"/>
        <?php break; case 'local service businesses': ?>
            <path fill="#ffd880" d="M0 0h360v144H0z"/>
            <path fill="#315087" d="M76 66h208v78H76z"/>
            <path fill="#fff4dc" d="M94 83h90v61H94zM201 83h55v41h-55z"/>
            <path fill="#df553a" d="M80 19h200l23 37a17.5 17.5 0 0 1-35 0 17.5 17.5 0 0 1-35 0 17.5 17.5 0 0 1-35 0 17.5 17.5 0 0 1-35 0 17.5 17.5 0 0 1-35 0 17.5 17.5 0 0 1-35 0 18 18 0 0 1-36 0z"/>
            <path fill="#fff4dc" d="M109 19h28l-9 37a17.5 17.5 0 0 1-35 0zM166 19h28l4 37a17.5 17.5 0 0 1-35 0zM223 19h28l17 37a17.5 17.5 0 0 1-35 0z"/>
            <path stroke="#315087" stroke-width="5" d="M139 83v61m89-61v41"/>
        <?php break; case 'nonprofits': ?>
            <path fill="#f3d9c6" d="M0 0h360v144H0z"/>
            <circle fill="#ff8c58" cx="197" cy="68" r="63"/>
            <path fill="#34634b" d="M0 119Q90 49 190 144H0zM360 83Q287 49 186 144h174z"/>
            <path fill="#153f36" d="M176 144q-8-108-88-111 6 74 88 73Q180 9 266 16q-10 70-81 73l-2 55z"/>
            <path fill="none" stroke="#fbeedc" stroke-width="3" d="M180 144q9-68 59-105m-60 78q-17-40-65-65"/>
        <?php break; case 'pet care': ?>
            <path fill="#ffbc94" d="M0 0h360v144H0z"/>
            <path fill="#684334" d="M114 22Q70 13 51 88q5 39 57 3zM223 22q44-9 63 66-5 39-57 3z"/>
            <path fill="#fff1d5" d="M93 144V78Q93 5 169 5q76 0 76 73v66z"/>
            <ellipse fill="#da7849" cx="206" cy="66" rx="31" ry="42"/>
            <g fill="#432e32"><circle cx="131" cy="66" r="7"/><circle cx="205" cy="66" r="7"/><path d="M151 88q17-8 34 0-2 16-17 17-15-1-17-17"/></g>
            <path fill="none" stroke="#432e32" stroke-width="4" d="M142 112q13 11 26-7 13 18 26 7"/>
            <path fill="#fff1d5" d="m312 18 5 15 15 5-15 5-5 15-5-15-15-5 15-5z"/>
        <?php break; case 'products and startups': ?>
            <path fill="#102f4e" d="M0 0h360v144H0z"/>
            <g transform="rotate(-18 180 72)" fill="none" stroke="#62c8cb" stroke-width="2"><ellipse cx="180" cy="72" rx="169" ry="38"/><ellipse cx="180" cy="72" rx="135" ry="51"/></g>
            <path fill="#cff6ee" d="m180 6 66 34-66 35-66-35z"/>
            <path fill="#51b3c6" d="m114 40 66 35v64l-66-34z"/>
            <path fill="#3573be" d="m246 40-66 35v64l66-34z"/>
            <circle fill="#fd945b" cx="291" cy="13" r="11"/>
        <?php break; case 'real estate': ?>
            <path fill="#b9dcd4" d="M0 0h360v144H0z"/>
            <circle fill="#fff2b2" cx="252" cy="49" r="41"/>
            <path fill="#427171" d="M0 112 101 56l91 53 98-49 70 22v62H0z"/>
            <path fill="#fcf0d6" d="m82 82 73-65 73 65v62H82z"/>
            <path fill="#d97252" d="m155 17 94 22 52 54-73-11z"/>
            <path fill="#9a4839" d="m228 82 73 11v51h-73z"/>
            <path fill="#203e42" d="M133 144V93a22 22 0 0 1 44 0v51zm113-41h31v22h-31z"/>
        <?php break; case 'restaurants and cafes': ?>
            <path fill="#a02f28" d="M0 0h360v144H0z"/>
            <path stroke="#cd5641" stroke-width="14" stroke-dasharray="14 14" d="M0 7h360M14 21h346M0 137h360M14 123h346"/>
            <ellipse cx="178" cy="118" rx="100" ry="14" fill="#f6a34f"/>
            <path fill="none" stroke="#ffefcf" stroke-width="12" d="M240 57q54-9 35 23-9 15-49 11"/>
            <path fill="#ffefcf" d="M104 46h146q-2 73-73 73t-73-73"/>
            <ellipse cx="177" cy="47" rx="69" ry="12" fill="#522d26"/>
            <path fill="none" stroke="#ffe1bc" stroke-width="4" d="M166 34q9-8 0-16t0-16m22 32q9-8 0-16t0-16"/>
        <?php break; case 'retail and culture': ?>
            <path fill="#f4c779" d="M0 0h360v144H0z"/>
            <path fill="#9b352a" d="M63 33h38v100H63zM149 49h35v84h-35z"/>
            <path fill="#274850" d="M103 13h42v120h-42zM189 20h26v113h-26z"/>
            <path fill="#fef0d4" d="m216 34 33-13 39 99-33 13z"/>
            <path stroke="#f4c779" stroke-width="5" d="M70 45h24m-24 8h24m18 65h24m20-55h21m18 41h14"/>
            <path fill="#713928" d="M0 133h360v11H0z"/>
        <?php break; case 'arts and education': ?>
            <path fill="#f9d6a4" d="M0 0h360v144H0z"/>
            <circle fill="#f2a14f" cx="225" cy="74" r="60"/>
            <path fill="#5a2e35" d="M0 111h360v33H0z"/>
            <path fill="#b74423" d="M73 119Q43 83 81 52L99 37V15h49v22l18 15q38 31 8 67z"/>
            <path stroke="#f9d6a4" fill="none" stroke-width="5" d="M69 66q54 20 109 0M65 79q58 19 117 0"/>
            <path fill="#175854" d="M178 79h112q0 50-56 50t-56-50"/>
            <path stroke="#175854" stroke-width="12" fill="none" d="M282 87q42 0 15 20h-21"/>
            <path stroke="#fff3d9" stroke-width="3" fill="none" d="M223 65q12-10 0-20t0-20m20 40q12-10 0-20t0-20"/>
        <?php break; case 'flowers and events': ?>
            <path fill="#ffe0d7" d="M0 0h360v144H0z"/>
            <path fill="#195949" d="M134 144q-69-6-89-78 80-1 89 78m62 0q42-85 111-78-19 77-111 78"/>
            <path stroke="#195949" stroke-width="6" fill="none" d="m148 144 23-73m8 73 55-93"/>
            <g transform="translate(154 60) rotate(25)" fill="#c42c4d">
                <ellipse rx="22" ry="54"/><ellipse rx="54" ry="22"/>
                <circle fill="#fbbf40" r="16"/>
            </g>
            <path fill="#ff925c" d="M202 16l26 12 11-22 13 22 25-12q0 55-37 55t-38-55"/>
            <circle cx="69" cy="33" r="13" fill="#f8b436"/>
        <?php break; case 'live music': ?>
            <path fill="#232034" d="M0 0h360v144H0z"/>
            <path stroke="#ffab88" stroke-width="6" d="M18 53v38m16-54v70m16-88v106m16-72v38m16-25v12m16-39v66m16-50v34"/>
            <circle fill="#da6645" cx="225" cy="72" r="94"/>
            <circle fill="#231c36" cx="225" cy="72" r="67"/>
            <g fill="none" stroke="#696186" stroke-width="2">
                <circle cx="225" cy="72" r="56"/><circle cx="225" cy="72" r="49"/><circle cx="225" cy="72" r="42"/>
            </g>
            <circle fill="#ffd576" cx="225" cy="72" r="26"/>
            <circle fill="#231c36" cx="225" cy="72" r="5"/>
            <path fill="none" stroke="#ffe8cd" stroke-width="7" stroke-linejoin="round" d="M330 0v63l-35 36"/>
        <?php break; case 'creative studios': ?>
            <path fill="#215050" d="M0 0h360v144H0z"/>
            <path stroke="#559c8a" stroke-width="24" d="M18 0v144M66 0v144M114 0v144M162 0v144M210 0v144M258 0v144M306 0v144M354 0v144"/>
            <path stroke="#f5cc84" stroke-width="24" d="M0 24h360M0 72h360M0 120h360"/>
            <path stroke="#215050" stroke-width="24" stroke-dasharray="24 72" stroke-dashoffset="-6" d="M0 24h360M0 120h360M48 72h312"/>
            <path fill="#d95135" d="M130 72q50-77 100 0-50 77-100 0"/>
            <circle cx="180" cy="72" r="15" fill="#fff4d0"/>
        <?php break; case 'travel and lodging': ?>
            <path fill="#ffe8c2" d="M0 0h360v144H0z"/>
            <circle fill="#ed7951" cx="211" cy="49" r="34"/>
            <path fill="#669989" d="M0 91 79 29l62 57 37-34 68 48 53-68 61 51v61H0z"/>
            <path fill="#123f41" d="M0 54q101 76 209 39 113-40 151 9v42H0z"/>
            <path fill="#ffd280" d="M123 144q-4-24 68-31 35-4 8-17 82 11 9 27-35 8-25 21z"/>
            <path fill="#123f41" d="m15 84 16-67 16 67zm28 4 14-39 14 39zm258-8 13-58 13 58zm25 5 14-73 14 73z"/>
        <?php break; default: ?>
            <path fill="#342b49" d="M0 0h360v144H0z"/>
            <circle cx="121" cy="72" r="57" fill="#f3ab96"/>
            <path fill="#f8e4cd" d="m185 15 114 114H185z"/>
    <?php endswitch; ?>
</svg>
<?php endif; ?>
