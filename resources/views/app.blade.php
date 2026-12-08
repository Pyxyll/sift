<!DOCTYPE html>
<html lang="en-IE">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="description" content="Sift triages an engineering team's tickets with three Claude models, each with a measured job. A demo on a fictional company.">
        <meta name="theme-color" content="#fafafa">
        <link rel="icon" href="/favicon.svg" type="image/svg+xml">
        <title inertia>Sift</title>
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
