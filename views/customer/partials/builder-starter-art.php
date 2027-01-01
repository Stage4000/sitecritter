<?php
$starterCategory = strtolower(trim((string) $starter['category']));
$starterIllustration = match ($starterCategory) {
    'consulting' => 'advisory-hero',
    'automotive repair' => 'auto-hero',
    'automotive inspection' => 'auto-detail',
    'lodging and tourism' => 'stay-hero',
    'food and catering' => ($starter['name'] ?? null) === 'Supper Club and Private Dining' ? 'cover-supper-hero' : 'table-detail',
    'architectural photography' => 'cover-courtyard-hero',
    'baking classes' => 'cover-bakery-detail',
    'creative studios' => ($starter['name'] ?? null) === 'Textile Design Studio' ? 'cover-cloth-check' : null,
    'travel and lodging' => ($starter['name'] ?? null) === 'Walking Holiday Guide' ? 'cover-walk-river' : null,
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
            <path fill="#f7ddb0" d="M0 0h360v144H0z"/>
            <circle fill="#f9ae57" cx="122" cy="68" r="57"/>
            <path fill="#73313a" d="M0 119h360v25H0z"/>
            <path fill="#ba4732" d="M43 47h60v10c-1 15 28 16 27 39-1 11-8 19-19 23H36c-10-9-14-19-12-28C28 73 43 72 43 57z"/>
            <path fill="none" stroke="#ffb57c" stroke-width="5" d="M27 86q46 13 100 0M27 101q46 13 99 0"/>
            <path fill="#255952" d="M195 20h48v9c-15 12-10 21 4 31 20 15 23 40 6 59h-68c-17-19-14-44 6-59 14-10 19-19 4-31z"/>
            <path fill="none" stroke="#ffedc9" stroke-width="4" d="M193 111q-14-25 7-42m11-6q-16 16-5 48m16 0V60m13 3q16 16 5 48"/>
            <path fill="#f17a53" d="M265 76h76a38 43 0 0 1-76 0"/>
            <path fill="#fff7d3" d="m155 47 5 16 16 5-16 5-5 16-5-16-16-5 16-5z"/>
        <?php break; case 'automotive repair': ?>
            <path fill="#192e43" d="M0 0h360v144H0z"/>
            <path fill="#e6542f" d="M0 0h132L79 144H0zm154 0h13l-53 144h-13z"/>
            <g transform="rotate(-18 228 72)">
                <circle cx="228" cy="72" r="82" fill="#0c1929"/>
                <circle cx="228" cy="72" r="64" fill="#ffe5c3"/>
                <circle cx="228" cy="72" r="49" fill="#40536d"/>
                <path stroke="#ffe5c3" stroke-width="13" d="M228 17v110m-55-55h110m-94-39 78 78m0-78-78 78"/>
                <circle cx="228" cy="72" r="20" fill="#182e43"/>
                <circle cx="228" cy="72" r="9" fill="#ffa139"/>
            </g>
            <path stroke="#ffedcd" stroke-width="5" d="M15 50h112M57 69h53m-81 19h58"/>
            <path fill="#ffa139" d="M316 15h16v16h-16zm16 16h16v16h-16zm-16 16h16v16h-16z"/>
        <?php break; case 'consulting': ?>
            <path fill="#184845" d="M0 0h360v144H0z"/>
            <path fill="#32847a" d="M0 110h82V80h80V47h80V16h78v128H0z"/>
            <path stroke="#8ad8a7" stroke-width="2" d="M40 0v144M120 0v144M200 0v144M280 0v144" stroke-dasharray="2 5"/>
            <path fill="none" stroke="#fff1d3" stroke-width="7" stroke-linejoin="round" d="m21 116 99-63 80 38 84-67m-34 1 34-1-6 34"/>
            <circle fill="#ffb057" cx="120" cy="53" r="15"/>
            <circle fill="#ffb057" cx="200" cy="91" r="15"/>
            <circle fill="#ffe3a0" cx="321" cy="138" r="48"/>
        <?php break; case 'creative studios': ?>
            <path fill="#153d42" d="M0 0h360v144H0z"/>
            <g transform="rotate(-17 165 74)">
                <path fill="#e27964" d="M57-50h77v251H57z"/>
                <path fill="#f6c759" d="M148-50h76v251h-76z"/>
                <path fill="#67948c" d="M238-50h77v251h-77z"/>
                <path stroke="#ffeed7" stroke-width="33" d="M-35 24h406M-35 91h406M-35 158h406"/>
                <path stroke="#e27964" stroke-width="77" d="M96 5v38m0 96v38"/>
                <path stroke="#67948c" stroke-width="77" d="M276 5v38m0 96v38"/>
                <path stroke="#f6c759" stroke-width="76" d="M186 72v38"/>
                <path stroke="#163d42" stroke-width="2" stroke-dasharray="4 4" d="M63-30v220m91-220v220m91-220v220"/>
            </g>
        <?php break; case 'flowers and events': ?>
            <path fill="#542b54" d="M0 0h360v144H0z"/>
            <path fill="none" stroke="#86bd8f" stroke-width="6" d="M172 159 78 47m94 112L294 51M175 155l8-88"/>
            <path fill="#add7af" d="M162 143Q57 151 34 103q85-15 128 40m30-4q75-49 146-20-39 37-146 20"/>
            <g fill="#fb9287">
                <ellipse cx="177" cy="54" rx="23" ry="60"/>
                <ellipse cx="177" cy="54" rx="23" ry="60" transform="rotate(60 177 54)"/>
                <ellipse cx="177" cy="54" rx="23" ry="60" transform="rotate(120 177 54)"/>
            </g>
            <circle cx="177" cy="54" r="18" fill="#ffd574"/>
            <path fill="#ffe1bd" d="M42 30q27 10 27 25 0-24 17-40 10 26 3 41 18-20 26-17-2 44-36 44T42 30"/>
            <path fill="#f8b645" d="m283 9 9 22 21-10-10 22 22 9-23 8 9 22-22-11-9 23-8-23-23 10 11-22-21-9 22-8-9-23 22 12z"/>
            <circle cx="282" cy="51" r="12" fill="#a43750"/>
        <?php break; case 'food and catering': ?>
            <path fill="#833049" d="M0 0h360v144H0z"/>
            <path fill="#a74555" d="M20 0h126l-28 144H0zm215 0h125v144H207z"/>
            <circle cx="178" cy="72" r="84" fill="#ffebc4"/>
            <circle cx="178" cy="72" r="65" fill="#e68e48"/>
            <circle cx="178" cy="72" r="59" fill="#fff2d9"/>
            <path fill="#367264" d="M165 73q-42 0-38-36 36-2 38 36m2 11q-19 34-34 11-12-20 34-11m16-24q8-44 36-25-2 26-36 25"/>
            <circle cx="175" cy="68" r="17" fill="#e75635"/>
            <circle cx="205" cy="89" r="20" fill="#ffb04a"/>
            <circle cx="164" cy="109" r="11" fill="#d55539"/>
            <path stroke="#ffcf85" stroke-width="5" stroke-linecap="round" d="M54 29v27q10 12 20 0V29M64 30v86m226-87v86" fill="none"/>
            <ellipse fill="#ffcf85" cx="290" cy="45" rx="13" ry="21"/>
        <?php break; case 'live music': ?>
            <path fill="#3a205e" d="M0 0h360v144H0z"/>
            <g stroke="#b796f2" stroke-width="7" stroke-linecap="round">
                <path d="M12 65v14m14-37v60m14-72v84m14-64v44m14-28v12m14-42v72m14-53v34m171-35v36m14-20v4m14-49v94m14-73v52m14-61v70m14-46v22m14-14v10"/>
            </g>
            <circle cx="180" cy="72" r="85" fill="#161534"/>
            <g stroke="#614894" stroke-width="2" fill="none">
                <circle cx="180" cy="72" r="74"/><circle cx="180" cy="72" r="65"/><circle cx="180" cy="72" r="56"/><circle cx="180" cy="72" r="47"/>
            </g>
            <circle cx="180" cy="72" r="33" fill="#fa876d"/>
            <circle cx="180" cy="72" r="8" fill="#24182e"/>
            <path d="M246 0v52l-36 54" fill="none" stroke="#f7d776" stroke-width="6"/>
            <path stroke="#ffe8b0" stroke-width="13" d="m218 93-14 21"/>
        <?php break; case 'lodging and tourism': ?>
            <path fill="#f9ce8f" d="M0 0h360v144H0z"/>
            <circle fill="#ef8050" cx="234" cy="49" r="40"/>
            <path fill="#528174" d="m0 26 122 61 92 8 146-67v116H0z"/>
            <path fill="#163f42" d="M0 120q106-24 196 0t164-24v48H0z"/>
            <path fill="#a54532" d="M116 83h117v40H116z"/>
            <path fill="#fff2d6" d="M98 90 175 22l76 68z"/>
            <path fill="#772c2a" d="m128 90 47-44 47 44z"/>
            <path fill="#ffc66f" d="M131 96h19v18h-19zm69 0h19v18h-19z"/>
            <path fill="#173f42" d="M164 93h23v30h-23zM51 20 22 84h13l-20 36h70L65 84h14zm244 18-26 54h12l-16 26h59l-14-26h12z"/>
            <path fill="#ffdfa5" d="M164 123h23l19 21h-62z"/>
        <?php break; case 'travel and lodging': ?>
            <path fill="#bbdcca" d="M0 0h360v144H0z"/>
            <circle fill="#f98a5c" cx="258" cy="45" r="35"/>
            <path fill="#457f81" d="M-15 113 103 11l60 62 41-35 91 77z"/>
            <path fill="#faf1ce" d="m58 50 45-39 34 36-30-8-13 16-6-12z"/>
            <path fill="#245147" d="M0 84q141 82 360-35v95H0z"/>
            <path fill="#ebae60" d="M0 124q88-66 202-13t158 10v23H0z"/>
            <path stroke="#fff0c8" fill="none" stroke-dasharray="7 6" stroke-width="4" d="M32 151q72-58 137-28t155-27"/>
            <path fill="#a5402c" d="M318 99q-20-27-20-37a20 20 0 0 1 40 0q0 10-20 37"/>
            <circle fill="#ffedbd" cx="318" cy="62" r="8"/>
        <?php break; default: ?>
            <path fill="#342b49" d="M0 0h360v144H0z"/>
            <circle cx="121" cy="72" r="57" fill="#f3ab96"/>
            <path fill="#f8e4cd" d="m185 15 114 114H185z"/>
    <?php endswitch; ?>
</svg>
<?php endif; ?>
