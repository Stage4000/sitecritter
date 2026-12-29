<?php

declare(strict_types=1);

namespace App\Services\BuilderHeroStyles;

use App\Services\BuilderBlockStack;

/**
 * Decorative prints for the three illustrated headers. Keep all geometry
 * local and fixed. No customer markup, linked resources or document IDs, even
 * when the same illustration is used several times on one page.
 */
final class Illustration
{
    /** @param array<mixed> $style */
    public static function render(array $style): string
    {
        $options = BuilderBlockStack::options($style, 'hero');
        if (!isset($options['illustrated'])) {
            return '';
        }
        return match ($options['layout']) {
            'hero-consultation-title-rail' => self::garden(),
            'hero-document-cover' => self::workshop(),
            'hero-editorial-masthead' => self::listeningRoom(),
            default => '',
        };
    }

    /** The central poppy and its leaves stay inside the narrow phone crop. */
    private static function garden(): string
    {
        $daisy = '';
        for ($i = 0; $i < 360; $i += 30) {
            $daisy .= '<path transform="rotate(' . $i . ')" d="M0-6Q-19-58 0-62Q19-58 0-6"/>';
        }
        $daisy .= '<circle r="15" fill="#ffa52f"/><circle r="8" fill="none" stroke="#7c3b25" stroke-width="5" stroke-dasharray="2 4"/>';

        return <<<SVG
<svg class="hero-print" aria-hidden="true" focusable="false" viewBox="0 0 1200 360" preserveAspectRatio="xMidYMid slice">
    <circle fill="#ffd084" cx="931" cy="159" r="132"/>
    <path fill="#e88c86" d="M0 136Q125 79 306 230T652 297Q899 120 1200 175V360H0Z"/>
    <path fill="#264c3c" d="M0 245Q205 165 354 281T740 270Q925 155 1200 218V360H0Z"/>
    <g fill="none" stroke="#17392e" stroke-width="6">
        <path d="M133 370Q90 248 139 134M241 380Q241 220 325 63M402 371Q420 302 380 196M553 372Q607 223 568 149M667 370Q669 187 762 54M842 369Q886 208 913 170M1034 370Q982 261 1119 53"/>
    </g>
    <path fill="#40714f" d="M250 261Q132 211 203 48Q272 120 250 261M245 324Q260 182 375 142Q332 287 245 324M525 379Q369 297 430 45Q540 120 525 379M674 304Q748 127 835 139Q803 263 674 304M1006 318Q1111 95 1221 117Q1175 258 1006 318"/>
    <path fill="#bec954" d="M115 356Q21 311 7 163Q120 209 115 356M190 355Q112 323 161 220Q211 265 190 355M556 366Q590 244 693 183Q697 315 556 366M767 369Q771 270 710 261Q669 311 767 369M995 338Q918 279 972 161Q1022 208 995 338"/>
    <g fill="none" stroke="#183e31" stroke-width="3">
        <path d="M490 243Q474 168 451 118M491 245L448 210M490 237L499 179M241 260L209 110M716 252L798 170M1042 270L1167 143M589 338L666 236M102 336L43 231"/>
    </g>
    <g transform="translate(129 151) rotate(-22) scale(1.17)" fill="#fff6dc">{$daisy}</g>
    <g transform="translate(746 99) rotate(8) scale(1.28)" fill="#fff9de">{$daisy}</g>
    <g transform="translate(1095 107) rotate(17)" fill="#f74b39">{$daisy}</g>
    <path fill="#ad2550" d="M311 106Q208 16 276 14Q311 10 332 67Q376-24 408 13Q419 32 356 97Q421 65 416 106Q412 137 328 124Q276 173 238 128Q226 95 311 106"/>
    <path fill="#ffb427" d="M316 92Q348 79 353 107T328 130T316 92"/>
    <path fill="#de3629" d="M873 191Q800 132 811 76Q856 76 899 125Q920 65 963 44Q980 113 939 168Q979 142 997 163Q949 252 873 191"/>
    <path fill="#fa624b" d="M866 179Q884 114 871 75Q928 86 938 165L905 201Z"/>
    <path fill="#ad2550" d="M860 173Q905 204 955 146Q917 238 860 173Z"/>
    <g transform="translate(573 148) rotate(-16)">
        <path fill="#c41f42" d="M-21 44C-63 88-156 39-124-18Q-114-50-69-44C-100-104-41-131 7-89C51-132 120-78 85-28C152-44 145 60 72 63C65 117-17 120-21 44"/>
        <path fill="#f8412c" d="M0 6C-33 54-78 32-92-4Q-115-67-71-82Q-11-89-7-37Q-12-106 51-115Q86-114 85-77Q114-26 25-5C121-42 141 43 88 61Q33 78 12 28Q23 131-52 94Q-96 97-81 51Q-66 20 0 6"/>
        <path fill="none" stroke="#ff9071" stroke-width="3" d="M-70-54Q-53-23-19-7M-60-62L-15-11M26-32L59-79M30-17Q65-42 68-56M22 16Q57 9 83 31M-18 29L-46 70M-26 28L-63 60"/>
        <circle fill="#311930" r="35" stroke="#311930" stroke-width="12" stroke-dasharray="3 5"/>
        <circle r="21" fill="#ffbc2e"/><circle r="12" fill="#4e3925"/>
    </g>
    <g fill="#444cba">
        <path d="M370 264Q316 191 341 143Q358 149 371 190Q387 146 411 146Q419 199 370 264"/>
        <circle cx="54" cy="45" r="16"/><circle cx="84" cy="72" r="11"/><circle cx="48" cy="85" r="11"/>
        <circle cx="804" cy="250" r="24"/><circle cx="855" cy="275" r="15"/><circle cx="830" cy="305" r="22"/>
    </g>
    <path fill="#102f29" d="M0 335Q134 295 260 377Q127 214 57 269Q229 292 282 361Q394 238 506 300Q432 341 322 360M552 380Q443 226 364 280Q398 331 552 380M890 390Q885 274 938 245Q967 319 890 390M1022 364Q1113 249 1200 260V360Z"/>
    <path fill="#fff4db" d="M169 21l6 21 20 6-20 5-6 22-6-22-19-5 19-6zM681 10l5 15 14 5-14 4-5 16-5-16-13-4 13-5zM330 264l6 18 22 6-22 5-6 20-6-20-20-5 20-6zM1054 221l4 13 14 4-14 4-4 15-5-15-14-4 14-4z"/>
</svg>
SVG;
    }

