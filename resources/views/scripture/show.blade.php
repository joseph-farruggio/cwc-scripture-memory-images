<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $heading }}{{ $date ? ' '.$date : '' }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f3f0e8;
            color: #1c1c1c;
            font-family: Georgia, "Times New Roman", serif;
        }
        main {
            width: min(100%, 960px);
            padding: 1.25rem;
            text-align: center;
        }
        h1 {
            margin: 0 0 1rem;
            font-size: 1.25rem;
            font-weight: normal;
            font-family: ui-sans-serif, system-ui, sans-serif;
        }
        img {
            display: block;
            max-width: 100%;
            height: auto;
            margin: 0 auto 1rem;
            background: #fff;
        }
        p { margin: 0.25rem 0; line-height: 1.4; }
        .meta {
            color: #444;
            font-family: ui-sans-serif, system-ui, sans-serif;
            font-size: 0.95rem;
        }
    </style>
</head>
<body>
<main>
    <h1>{{ $heading }}</h1>
    <img src="{{ $imageUrl }}" alt="Scripture artwork{{ $date ? ' for '.$date : '' }}">
    <p>{{ $date ?? 'No scheduled date' }}</p>
    <p class="meta">{{ $filename }}</p>
</main>
</body>
</html>
