<svg class="rlcr-folder-art" viewBox="0 0 300 200" preserveAspectRatio="none" aria-hidden="true" focusable="false">
    <defs>
        <linearGradient id="rlcr-folder-back-{{ $folderId }}" x1="0" y1="0" x2="0" y2="1">
            <stop class="rlcr-folder-back-start" offset="0" />
            <stop class="rlcr-folder-back-end" offset="1" />
        </linearGradient>
        <linearGradient id="rlcr-folder-front-{{ $folderId }}" x1="0" y1="0" x2="1" y2="1">
            <stop class="rlcr-folder-front-start" offset="0" />
            <stop class="rlcr-folder-front-end" offset="1" />
        </linearGradient>
    </defs>
    <path class="rlcr-folder-back" fill="url(#rlcr-folder-back-{{ $folderId }})" d="M12 32V18Q12 2 28 2H104Q114 2 120 9L132 22Q136 26 142 26H270Q286 26 286 42V180Q286 196 270 196H28Q12 196 12 180Z" />
    <path class="rlcr-folder-focus" d="M12 32V18Q12 2 28 2H104Q114 2 120 9L132 22Q136 26 142 26H270Q286 26 286 42V180Q286 196 270 196H28Q12 196 12 180Z" />
    <path class="rlcr-folder-paper-back" d="M42 35L258 29Q271 28 272 40L274 72H34V45Q34 36 42 35Z" />
    <path class="rlcr-folder-paper-front" d="M35 43L267 36Q279 35 279 48V78H27V53Q27 44 35 43Z" />
    <path class="rlcr-folder-front" fill="url(#rlcr-folder-front-{{ $folderId }})" d="M17 48L282 35Q300 34 298 53L291 184Q290 200 274 200H21Q6 200 5 185L0 66Q-1 49 17 48Z" />
    <path class="rlcr-folder-focus" d="M17 48L282 35Q300 34 298 53L291 184Q290 200 274 200H21Q6 200 5 185L0 66Q-1 49 17 48Z" />
</svg>