    /** Curved handles, sgraffito bands and a slip-painted cup on the bench. */
    private static function workshop(): string
    {
        return <<<'SVG'
<svg class="hero-print" aria-hidden="true" focusable="false" viewBox="0 0 480 460">
    <circle fill="#ef7139" cx="184" cy="153" r="98"/>
    <path fill="#f4ac6d" d="M0 164L185 199L377 113L480 187V367H0Z"/>
    <path fill="#a8492e" d="M0 237Q95 175 259 236T480 190V370H0Z"/>
    <path fill="#632f29" d="M0 279Q112 215 233 268T480 205V376H0Z"/>
    <path fill="#c8764c" d="M0 317H480V460H0Z"/>
    <path fill="#8a402f" d="M0 405L480 332V348L0 428M0 448L480 363V372L0 460"/>
    <ellipse fill="#71322c" cx="271" cy="353" rx="184" ry="27"/>
    <ellipse fill="#71322c" cx="205" cy="395" rx="147" ry="23"/>
    <g fill="#253d30">
        <path d="M141 222Q139 148 93 84Q148 113 141 222M140 190Q154 94 204 76Q176 153 140 190M135 189Q72 127 30 163Q60 184 135 189M145 181Q199 129 223 151Q203 181 145 181"/>
        <path d="M137 213Q122 159 83 145M142 209Q145 150 187 125" fill="none" stroke="#253d30" stroke-width="5"/>
    </g>
    <path fill="#193a57" d="M96 181H179L168 229Q165 235 186 243Q252 278 190 352H92Q9 292 85 240L110 226Z"/>
    <path fill="#092743" d="M115 181H179L168 229Q165 235 186 243Q252 278 190 352H153Q178 288 137 251L128 218Z"/>
    <g fill="none" stroke="#f9d8a0" stroke-width="5">
        <path d="M66 263Q138 282 210 263M59 281Q137 300 215 281M62 313Q142 332 211 313M73 331Q143 346 202 331"/>
        <path stroke-dasharray="4 10" stroke-width="12" d="M62 297Q140 316 212 297"/>
    </g>
    <ellipse fill="#061f2e" cx="137" cy="181" rx="41" ry="7"/>
    <path fill="none" stroke="#ffc979" stroke-width="22" d="M261 171C196 133 159 237 221 267M343 164C425 132 469 228 403 274"/>
    <path fill="#f6c485" d="M255 121H352L340 173Q344 188 372 206Q458 245 380 352H244Q164 258 230 214Q272 183 268 167Z"/>
    <path fill="#ffedcf" d="M255 121H310L298 173Q301 190 318 207Q374 257 316 352H244Q164 258 230 214Q272 183 268 167Z"/>
    <ellipse fill="#74322e" stroke="#ffedcf" stroke-width="5" cx="304" cy="121" rx="48" ry="8"/>
    <g fill="none" stroke="#90452a" stroke-width="5">
        <path d="M265 176Q301 187 342 176M258 188Q307 200 351 187M216 230Q301 265 399 226M205 253Q308 286 409 248M214 303Q310 341 404 298M222 322Q310 355 394 318"/>
        <path d="M211 278Q300 315 404 275" stroke-width="26" stroke-dasharray="6 7"/>
    </g>
    <path fill="none" stroke="#234664" stroke-width="17" d="M172 333C126 311 123 387 173 380"/>
    <path fill="#225378" d="M158 318Q160 278 268 308L259 379Q256 416 177 396Q161 390 158 318"/>
    <path fill="#fff0d4" d="M158 318Q162 304 268 309L261 368L163 372Z"/>
    <path fill="none" stroke="#275374" stroke-width="10" d="M170 321L175 375M190 321L193 374M211 320L212 375M232 319L231 375M255 318L250 374"/>
    <ellipse fill="#16354d" stroke="#ffe7c0" stroke-width="6" cx="213" cy="313" rx="55" ry="13"/>
    <path fill="#f6d3a5" d="M301 380Q362 367 424 382L405 402Q367 417 317 404Z"/>
    <ellipse fill="#753c31" stroke="#f6d3a5" stroke-width="5" cx="362" cy="381" rx="61" ry="12"/>
    <path stroke="#ffe7bd" stroke-width="5" stroke-linecap="round" d="M31 426L120 403M35 438L130 411"/>
</svg>
SVG;
    }

