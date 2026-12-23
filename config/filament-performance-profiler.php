<?php

return [

    /*
    | On or off. Leave it empty to turn the profiler on only when APP_ENV is "local".
    | Set FILAMENT_PROFILER_ENABLED=true to use it on a staging server, false to hide it.
    | It never runs anywhere else unless you turn it on.
    */
    'enabled' => env('FILAMENT_PROFILER_ENABLED'),

    /*
    | Report the most repeated query (possible N+1) with its SQL, relation and source line.
    | Set FILAMENT_PROFILER_SHOW_QUERIES=false on a server other people can reach, such as a
    | public demo: the timings stay, the SQL text and file names are left out.
    */
    'show_queries' => env('FILAMENT_PROFILER_SHOW_QUERIES', true),

    // The element of one table row. Filament's tables use .fi-ta-row.
    'row_selector' => '.fi-ta-row',

    // The same query run this many times in one request is reported as a possible N+1 problem.
    'repeated_query_threshold' => 10,

    // Above these numbers the verdict explains that the time grows with the rows in the page.
    'many_rows' => 300,
    'slow_browser_ms' => 3000,

    // Mention virtual rows (Fast Tables, a paid plugin by the same author) when the rows are the problem.
    'suggest_virtual_rows' => true,

    // Each stage links to a guide on how to fix it: this address plus /sql, /php, /download,
    // /javascript or /layout. Point it at your own documentation, or set null to hide the links.
    'guide_url' => 'https://fasttables.com/profiler/fix',

];
