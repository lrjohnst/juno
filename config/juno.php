<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ticks
    |--------------------------------------------------------------------------
    |
    | tick_interval: aantal minuten tussen twee ticks; zo vaak zet de
    | scheduler een tick klaar voor de kernel
    | (/home/juno/kernel/tick.php).
    | tick_abandon_after: na zoveel minuten zonder afsluiting krijgt een
    | geclaimde tick het event 'Abandoned'.
    |
    | Een rij met dezelfde sleutel in de settings-tabel gaat boven deze waarden.
    |
    */

    'tick_interval' => (int) env('JUNO_TICK_INTERVAL', 120),

    'tick_abandon_after' => (int) env('JUNO_TICK_ABANDON_AFTER', 90),

    // Na zoveel minuten zonder claim krijgt een Scheduled tick het event 'Canceled' (niet tijdens een pauze).
    'tick_claim_after' => (int) env('JUNO_TICK_CLAIM_AFTER', 10),

    /*
    |--------------------------------------------------------------------------
    | Journal
    |--------------------------------------------------------------------------
    |
    | journal_window: het journal dat de kernel meekrijgt bevat de entries van
    | de chronologisch laatste zoveel ticks, over alle branches heen.
    |
    */

    'journal_window' => (int) env('JUNO_JOURNAL_WINDOW', 10),

    /*
    |--------------------------------------------------------------------------
    | Dispatches
    |--------------------------------------------------------------------------
    |
    | dispatch_timeout: na zoveel minuten stopt de kernel een Claude Code-opdracht.
    | Moet ruim onder tick_abandon_after blijven, anders wordt de tick opgegeven
    | terwijl Claude nog draait.
    |
    */

    'dispatch_timeout' => (int) env('JUNO_DISPATCH_TIMEOUT', 60),

    // GET /agent/dispatches: zoveel opdrachten (nieuwste eerst) als de agent niet zelf ?limit= meegeeft.
    'agent_dispatch_limit' => (int) env('JUNO_AGENT_DISPATCH_LIMIT', 5),

    // POST /agent/dispatches: hoeveel opdrachten een agent per tick mag aanvragen (ze tellen mee voor Lucas' limiet).
    'agent_dispatch_requests_per_tick' => (int) env('JUNO_AGENT_DISPATCH_REQUESTS_PER_TICK', 3),

];