    /** An overhead view of a turntable between hand-printed record sleeves. */
    private static function listeningRoom(): string
    {
        $grooves = '';
        for ($r = 69; $r <= 182; $r += 7) {
            $grooves .= '<circle r="' . $r . '"/>';
        }

        return <<<SVG
<svg class="hero-print" aria-hidden="true" focusable="false" viewBox="0 0 1200 360" preserveAspectRatio="xMidYMid slice">
    <path fill="#f9cc65" d="M0 0H249L314 360H0Z"/>
    <path fill="#f85c39" d="M0 40L278 236V349L0 170Z"/>
    <path fill="#201339" d="M43 360L255 0H306L102 360ZM-20 303L152 0H195L-3 352Z"/>
    <g transform="translate(1010 172) rotate(13)">
        <path fill="#f8a1bc" d="M-161-259H210V208H-161Z"/>
        <circle fill="#f84e32" r="136"/><circle fill="#322154" r="102"/>
        <path fill="#e6f8aa" d="M0-195Q4-17 151 0Q5 7 0 172Q-9 5-151 0Q-6-15 0-195"/>
        <circle fill="#f55538" r="33"/>
        <path stroke="#23153f" stroke-width="9" d="M-127-158H-42M58-158H165M-96 161H132"/>
    </g>
    <path fill="#27173f" d="M258 0H852V360H258Z"/>
    <path fill="#5d4eb4" d="M275 0H834V360H275Z"/>
    <path fill="#a294e8" d="M275 0H834V10H275Z"/>
    <path fill="#f6ca6a" d="M303 266H339V302H303Z"/>
    <path stroke="#f8ebc8" stroke-width="2" d="M303 312H340M303 321H328"/>
    <circle fill="#312457" cx="521" cy="194" r="203"/>
    <g transform="translate(521 180)">
        <circle fill="#141224" r="196"/>
        <path fill="#433767" d="M0 0L-178-59Q-152-127-90-164ZM0 0L74 174Q137 149 166 90Z"/>
        <path fill="#786c92" d="M-103-159L0 0L-132-135ZM119 146L0 0L139 129Z"/>
        <g fill="none" stroke="#766497" stroke-width="1.4">{$grooves}</g>
        <g fill="none" stroke="#141224" stroke-width="4"><circle r="90"/><circle r="126"/><circle r="161"/></g>
        <circle fill="#ffc351" r="62"/><circle fill="#f55735" r="54"/>
        <path fill="none" stroke="#ffdcc3" stroke-width="3" d="M-40-14Q-29-43 0-43T40-14M-29 28H29M-16 35H16"/>
        <circle fill="#20172e" r="10"/><circle fill="#e6f8aa" r="5"/>
    </g>
    <g fill="#271a44">
        <circle cx="780" cy="63" r="37"/><circle cx="779" cy="299" r="26"/>
        <path stroke="#271a44" stroke-width="22" fill="none" d="M785 69L751 218L648 257"/>
    </g>
    <circle cx="780" cy="57" r="31" fill="#a6a5ef"/>
    <circle cx="780" cy="57" r="22" fill="#252043"/>
    <path fill="none" stroke="#ffefc8" stroke-width="12" d="M780 57L744 207L661 239"/>
    <circle cx="780" cy="57" r="11" fill="#ffefc8"/>
    <path fill="#e9f798" d="M625 231L685 215L696 244L643 269Z"/>
    <path stroke="#23183f" stroke-width="4" d="M648 231L657 252M659 227L668 248"/>
    <circle cx="779" cy="295" r="20" fill="#ffd4bb"/>
    <path stroke="#23183f" stroke-width="4" d="M779 294L791 282"/>
    <path fill="#fff7dc" d="M364 1L370 35L407 42L370 49L364 85L357 49L321 42L357 35ZM702 271L707 296L733 301L707 306L702 332L697 306L671 301L697 296Z"/>
</svg>
SVG;
    }
}
